<?php
/**
 * Notification mails for new posts (documents and news).
 *
 * Setting "post_mails": '' (off), 'instant' (mail right away) or
 * 'daily' (one overview mail per day). Recipients are only the
 * employees who may see the post.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The configured mode.
 *
 * @return string ''|'instant'|'daily'
 */
function riict_post_mails_mode() {
	if ( ! riict_is_pro() ) {
		return '';
	}
	$mode = (string) ( riict_get_settings()['post_mails'] ?? '' );
	return in_array( $mode, array( 'instant', 'daily' ), true ) ? $mode : '';
}

/**
 * May this user see the post? (Same rules as the intranet lists,
 * but for any user, not only the current one.)
 *
 * @param int $post_id Post.
 * @param int $user_id User.
 * @return bool
 */
function riict_post_mail_may_view( $post_id, $user_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return false;
	}
	if ( (int) $post->post_author === (int) $user_id ) {
		return true;
	}
	if ( user_can( $user_id, 'manage_options' ) ) {
		return true;
	}
	$zugriff = get_post_meta( $post_id, '_riict_zugriff', true );
	if ( 'privat' === $zugriff ) {
		return false;
	}
	if ( 'abteilung' === $zugriff ) {
		$abt = sanitize_key( (string) get_post_meta( $post_id, '_riict_abteilung', true ) );
		if ( ! $abt ) {
			return true;
		}
		$user = get_userdata( $user_id );
		return $user && function_exists( 'riict_abt_role' ) && in_array( riict_abt_role( $abt ), (array) $user->roles, true );
	}
	return true; // 'alle' and 'oeffentlich'
}

/**
 * E-mail addresses of all users who may see the post.
 *
 * @param int $post_id Post.
 * @return string[]
 */
function riict_post_mail_recipients( $post_id ) {
	$out = array();
	foreach ( get_users( array( 'fields' => array( 'ID', 'user_email' ) ) ) as $u ) {
		$email = sanitize_email( (string) $u->user_email );
		if ( ! $email || ! riict_post_mail_may_view( $post_id, (int) $u->ID ) ) {
			continue;
		}
		$out[] = $email;
	}
	return array_slice( $out, 0, 500 );
}

/**
 * Small HTML mail for one post.
 *
 * @param WP_Post $post Post.
 * @param bool    $list Wrapped as list item (digest).
 * @return string
 */
function riict_post_mail_html( $post, $list = false ) {
	$author = get_userdata( (int) $post->post_author );
	$url    = get_permalink( $post );
	$abt    = sanitize_key( (string) get_post_meta( $post->ID, '_riict_abteilung', true ) );
	$abts   = riict_get_abteilungen();
	$meta   = array();
	$meta[] = 'riict_news' === $post->post_type ? __( 'News', 'riict-intranet' ) : __( 'Document', 'riict-intranet' );
	if ( $abt && isset( $abts[ $abt ] ) ) {
		$meta[] = $abts[ $abt ];
	}
	if ( $author ) {
		$meta[] = $author->display_name;
	}
	$row = '<p style="margin:0 0 4px"><a href="' . esc_url( $url ) . '" style="color:#1d4ed8;text-decoration:none;font-weight:600">' . esc_html( $post->post_title ) . '</a></p>' .
		'<p style="margin:0 0 14px;color:#64748b;font-size:13px">' . esc_html( implode( ' · ', array_filter( $meta ) ) ) . '</p>';
	if ( $list ) {
		return $row;
	}
	$head = '<p style="margin:0 0 16px">' . esc_html__( 'A new post has been published in the intranet:', 'riict-intranet' ) . '</p>';
	$foot = '<p style="margin:24px 0 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:10px 18px;background:#1d4ed8;color:#fff;border-radius:6px;text-decoration:none">' . esc_html__( 'Open post', 'riict-intranet' ) . '</a></p>';
	return riict_post_mail_wrap( $head . $row . $foot );
}

/**
 * HTML mail with the posts of the last 24 hours.
 *
 * @param string $to   Recipient.
 * @param array  $posts WP_Post list.
 * @return string
 */
function riict_post_mail_digest_html( $to, $posts ) {
	$rows = '';
	foreach ( $posts as $p ) {
		$rows .= riict_post_mail_html( $p, true );
	}
	/* translators: %s: e-mail address */
	$head = '<p style="margin:0 0 16px">' . esc_html( sprintf( __( 'New posts in the intranet of the last 24 hours for %s:', 'riict-intranet' ), $to ) ) . '</p>';
	return riict_post_mail_wrap( $head . $rows );
}

/**
 * Frame around the notification mails.
 *
 * @param string $inner HTML.
 * @return string
 */
function riict_post_mail_wrap( $inner ) {
	$home = esc_url( riict_dashboard_url() ? riict_dashboard_url() : home_url( '/' ) );
	return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#eef1f5;font:14px/1.5 -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1c1d21">' .
		'<div style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:28px">' . $inner .
		'<hr style="border:0;border-top:1px solid #e2e8f0;margin:28px 0 14px">' .
		'<p style="margin:0;font-size:12px;color:#94a3b8"><a href="' . $home . '" style="color:#64748b">' . esc_html( get_bloginfo( 'name' ) ) . '</a></p>' .
		'</div></body></html>';
}

/**
 * Instant mail when a post is published.
 *
 * @param WP_Post $post Post.
 */
function riict_post_mails_send_instant( $post ) {
	$emails = riict_post_mail_recipients( $post->ID );
	if ( ! $emails ) {
		return;
	}
	$author = get_userdata( (int) $post->post_author );
	$to     = $author && $author->user_email ? $author->user_email : get_option( 'admin_email' );
	/* translators: %s: title of the post */
	$subject = sprintf( __( 'New in the intranet: %s', 'riict-intranet' ), $post->post_title );
	$body     = riict_post_mail_html( $post );
	// BCC in packages so the header stays small.
	foreach ( array_chunk( $emails, 50 ) as $chunk ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		foreach ( $chunk as $email ) {
			$headers[] = 'Bcc: ' . $email;
		}
		wp_mail( $to, $subject, $body, $headers );
	}
}

// Fires when a post goes from "not published" to "published".
add_action(
	'transition_post_status',
	function ( $new, $old, $post ) {
		if ( 'publish' !== $new || ! in_array( $post->post_type, array( 'riict_document', 'riict_news' ), true ) ) {
			return;
		}
		if ( in_array( $old, array( 'publish', 'trash' ), true ) ) {
			return; // update or restore: no mail
		}
		if ( 'instant' !== riict_post_mails_mode() ) {
			return;
		}
		if ( get_transient( 'riict_pm_' . (int) $post->ID ) ) {
			return;
		}
		set_transient( 'riict_pm_' . (int) $post->ID, 1, HOUR_IN_SECONDS );
		riict_post_mails_send_instant( $post );
	},
	10,
	3
);

/* ==================================================================
 * Daily overview (digest)
 * ================================================================== */

/**
 * Sends every user the posts of the last 24 hours they may see.
 */
function riict_post_mails_digest() {
	if ( 'daily' !== riict_post_mails_mode() ) {
		return;
	}
	$since = time() - DAY_IN_SECONDS;
	$posts = get_posts(
		array(
			'post_type'      => array( 'riict_document', 'riict_news' ),
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'date_query'     => array(
				array(
					'after' => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $since ) ),
				),
			),
		)
	);
	if ( ! $posts ) {
		return;
	}
	/* translators: %s: date */
	$subject = sprintf( __( 'New in the intranet (%s)', 'riict-intranet' ), date_i18n( get_option( 'date_format' ) ) );
	foreach ( get_users( array( 'fields' => array( 'ID', 'user_email' ) ) ) as $u ) {
		$email = sanitize_email( (string) $u->user_email );
		if ( ! $email ) {
			continue;
		}
		$mine = array_values(
			array_filter(
				$posts,
				function ( $p ) use ( $u ) {
					return riict_post_mail_may_view( $p->ID, (int) $u->ID );
				}
			)
		);
		if ( ! $mine ) {
			continue;
		}
		wp_mail( $email, $subject, riict_post_mail_digest_html( $email, $mine ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
add_action( 'riict_post_digest_cron', 'riict_post_mails_digest' );

// Schedule the daily overview while it is switched on.
add_action(
	'init',
	function () {
		if ( 'daily' !== riict_post_mails_mode() ) {
			return;
		}
		if ( ! wp_next_scheduled( 'riict_post_digest_cron' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'riict_post_digest_cron' );
		}
	}
);
