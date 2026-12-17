<?php
/**
 * RIICT Intranet – chat inside the mail client.
 *
 * The chat is deliberately part of [riict_mail]: it has no own shortcode and
 * lives in the "Chat" tab of the mail app. Direct messages and group chats
 * are stored in small tables and fetched through REST under riict/v1/chat/.
 * Files are kept in the protected file store and delivered by its proxy.
 *
 * @package RIICT_Intranet
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Name of the chat messages table.
 *
 * @return string
 */
function riict_chat_table() {
	global $wpdb;
	return $wpdb->prefix . 'riict_chat_messages';
}

/**
 * Name of the group table.
 *
 * @return string
 */
function riict_chat_groups_table() {
	global $wpdb;
	return $wpdb->prefix . 'riict_chat_groups';
}

/**
 * Name of the group members table.
 *
 * @return string
 */
function riict_chat_members_table() {
	global $wpdb;
	return $wpdb->prefix . 'riict_chat_group_members';
}

/**
 * Name of the attachments table.
 *
 * @return string
 */
function riict_chat_attachments_table() {
	global $wpdb;
	return $wpdb->prefix . 'riict_chat_attachments';
}

/**
 * Name of the per-user read state table (used for groups).
 *
 * @return string
 */
function riict_chat_reads_table() {
	global $wpdb;
	return $wpdb->prefix . 'riict_chat_reads';
}

/**
 * Creates (or upgrades) the chat tables.
 *
 * Runs on activation, on a plugin version change and once after an update of
 * an existing installation through its own option. dbDelta only adds, so old
 * direct conversations keep working.
 *
 * @return void
 */
function riict_chat_install() {
	global $wpdb;

	$charset = $wpdb->get_charset_collate();
	$messages = riict_chat_table();
	$groups   = riict_chat_groups_table();
	$members  = riict_chat_members_table();
	$atts     = riict_chat_attachments_table();
	$reads    = riict_chat_reads_table();

	$sql = array(
		"CREATE TABLE {$messages} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation varchar(64) NOT NULL,
			sender_id bigint(20) unsigned NOT NULL,
			recipient_id bigint(20) unsigned NOT NULL,
			message longtext NOT NULL,
			created_at datetime NOT NULL,
			read_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY conversation (conversation),
			KEY convo_id (conversation, id),
			KEY recipient_read (recipient_id, read_at)
		) {$charset};",
		"CREATE TABLE {$groups} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(120) NOT NULL,
			creator_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY creator (creator_id)
		) {$charset};",
		"CREATE TABLE {$members} (
			group_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			joined_at datetime NOT NULL,
			PRIMARY KEY  (group_id, user_id),
			KEY user_group (user_id, group_id)
		) {$charset};",
		"CREATE TABLE {$atts} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			message_id bigint(20) unsigned NOT NULL,
			path varchar(500) NOT NULL,
			name varchar(255) NOT NULL,
			size bigint(20) unsigned NOT NULL DEFAULT 0,
			mime varchar(120) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY message_id (message_id),
			KEY path (path(191))
		) {$charset};",
		"CREATE TABLE {$reads} (
			message_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			read_at datetime DEFAULT NULL,
			PRIMARY KEY  (message_id, user_id),
			KEY user_read (user_id, read_at)
		) {$charset};",
	);

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	foreach ( $sql as $statement ) {
		dbDelta( $statement );
	}
	update_option( 'riict_chat_db_version', 2 );
}

/**
 * Self-healing after an update: the chat tables get their own marker.
 *
 * @return void
 */
function riict_chat_maybe_install() {
	if ( 2 !== (int) get_option( 'riict_chat_db_version', 0 ) ) {
		riict_chat_install();
	}
}
add_action( 'init', 'riict_chat_maybe_install', 5 );

/**
 * Canonical key for a 1:1 conversation.
 *
 * @param int $a User A.
 * @param int $b User B.
 * @return string
 */
function riict_chat_pair_key( $a, $b ) {
	$ids = array( (int) $a, (int) $b );
	sort( $ids, SORT_NUMERIC );
	return $ids[0] . '-' . $ids[1];
}

/**
 * Conversation key of a group.
 *
 * @param int $id Group id.
 * @return string
 */
function riict_chat_group_key( $id ) {
	return 'g-' . absint( $id );
}

/**
 * Is this a group conversation key?
 *
 * @param string $key Key.
 * @return bool
 */
function riict_chat_is_group_key( $key ) {
	return (bool) preg_match( '/^g-[1-9][0-9]*$/', (string) $key );
}

/**
 * Group id of a conversation key.
 *
 * @param string $key Key.
 * @return int
 */
function riict_chat_group_id( $key ) {
	return riict_chat_is_group_key( $key ) ? (int) substr( (string) $key, 2 ) : 0;
}

/**
 * Members of a group.
 *
 * @param int $group_id Group id.
 * @return int[]
 */
function riict_chat_group_members( $group_id ) {
	global $wpdb;
	$rows = $wpdb->get_col(
		$wpdb->prepare( 'SELECT user_id FROM ' . riict_chat_members_table() . ' WHERE group_id = %d ORDER BY user_id', absint( $group_id ) )
	);
	return array_values( array_map( 'intval', (array) $rows ) );
}

/**
 * May the user read/write this conversation?
 *
 * @param int    $user_id User id.
 * @param string $key     Conversation key.
 * @return bool
 */
function riict_chat_can_access( $user_id, $key ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return false;
	}
	if ( riict_chat_is_group_key( $key ) ) {
		return in_array( $user_id, riict_chat_group_members( riict_chat_group_id( $key ) ), true );
	}
	if ( ! preg_match( '/^([1-9][0-9]*)-([1-9][0-9]*)$/', (string) $key, $m ) ) {
		return false;
	}
	return (int) $m[1] === $user_id || (int) $m[2] === $user_id;
}

/**
 * Other user of a direct conversation key (0 for groups).
 *
 * @param string $key Conversation key.
 * @param int    $me  Current user.
 * @return int
 */
function riict_chat_other_from_key( $key, $me ) {
	if ( ! preg_match( '/^([1-9][0-9]*)-([1-9][0-9]*)$/', (string) $key, $m ) ) {
		return 0;
	}
	$a = (int) $m[1];
	$b = (int) $m[2];
	return $a === (int) $me ? $b : $a;
}

/**
 * Conversation key from a request (user=, group= or conversation=).
 *
 * @param WP_REST_Request $req Request.
 * @param int             $me  Current user.
 * @return string Empty when invalid.
 */
function riict_chat_req_key( $req, $me ) {
	$group = absint( $req->get_param( 'group' ) );
	if ( $group ) {
		return riict_chat_can_access( $me, riict_chat_group_key( $group ) ) ? riict_chat_group_key( $group ) : '';
	}
	$key = sanitize_key( (string) $req->get_param( 'conversation' ) );
	if ( '' !== $key ) {
		return riict_chat_can_access( $me, $key ) ? $key : '';
	}
	$other = riict_chat_user_id( $req->get_param( 'user' ) );
	if ( ! $other || $other === (int) $me ) {
		return '';
	}
	return riict_chat_pair_key( $me, $other );
}

/**
 * Valid user id from a request value.
 *
 * @param mixed $value Request value.
 * @return int 0 when invalid.
 */
function riict_chat_user_id( $value ) {
	$id = absint( $value );
	return $id && get_userdata( $id ) ? $id : 0;
}

/**
 * Length of a string, Unicode aware when possible.
 *
 * @param string $text Text.
 * @return int
 */
function riict_chat_length( $text ) {
	return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
}

/**
 * Shortens a text for a list preview.
 *
 * @param string $text Text.
 * @param int    $max  Maximum length.
 * @return string
 */
function riict_chat_cut( $text, $max ) {
	$text = (string) $text;
	if ( riict_chat_length( $text ) <= $max ) {
		return $text;
	}
	return function_exists( 'mb_substr' )
		? mb_substr( $text, 0, $max - 1, 'UTF-8' ) . '…'
		: substr( $text, 0, $max - 1 ) . '…';
}

/**
 * One attachment for the REST response.
 *
 * @param array|object $row Database row.
 * @return array
 */
function riict_chat_attachment_out( $row ) {
	$row = (array) $row;
	return array(
		'id'   => (int) ( $row['id'] ?? 0 ),
		'name' => (string) ( $row['name'] ?? '' ),
		'size' => (int) ( $row['size'] ?? 0 ),
		'mime' => (string) ( $row['mime'] ?? '' ),
		'url'  => riict_folder_download_url( (string) ( $row['path'] ?? '' ) ),
	);
}

/**
 * Attachments of one message.
 *
 * @param int $message_id Message id.
 * @return array
 */
function riict_chat_attachments_out( $message_id ) {
	global $wpdb;
	$rows = $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM ' . riict_chat_attachments_table() . ' WHERE message_id = %d ORDER BY id', absint( $message_id ) ),
		ARRAY_A
	);
	$out = array();
	foreach ( (array) $rows as $row ) {
		$out[] = riict_chat_attachment_out( $row );
	}
	return $out;
}

/**
 * Preview text of a message (attachments without text get a file name).
 *
 * @param string $text       Message text.
 * @param int    $message_id Message id.
 * @return string
 */
function riict_chat_preview( $text, $message_id ) {
	$text = wp_check_invalid_utf8( (string) $text );
	if ( '' !== trim( $text ) ) {
		return $text;
	}
	global $wpdb;
	$name = $wpdb->get_var(
		$wpdb->prepare( 'SELECT name FROM ' . riict_chat_attachments_table() . ' WHERE message_id = %d ORDER BY id LIMIT 1', absint( $message_id ) )
	);
	return $name ? '📎 ' . $name : '';
}

/**
 * Message row for the REST response.
 *
 * @param array|object $row Database row.
 * @param int          $me  Current user.
 * @return array
 */
function riict_chat_message_out( $row, $me ) {
	$row    = (array) $row;
	$sender = (int) ( $row['sender_id'] ?? 0 );
	$time   = isset( $row['created_at'] ) ? (int) strtotime( (string) $row['created_at'] ) : 0;
	$id     = (int) ( $row['id'] ?? 0 );

	return array(
		'id'          => $id,
		'sender'      => $sender,
		'recipient'   => (int) ( $row['recipient_id'] ?? 0 ),
		'text'        => (string) ( $row['message'] ?? '' ),
		'created'     => $time > 0 ? $time : 0,
		'mine'        => $sender === (int) $me,
		'attachments' => $id ? riict_chat_attachments_out( $id ) : array(),
	);
}

/**
 * Unread counts and last message per conversation of the current user.
 *
 * @param int $me User id.
 * @return array keyed by the other user's id or the group key
 */
function riict_chat_stats( $me ) {
	global $wpdb;
	$table  = riict_chat_table();
	$reads  = riict_chat_reads_table();
	$out    = array();

	$unread = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT sender_id, COUNT(*) AS num FROM {$table} WHERE recipient_id = %d AND read_at IS NULL GROUP BY sender_id",
			$me
		),
		ARRAY_A
	);
	foreach ( (array) $unread as $row ) {
		$out[ (int) $row['sender_id'] ]['unread'] = (int) $row['num'];
	}

	$last = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, sender_id, recipient_id, message, created_at FROM {$table} WHERE sender_id = %d OR recipient_id = %d ORDER BY id DESC LIMIT 600",
			$me,
			$me
		),
		ARRAY_A
	);
	foreach ( (array) $last as $row ) {
		$sender = (int) $row['sender_id'];
		$other  = $sender === (int) $me ? (int) $row['recipient_id'] : $sender;
		if ( $other <= 0 || isset( $out[ $other ]['last'] ) ) {
			continue;
		}
		$text = preg_replace( '/\s+/u', ' ', riict_chat_preview( (string) $row['message'], (int) $row['id'] ) );
		$out[ $other ]['last']   = riict_chat_cut( $text, 70 );
		$out[ $other ]['lastAt'] = (int) strtotime( (string) $row['created_at'] );
	}

	// Groups the current user belongs to.
	$group_ids = array_map(
		'intval',
		(array) $wpdb->get_col(
			$wpdb->prepare( 'SELECT group_id FROM ' . riict_chat_members_table() . ' WHERE user_id = %d', $me )
		)
	);
	if ( ! $group_ids ) {
		return $out;
	}
	$keys = array_map( 'riict_chat_group_key', $group_ids );
	$ph   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );

	$unread_groups = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.conversation, COUNT(*) AS num FROM {$reads} r JOIN {$table} m ON m.id = r.message_id WHERE r.user_id = %d AND r.read_at IS NULL AND m.sender_id <> %d AND m.conversation IN ({$ph}) GROUP BY m.conversation",
			array_merge( array( $me, $me ), $keys )
		),
		ARRAY_A
	);
	foreach ( (array) $unread_groups as $row ) {
		$out[ (string) $row['conversation'] ]['unread'] = (int) $row['num'];
	}

	$last_groups = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, conversation, message, created_at FROM {$table} WHERE conversation IN ({$ph}) ORDER BY id DESC LIMIT 600",
			$keys
		),
		ARRAY_A
	);
	foreach ( (array) $last_groups as $row ) {
		$key = (string) $row['conversation'];
		if ( isset( $out[ $key ]['last'] ) ) {
			continue;
		}
		$text = preg_replace( '/\s+/u', ' ', riict_chat_preview( (string) $row['message'], (int) $row['id'] ) );
		$out[ $key ]['last']   = riict_chat_cut( $text, 70 );
		$out[ $key ]['lastAt'] = (int) strtotime( (string) $row['created_at'] );
	}

	return $out;
}

/**
 * Payload of one group for the contact list.
 *
 * @param int   $group_id Group id.
 * @param int   $me       Current user.
 * @param array $stats    Statistics.
 * @return array
 */
function riict_chat_group_payload( $group_id, $me, $stats ) {
	global $wpdb;
	$group = $wpdb->get_row(
		$wpdb->prepare( 'SELECT * FROM ' . riict_chat_groups_table() . ' WHERE id = %d', absint( $group_id ) ),
		ARRAY_A
	);
	if ( ! $group ) {
		return array();
	}
	$key     = riict_chat_group_key( $group_id );
	$members = riict_chat_group_members( $group_id );
	return array(
		'id'      => $key,
		'name'    => (string) $group['name'],
		'avatar'  => '',
		'unread'  => isset( $stats[ $key ]['unread'] ) ? (int) $stats[ $key ]['unread'] : 0,
		'last'    => isset( $stats[ $key ]['last'] ) ? (string) $stats[ $key ]['last'] : '',
		'lastAt'  => isset( $stats[ $key ]['lastAt'] ) ? (int) $stats[ $key ]['lastAt'] : 0,
		'type'    => 'group',
		'members' => count( $members ),
		'mine'    => (int) $group['creator_id'] === (int) $me,
	);
}

/**
 * Payload for the contact list (REST and inline script data).
 *
 * @return array
 */
function riict_chat_users_payload() {
	global $wpdb;
	$me    = get_current_user_id();
	$stats = riict_chat_stats( $me );
	$users = get_users(
		array(
			'number'  => 500,
			'orderby' => 'display_name',
			'order'   => 'ASC',
			'fields'  => array( 'ID', 'display_name', 'user_email' ),
			'exclude' => array( $me ),
		)
	);

	$out = array();
	foreach ( $users as $user ) {
		$id     = (int) $user->ID;
		$name   = trim( (string) $user->display_name ) !== '' ? (string) $user->display_name : (string) $user->user_email;
		$avatar = get_avatar_url( $id, array( 'size' => 64 ) );

		$out[] = array(
			'id'     => $id,
			'name'   => wp_check_invalid_utf8( $name ),
			'avatar' => $avatar ? esc_url_raw( $avatar ) : '',
			'unread' => isset( $stats[ $id ]['unread'] ) ? (int) $stats[ $id ]['unread'] : 0,
			'last'   => isset( $stats[ $id ]['last'] ) ? (string) $stats[ $id ]['last'] : '',
			'lastAt' => isset( $stats[ $id ]['lastAt'] ) ? (int) $stats[ $id ]['lastAt'] : 0,
			'type'   => 'direct',
		);
	}

	$group_ids = array_map(
		'intval',
		(array) $wpdb->get_col(
			$wpdb->prepare( 'SELECT group_id FROM ' . riict_chat_members_table() . ' WHERE user_id = %d ORDER BY group_id', $me )
		)
	);
	foreach ( $group_ids as $group_id ) {
		$group = riict_chat_group_payload( $group_id, $me, $stats );
		if ( $group ) {
			$out[] = $group;
		}
	}
	return $out;
}

/* ==================================================================
 * REST API
 * ================================================================== */

/**
 * Chat permission: logged in and mail client switched on.
 *
 * @return true|WP_Error
 */
function riict_chat_rest_permission() {
	if ( ! riict_is_pro() ) {
		return new WP_Error( 'riict_pro_required', __( 'Chat is part of the Pro license.', 'riict-intranet' ), array( 'status' => 403 ) );
	}
	if ( ! is_user_logged_in() ) {
		return new WP_Error( 'rest_forbidden', __( 'Please log in.', 'riict-intranet' ), array( 'status' => 401 ) );
	}
	if ( ! riict_mail_enabled() ) {
		return new WP_Error( 'rest_forbidden', __( 'The e-mail client is switched off.', 'riict-intranet' ), array( 'status' => 403 ) );
	}
	return true;
}

/**
 * Registers the chat routes.
 *
 * @return void
 */
function riict_chat_rest_routes() {
	$ns = defined( 'RIICT_MAIL_NS' ) ? RIICT_MAIL_NS : 'riict/v1';

	register_rest_route(
		$ns,
		'/chat/users',
		array(
			'methods'             => 'GET',
			'callback'            => 'riict_chat_ep_users',
			'permission_callback' => 'riict_chat_rest_permission',
		)
	);
	register_rest_route(
		$ns,
		'/chat/groups',
		array(
			'methods'             => 'POST',
			'callback'            => 'riict_chat_ep_group_create',
			'permission_callback' => 'riict_chat_rest_permission',
		)
	);
	register_rest_route(
		$ns,
		'/chat/store',
		array(
			'methods'             => 'GET',
			'callback'            => 'riict_chat_ep_store',
			'permission_callback' => 'riict_chat_rest_permission',
		)
	);
	register_rest_route(
		$ns,
		'/chat/conversation',
		array(
			'methods'             => 'GET',
			'callback'            => 'riict_chat_ep_conversation',
			'permission_callback' => 'riict_chat_rest_permission',
		)
	);
	register_rest_route(
		$ns,
		'/chat/send',
		array(
			'methods'             => 'POST',
			'callback'            => 'riict_chat_ep_send',
			'permission_callback' => 'riict_chat_rest_permission',
		)
	);
}
add_action( 'rest_api_init', 'riict_chat_rest_routes' );

/**
 * All possible chat partners with unread count and last message.
 *
 * @return WP_REST_Response
 */
function riict_chat_ep_users() {
	return rest_ensure_response( riict_chat_users_payload() );
}

/**
 * Creates a group chat. Every logged-in user may create one.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_chat_ep_group_create( $req ) {
	global $wpdb;
	$me      = get_current_user_id();
	$name    = sanitize_text_field( (string) $req->get_param( 'name' ) );
	$name    = wp_check_invalid_utf8( $name );
	$members = $req->get_param( 'members' );
	if ( ! is_array( $members ) ) {
		$members = array();
	}
	$members = array_unique( array_filter( array_map( 'riict_chat_user_id', $members ) ) );
	$members = array_values( array_diff( $members, array( $me ) ) );
	if ( '' === trim( $name ) ) {
		return new WP_Error( 'riict_chat_name', __( 'Please enter a group name.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	if ( riict_chat_length( $name ) > 120 ) {
		return new WP_Error( 'riict_chat_name', __( 'Group name too long.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	if ( ! $members ) {
		return new WP_Error( 'riict_chat_members', __( 'Please choose at least one member.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	if ( count( $members ) > 50 ) {
		return new WP_Error( 'riict_chat_members', __( 'Too many members.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$done = $wpdb->insert(
		riict_chat_groups_table(),
		array(
			'name'       => $name,
			'creator_id' => $me,
			'created_at' => current_time( 'mysql' ),
		),
		array( '%s', '%d', '%s' )
	);
	if ( ! $done ) {
		return new WP_Error( 'riict_chat_save', __( 'The group could not be saved.', 'riict-intranet' ), array( 'status' => 500 ) );
	}
	$group_id = (int) $wpdb->insert_id;
	$members[] = $me;
	foreach ( array_unique( $members ) as $user_id ) {
		$wpdb->insert(
			riict_chat_members_table(),
			array(
				'group_id'  => $group_id,
				'user_id'   => (int) $user_id,
				'joined_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s' )
		);
	}
	$stats = riict_chat_stats( $me );
	return array(
		'ok'    => true,
		'group' => riict_chat_group_payload( $group_id, $me, $stats ),
	);
}

/**
 * File store browser for chat attachments (same rules as the mail client).
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_chat_ep_store( $req ) {
	if ( ! function_exists( 'riict_mail_ep_store' ) ) {
		return new WP_Error( 'riict_chat_store', __( 'File store not available.', 'riict-intranet' ), array( 'status' => 500 ) );
	}
	return riict_mail_ep_store( $req );
}

/**
 * Messages of one conversation. Messages received here are marked read.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_chat_ep_conversation( $req ) {
	global $wpdb;

	$me  = get_current_user_id();
	$key = riict_chat_req_key( $req, $me );
	if ( '' === $key ) {
		if ( $req->get_param( 'user' ) ) {
			$other = riict_chat_user_id( $req->get_param( 'user' ) );
			if ( ! $other ) {
				return new WP_Error( 'riict_chat_user', __( 'User not found.', 'riict-intranet' ), array( 'status' => 400 ) );
			}
			if ( $other === (int) $me ) {
				return new WP_Error( 'riict_chat_self', __( 'Cannot chat with yourself.', 'riict-intranet' ), array( 'status' => 400 ) );
			}
		}
		return new WP_Error( 'riict_chat_access', __( 'You are not a member of this conversation.', 'riict-intranet' ), array( 'status' => 403 ) );
	}

	$table = riict_chat_table();
	$after = absint( $req->get_param( 'after' ) );
	$limit = absint( $req->get_param( 'limit' ) );
	$limit = $limit ? min( 200, $limit ) : 100;

	if ( $after ) {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE conversation = %s AND id > %d ORDER BY id DESC LIMIT %d",
				$key,
				$after,
				$limit
			),
			ARRAY_A
		);
	} else {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE conversation = %s ORDER BY id DESC LIMIT %d",
				$key,
				$limit
			),
			ARRAY_A
		);
	}
	$rows = array_reverse( (array) $rows );

	$ids = array();
	foreach ( $rows as $row ) {
		if ( (int) $row['sender_id'] === (int) $me ) {
			continue;
		}
		if ( riict_chat_is_group_key( $key ) ) {
			$ids[] = (int) $row['id'];
		} elseif ( (int) $row['recipient_id'] === (int) $me && empty( $row['read_at'] ) ) {
			$ids[] = (int) $row['id'];
		}
	}
	if ( $ids ) {
		$places = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$now    = current_time( 'mysql' );
		if ( riict_chat_is_group_key( $key ) ) {
			$values = array();
			foreach ( $ids as $id ) {
				$values[] = $wpdb->prepare( '(%d, %d, %s)', $id, $me, $now );
			}
			$wpdb->query(
				'INSERT INTO ' . riict_chat_reads_table() . ' (message_id, user_id, read_at) VALUES ' . implode( ',', $values ) .
				' ON DUPLICATE KEY UPDATE read_at = VALUES(read_at)'
			);
		} else {
			$args = array_merge( array( $now ), $ids, array( $me ) );
			$wpdb->query(
				$wpdb->prepare( "UPDATE {$table} SET read_at = %s WHERE id IN ({$places}) AND recipient_id = %d", $args )
			);
		}
	}

	$messages = array();
	foreach ( $rows as $row ) {
		$messages[] = riict_chat_message_out( $row, $me );
	}

	return array(
		'conversation' => $key,
		'messages'     => $messages,
		'hasMore'      => ! $after && count( $rows ) >= $limit,
	);
}

/* ==================================================================
 * Chat attachments (protected file store)
 * ================================================================== */

/**
 * Relative folder used for chat files (accessible to all employees).
 *
 * @return string
 */
function riict_chat_file_folder() {
	return riict_folders_shared_slug() . '/chat';
}

/**
 * Unique relative path inside the chat folder.
 *
 * @param string $name File name.
 * @return string
 */
function riict_chat_unique_path( $name ) {
	$folder = riict_chat_file_folder();
	$abs    = riict_folder_abspath( $folder );
	if ( ! $abs || ! wp_mkdir_p( $abs ) ) {
		return '';
	}
	$name = sanitize_file_name( (string) $name );
	if ( '' === $name ) {
		return '';
	}
	$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	$base = pathinfo( $name, PATHINFO_FILENAME );
	$dest = $abs . '/' . $name;
	$n    = 1;
	while ( file_exists( $dest ) ) {
		$name = $base . '-' . $n . ( $ext ? '.' . $ext : '' );
		$dest = $abs . '/' . $name;
		++$n;
	}
	return $folder . '/' . $name;
}

/**
 * Validates and stores uploaded and picked files for one message.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error files (path, name, size, mime)
 */
function riict_chat_files_from_request( $req ) {
	$limit   = min( riict_max_upload_size(), 25 * 1024 * 1024 );
	$total   = 0;
	$out     = array();
	$params  = $req->get_file_params();
	$uploads = isset( $params['files'] ) ? $params['files'] : array();

	if ( isset( $uploads['name'] ) && ! is_array( $uploads['name'] ) ) {
		$uploads = array( $uploads );
	} elseif ( isset( $uploads['name'] ) && is_array( $uploads['name'] ) ) {
		$normal = array();
		foreach ( $uploads['name'] as $i => $name ) {
			$normal[] = array(
				'name'     => $name,
				'type'     => $uploads['type'][ $i ] ?? '',
				'tmp_name' => $uploads['tmp_name'][ $i ] ?? '',
				'error'    => $uploads['error'][ $i ] ?? 0,
				'size'     => $uploads['size'][ $i ] ?? 0,
			);
		}
		$uploads = $normal;
	}

	foreach ( (array) $uploads as $file ) {
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
			continue;
		}
		$name = sanitize_file_name( (string) $file['name'] );
		$type = riict_check_filetype( $name );
		if ( '' === $name || ! in_array( strtolower( (string) ( $type['ext'] ?? '' ) ), riict_allowed_extensions(), true ) ) {
			return new WP_Error( 'riict_chat_type', __( 'This file type cannot be attached.', 'riict-intranet' ), array( 'status' => 400 ) );
		}
		$size = (int) ( $file['size'] ?? 0 );
		$total += $size;
		if ( $size > $limit || $total > $limit ) {
			return new WP_Error( 'riict_chat_big', __( 'The file is too large.', 'riict-intranet' ), array( 'status' => 400 ) );
		}
		$rel = riict_chat_unique_path( $name );
		if ( '' === $rel ) {
			return new WP_Error( 'riict_chat_store', __( 'The file could not be saved.', 'riict-intranet' ), array( 'status' => 500 ) );
		}
		if ( ! riict_store_uploaded_file( $file, riict_folder_abspath( $rel ) ) ) {
			return new WP_Error( 'riict_chat_store', __( 'The file could not be saved.', 'riict-intranet' ), array( 'status' => 500 ) );
		}
		$out[] = array(
			'path' => $rel,
			'name' => basename( $rel ),
			'size' => $size,
			'mime' => (string) ( $type['type'] ?? $file['type'] ?? '' ),
		);
	}

	$paths = $req->get_param( 'store' );
	if ( ! is_array( $paths ) ) {
		$paths = '' === (string) $paths ? array() : array( $paths );
	}
	foreach ( array_unique( $paths ) as $path ) {
		$rel = riict_sanitize_folder_path( (string) $path );
		if ( '' === $rel || ! riict_user_can_access_folder( $rel ) ) {
			return new WP_Error( 'riict_chat_store', __( 'No access to this folder.', 'riict-intranet' ), array( 'status' => 403 ) );
		}
		$abs = riict_folder_abspath( $rel );
		if ( ! $abs || ! is_file( $abs ) ) {
			return new WP_Error( 'riict_chat_notfound', __( 'Attachment not found.', 'riict-intranet' ), array( 'status' => 404 ) );
		}
		$type = riict_check_filetype( $rel );
		if ( ! in_array( strtolower( (string) ( $type['ext'] ?? '' ) ), riict_allowed_extensions(), true ) ) {
			return new WP_Error( 'riict_chat_type', __( 'This file type cannot be attached.', 'riict-intranet' ), array( 'status' => 400 ) );
		}
		$size = (int) filesize( $abs );
		$total += $size;
		if ( $total > $limit ) {
			return new WP_Error( 'riict_chat_big', __( 'The file is too large.', 'riict-intranet' ), array( 'status' => 400 ) );
		}
		$dest_rel = riict_chat_unique_path( basename( $rel ) );
		if ( '' === $dest_rel || ! riict_fs_put( riict_folder_abspath( $dest_rel ), riict_fs()->get_contents( $abs ) ) ) {
			return new WP_Error( 'riict_chat_store', __( 'The file could not be saved.', 'riict-intranet' ), array( 'status' => 500 ) );
		}
		$out[] = array(
			'path' => $dest_rel,
			'name' => basename( $dest_rel ),
			'size' => $size,
			'mime' => (string) ( $type['type'] ?? '' ),
		);
	}
	do_action( 'riict_files_changed' );
	return $out;
}

/**
 * Stores one chat message (text and/or files).
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_chat_ep_send( $req ) {
	global $wpdb;

	$me  = get_current_user_id();
	$key = riict_chat_req_key( $req, $me );
	if ( '' === $key ) {
		if ( $req->get_param( 'user' ) ) {
			$other = riict_chat_user_id( $req->get_param( 'user' ) );
			if ( ! $other ) {
				return new WP_Error( 'riict_chat_user', __( 'User not found.', 'riict-intranet' ), array( 'status' => 400 ) );
			}
			if ( $other === (int) $me ) {
				return new WP_Error( 'riict_chat_self', __( 'Cannot chat with yourself.', 'riict-intranet' ), array( 'status' => 400 ) );
			}
		}
		return new WP_Error( 'riict_chat_access', __( 'You are not a member of this conversation.', 'riict-intranet' ), array( 'status' => 403 ) );
	}

	$raw = $req->get_param( 'message' );
	$text = is_string( $raw ) ? sanitize_textarea_field( wp_unslash( $raw ) ) : '';
	$text = wp_check_invalid_utf8( $text );
	$text = trim( preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text ) );
	if ( riict_chat_length( $text ) > 5000 ) {
		return new WP_Error( 'riict_chat_long', __( 'Message too long.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$files = riict_chat_files_from_request( $req );
	if ( is_wp_error( $files ) ) {
		return $files;
	}
	if ( '' === $text && ! $files ) {
		return new WP_Error( 'riict_chat_empty', __( 'Please enter a message or attach a file.', 'riict-intranet' ), array( 'status' => 400 ) );
	}

	$table = riict_chat_table();
	$done  = $wpdb->insert(
		$table,
		array(
			'conversation' => $key,
			'sender_id'    => $me,
			'recipient_id' => riict_chat_other_from_key( $key, $me ),
			'message'      => $text,
			'created_at'   => current_time( 'mysql' ),
		),
		array( '%s', '%d', '%d', '%s', '%s' )
	);
	if ( ! $done ) {
		return new WP_Error( 'riict_chat_save', __( 'The message could not be saved.', 'riict-intranet' ), array( 'status' => 500 ) );
	}
	$id = (int) $wpdb->insert_id;

	foreach ( $files as $file ) {
		$wpdb->insert(
			riict_chat_attachments_table(),
			array(
				'message_id' => $id,
				'path'       => $file['path'],
				'name'       => $file['name'],
				'size'       => $file['size'],
				'mime'       => $file['mime'],
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	if ( riict_chat_is_group_key( $key ) ) {
		$now     = current_time( 'mysql' );
		$members = riict_chat_group_members( riict_chat_group_id( $key ) );
		foreach ( $members as $user_id ) {
			$wpdb->insert(
				riict_chat_reads_table(),
				array(
					'message_id' => $id,
					'user_id'    => (int) $user_id,
					'read_at'    => (int) $user_id === (int) $me ? $now : null,
				),
				array( '%d', '%d', '%s' )
			);
		}
	}

	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
	return riict_chat_message_out( $row ? $row : array( 'id' => $id, 'sender_id' => $me, 'message' => $text, 'created_at' => current_time( 'mysql' ) ), $me );
}

/* ==================================================================
 * Script data
 * ================================================================== */

/**
 * Texts for assets/js/chat.js.
 *
 * @return array
 */
function riict_chat_texts() {
	return array(
		'contacts'    => __( 'Chat contacts', 'riict-intranet' ),
		'conversation' => __( 'Conversation', 'riict-intranet' ),
		'emptyPeople' => __( 'No users available.', 'riict-intranet' ),
		'emptyChat'   => __( 'Choose a person or group to start chatting.', 'riict-intranet' ),
		'placeholder' => __( 'Write a message …', 'riict-intranet' ),
		'send'        => __( '➤ Send', 'riict-intranet' ),
		'search'      => __( 'Search people …', 'riict-intranet' ),
		'chatWith'    => __( 'Chat with %s', 'riict-intranet' ),
		'needMessage' => __( 'Please enter a message or attach a file.', 'riict-intranet' ),
		'tooLong'     => __( 'Message too long.', 'riict-intranet' ),
		'notFound'    => __( 'User not found.', 'riict-intranet' ),
		'error'       => __( 'Error', 'riict-intranet' ),
		'group'       => __( 'Group', 'riict-intranet' ),
		'groupNew'    => __( '＋ New group', 'riict-intranet' ),
		'groupCreate' => __( 'Create group', 'riict-intranet' ),
		'groupName'   => __( 'Group name', 'riict-intranet' ),
		'groupMembers' => __( 'Members', 'riict-intranet' ),
		'groupMembersCount' => __( '%d members', 'riict-intranet' ),
		'groupNameNeeded' => __( 'Please enter a group name.', 'riict-intranet' ),
		'groupMemberNeeded' => __( 'Please choose at least one member.', 'riict-intranet' ),
		'attachFile'  => __( 'From the computer', 'riict-intranet' ),
		'attachStore' => __( 'From the file store', 'riict-intranet' ),
		'storeTitle'  => __( 'Choose files from the file store', 'riict-intranet' ),
		'storeRoot'   => __( 'Root', 'riict-intranet' ),
		'storeUp'     => __( '↑ Up', 'riict-intranet' ),
		'add'         => __( 'Add', 'riict-intranet' ),
		'cancel'      => __( 'Cancel', 'riict-intranet' ),
		'loading'     => __( 'Loading …', 'riict-intranet' ),
	);
}

/**
 * Data for assets/js/chat.js (window.RIICT_CHAT_DATA).
 *
 * @return array
 */
function riict_chat_script_data() {
	if ( ! is_user_logged_in() || ! riict_mail_enabled() ) {
		return array();
	}

	$ns = defined( 'RIICT_MAIL_NS' ) ? RIICT_MAIL_NS : 'riict/v1';
	return array(
		'rest'   => esc_url_raw( rest_url( $ns . '/chat/' ) ),
		'nonce'  => wp_create_nonce( 'wp_rest' ),
		'me'     => get_current_user_id(),
		'users'  => riict_chat_users_payload(),
		'locale' => str_replace( '_', '-', get_locale() ),
		'open'   => absint( riict_query_key( 'riict_chat_user' ) ),
		't'      => riict_chat_texts(),
	);
}
