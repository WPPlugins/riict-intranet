<?php
/**
 * Core: global intranet search, notifications ("new for me")
 * and the data for assets/js/intranet.js.
 *
 * The search covers posts (title and content), templates, files of the
 * file store (names) and people – always only what the current user
 * may see.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==================================================================
 * REST API
 * ================================================================== */

/**
 * Registers the routes.
 */
function riict_core_rest_routes() {
	$perm = function () {
		return is_user_logged_in();
	};
	register_rest_route(
		'riict/v1',
		'/core/search',
		array(
			'methods'             => 'GET',
			'callback'            => 'riict_core_ep_search',
			'permission_callback' => $perm,
		)
	);
	register_rest_route(
		'riict/v1',
		'/core/notifications',
		array(
			'methods'             => 'GET',
			'callback'            => 'riict_core_ep_notifications',
			'permission_callback' => $perm,
		)
	);
	register_rest_route(
		'riict/v1',
		'/core/notifications-read',
		array(
			'methods'             => 'POST',
			'callback'            => 'riict_core_ep_notifications_read',
			'permission_callback' => $perm,
		)
	);
}
add_action( 'rest_api_init', 'riict_core_rest_routes' );

/* ==================================================================
 * Search
 * ================================================================== */

/**
 * Global search: posts, templates, files, people.
 *
 * @param WP_REST_Request $req Request (q).
 * @return array
 */
function riict_core_ep_search( $req ) {
	global $wpdb;
	$q = sanitize_text_field( (string) $req->get_param( 'q' ) );
	if ( '' === $q || ( function_exists( 'mb_strlen' ) ? mb_strlen( $q, 'UTF-8' ) : strlen( $q ) ) < 2 ) {
		return array( 'q' => $q, 'groups' => array() );
	}

	$groups = array();

	/* ---------- Posts (documents and news) ---------- */
	$posts = array();
	$list  = get_posts(
		array(
			'post_type'      => array( 'riict_document', 'riict_news' ),
			'post_status'    => 'publish',
			'posts_per_page' => 30,
			's'              => $q,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	foreach ( $list as $p ) {
		if ( ! function_exists( 'riict_user_can_view' ) || ! riict_user_can_view( $p->ID ) ) {
			continue;
		}
		$author = get_userdata( (int) $p->post_author );
		$posts[] = array(
			'title' => $p->post_title,
			'url'   => get_permalink( $p ),
			'meta'  => ( 'riict_news' === $p->post_type ? __( 'News', 'riict-intranet' ) : __( 'Document', 'riict-intranet' ) ) . ' · ' .
				( $author ? $author->display_name : '' ) . ' · ' . date_i18n( 'd.m.Y', strtotime( $p->post_date ) ),
		);
		if ( count( $posts ) >= 8 ) {
			break;
		}
	}
	if ( $posts ) {
		$groups[] = array( 'id' => 'posts', 'title' => __( 'Posts', 'riict-intranet' ), 'items' => $posts );
	}

	/* ---------- Templates ---------- */
	$tpls = array();
	if ( function_exists( 'riict_get_templates' ) ) {
		foreach ( riict_get_templates( true ) as $tpl ) {
			$hay = (string) $tpl->post_title . ' ' . wp_strip_all_tags( (string) $tpl->post_content );
			if ( false === stripos( $hay, $q ) ) {
				continue;
			}
			$tpls[] = array(
				'title' => $tpl->post_title,
				'url'   => function_exists( 'riict_templates_page_url' ) ? riict_templates_page_url() : '',
				'meta'  => __( 'Template', 'riict-intranet' ),
			);
			if ( count( $tpls ) >= 6 ) {
				break;
			}
		}
	}
	if ( $tpls ) {
		$groups[] = array( 'id' => 'templates', 'title' => __( 'Templates', 'riict-intranet' ), 'items' => $tpls );
	}

	/* ---------- Files of the file store ---------- */
	$files = riict_core_search_files( $q, 10 );
	if ( $files ) {
		$groups[] = array( 'id' => 'files', 'title' => __( 'Files', 'riict-intranet' ), 'items' => $files );
	}

	/* ---------- People ---------- */
	$people = array();
	foreach ( get_users( array( 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $u ) {
		$name  = (string) $u->display_name;
		$email = (string) $u->user_email;
		if ( false === stripos( $name, $q ) && false === stripos( $email, $q ) ) {
			continue;
		}
		$people[] = array(
			'title' => $name,
			'url'   => function_exists( 'riict_user_page_url' ) ? riict_user_page_url( (int) $u->ID ) : '',
			'meta'  => __( 'Person', 'riict-intranet' ) . ' · ' . $email,
		);
		if ( count( $people ) >= 6 ) {
			break;
		}
	}
	if ( $people ) {
		$groups[] = array( 'id' => 'people', 'title' => __( 'People', 'riict-intranet' ), 'items' => $people );
	}

	return array(
		'q'      => $q,
		'groups' => $groups,
	);
}

/**
 * Searches file names of the file store the user may access.
 *
 * Directories the user may not open are skipped as a whole, so other
 * people's personal folders are never scanned.
 *
 * @param string $q     Search text.
 * @param int    $limit Maximum number of results.
 * @return array[]
 */
function riict_core_search_files( $q, $limit = 10 ) {
	$base = function_exists( 'riict_folders_base' ) ? riict_folders_base() : '';
	if ( '' === $base || ! is_dir( $base ) || ! function_exists( 'riict_user_can_access_folder' ) ) {
		return array();
	}
	$skip = array( '_versionen', '_sync', '_papierkorb' );
	$it    = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ),
			function ( $cur ) use ( $base, $skip ) {
				$rel  = ltrim( str_replace( '\\', '/', substr( (string) $cur->getPathname(), strlen( $base ) + 1 ) ), '/' );
				$root = strtok( $rel, '/' );
				if ( false !== $root && in_array( $root, $skip, true ) ) {
					return false;
				}
				if ( $cur->isDir() && '' !== $rel && ! riict_user_can_access_folder( $rel ) ) {
					return false;
				}
				return true;
			}
		),
		RecursiveIteratorIterator::SELF_FIRST,
		RecursiveIteratorIterator::CATCH_GET_CHILD
	);
	$out    = array();
	$scanned = 0;
	foreach ( $it as $f ) {
		if ( ++$scanned > 8000 ) {
			break;
		}
		if ( ! $f->isFile() ) {
			continue;
		}
		if ( false === stripos( $f->getFilename(), $q ) ) {
			continue;
		}
		$rel = ltrim( str_replace( '\\', '/', substr( (string) $f->getPathname(), strlen( $base ) + 1 ) ), '/' );
		$dir = false !== strrpos( $rel, '/' ) ? substr( $rel, 0, strrpos( $rel, '/' ) ) : '';
		$out[] = array(
			'title' => $f->getFilename(),
			'url'   => function_exists( 'riict_folders_page_url' ) ? add_query_arg( 'folder', rawurlencode( $dir ), riict_folders_page_url() ) : '',
			'meta'  => __( 'File store', 'riict-intranet' ) . ( '' !== $dir ? ' · ' . $dir : '' ),
		);
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

/* ==================================================================
 * Notifications ("new for me")
 * ================================================================== */

/**
 * Point in time since which posts count as "new" for a user.
 *
 * @param int $user_id User (0 = current).
 * @return int Unix timestamp.
 */
function riict_core_seen_ts( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	$seen    = (int) get_user_meta( $user_id, '_riict_core_seen', true );
	if ( ! $seen ) {
		$user = get_userdata( $user_id );
		$seen = $user ? (int) strtotime( $user->user_registered ) : time();
	}
	return $seen;
}

/**
 * New posts for the current user plus unread counts of chat and mail.
 *
 * @return array
 */
function riict_core_ep_notifications() {
	$seen  = riict_core_seen_ts();
	$posts = array();
	$count = 0;
	$list  = get_posts(
		array(
			'post_type'      => array( 'riict_document', 'riict_news' ),
			'post_status'    => 'publish',
			'posts_per_page' => 30,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'date_query'     => array(
				array(
					'after' => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $seen + 1 ) ),
				),
			),
		)
	);
	foreach ( $list as $p ) {
		if ( ! function_exists( 'riict_user_can_view' ) || ! riict_user_can_view( $p->ID ) ) {
			continue;
		}
		++$count;
		if ( count( $posts ) < 8 ) {
			$author = get_userdata( (int) $p->post_author );
			$posts[] = array(
				'title' => $p->post_title,
				'url'   => get_permalink( $p ),
				'meta'  => ( $author ? $author->display_name : '' ) . ' · ' . date_i18n( 'd.m. H:i', strtotime( $p->post_date ) ),
			);
		}
	}

	$chat = 0;
	if ( function_exists( 'riict_chat_stats' ) ) {
		foreach ( (array) riict_chat_stats( get_current_user_id() ) as $stat ) {
			$chat += (int) ( $stat['unread'] ?? 0 );
		}
	}

	$mail = 0;
	if ( function_exists( 'riict_mail_enabled' ) && riict_mail_enabled() && function_exists( 'riict_mail_new_items' ) ) {
		$items = riict_mail_new_items();
		$mail  = (int) $items['count'];
	}

	return array(
		'seen'      => $seen,
		'posts'     => $posts,
		'postsMore' => max( 0, $count - count( $posts ) ),
		'chat'      => $chat,
		'mail'      => $mail,
		'badge'     => $count + $chat + $mail,
		'urls'      => array(
			'chat' => function_exists( 'riict_mail_page_url' ) ? riict_mail_page_url() : '',
		),
	);
}

/**
 * Marks the current notifications as seen.
 *
 * @return array
 */
function riict_core_ep_notifications_read() {
	update_user_meta( get_current_user_id(), '_riict_core_seen', time() );
	return array( 'ok' => true );
}

/* ==================================================================
 * Data for assets/js/intranet.js
 * ================================================================== */

/**
 * Texts and URLs for the global search, the notification bell
 * and the keyboard shortcut overlay.
 *
 * @return array
 */
function riict_core_script_data() {
	if ( ! is_user_logged_in() ) {
		return array();
	}
	return array(
		'rest'  => esc_url_raw( rest_url( 'riict/v1/' ) ),
		'nonce' => wp_create_nonce( 'wp_rest' ),
		't'     => array(
			'noResults'   => __( 'No results.', 'riict-intranet' ),
			'searching'   => __( 'Searching …', 'riict-intranet' ),
			'postsMore'   => __( 'More new posts …', 'riict-intranet' ),
			'nothingNew'  => __( 'Nothing new.', 'riict-intranet' ),
			'chatNew'     => __( 'new chat messages', 'riict-intranet' ),
			'mailNew'     => __( 'new e-mails', 'riict-intranet' ),
			'bellTitle'   => __( 'New for me', 'riict-intranet' ),
			'markRead'    => __( 'Mark all as seen', 'riict-intranet' ),
			'helpTitle'   => __( 'Keyboard shortcuts', 'riict-intranet' ),
			'helpClose'   => __( 'Close', 'riict-intranet' ),
			'shortcuts'   => array(
				array( 'j / k', __( 'Next / previous message (e-mail client)', 'riict-intranet' ) ),
				array( 'r', __( 'Reply (e-mail client)', 'riict-intranet' ) ),
				array( 'a', __( 'Reply to all (e-mail client)', 'riict-intranet' ) ),
				array( 'f', __( 'Forward (e-mail client)', 'riict-intranet' ) ),
				array( 'e', __( 'Archive (e-mail client)', 'riict-intranet' ) ),
				array( 'u', __( 'Only unread messages (e-mail client)', 'riict-intranet' ) ),
				array( 'p', __( 'Print the opened message (e-mail client)', 'riict-intranet' ) ),
				array( '/', __( 'Jump to the search field (e-mail client)', 'riict-intranet' ) ),
				array( __( 'Delete', 'riict-intranet' ), __( 'Delete the opened/selected message (e-mail client)', 'riict-intranet' ) ),
				array( 'Ctrl + Z', __( 'Undo the last move or delete (e-mail client)', 'riict-intranet' ) ),
				array( '?', __( 'Show this overview', 'riict-intranet' ) ),
				array( 'Esc', __( 'Close dialogs and overlays', 'riict-intranet' ) ),
			),
		),
	);
}
