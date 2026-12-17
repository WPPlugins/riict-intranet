<?php
/**
 * RIICT Intranet – e-mail client.
 *
 * Every employee reads and sends the mail of his own mailbox in the
 * intranet ([riict_mail]). The administrator enters the IMAP and SMTP
 * server once; every user only stores his e-mail address and password
 * (encrypted). Connections to the intranet: attach files from the file
 * store, save attachments in the file store, write mails with templates
 * and the editor, save a mail as a post.
 *
 * @package RIICT_Intranet
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/mail-imap.php';

define( 'RIICT_MAIL_NS', 'riict/v1' );
define( 'RIICT_MAIL_PER_PAGE', 50 );
define( 'RIICT_MAIL_VIRTUAL_PREFIX', 'vfolder:' );
define( 'RIICT_MAIL_VIRTUAL_META', '_riict_mail_virtual_v1' );

/* ==================================================================
 * Settings and account
 * ================================================================== */

/**
 * Mail settings with defaults. The central server is optional: every
 * mailbox can have its own IMAP/SMTP server.
 *
 * @return array
 */
function riict_mail_settings() {
	$s = riict_get_settings();
	return array(
		'enabled'   => ! empty( $s['mail_enabled'] ),
		'page'      => (int) ( $s['mail_page'] ?? 0 ),
		'imap_host' => (string) ( $s['mail_imap_host'] ?? '' ),
		'imap_port' => (int) ( $s['mail_imap_port'] ?? 993 ),
		'imap_sec'  => (string) ( $s['mail_imap_sec'] ?? 'ssl' ),
		'smtp_host' => (string) ( $s['mail_smtp_host'] ?? '' ),
		'smtp_port' => (int) ( $s['mail_smtp_port'] ?? 465 ),
		'smtp_sec'  => (string) ( $s['mail_smtp_sec'] ?? 'ssl' ),
		'login'     => (string) ( $s['mail_login'] ?? 'email' ),
		'verify'    => ! isset( $s['mail_verify'] ) || ! empty( $s['mail_verify'] ),
		'domain'    => (string) ( $s['mail_domain'] ?? '' ),
		'own'       => ! isset( $s['mail_own'] ) || ! empty( $s['mail_own'] ),
	);
}

/**
 * Is the mail client switched on?
 *
 * @return bool
 */
function riict_mail_enabled() {
	return riict_mail_settings()['enabled'];
}

/**
 * Is a central server entered?
 *
 * @return bool
 */
function riict_mail_central() {
	$m = riict_mail_settings();
	return '' !== $m['imap_host'] && '' !== $m['smtp_host'];
}

/**
 * Settings from the settings form (called by riict_process_settings(), nonce checked there).
 *
 * @return array
 */
function riict_mail_settings_from_post() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by riict_process_settings().
	$sec = function ( $key, $default ) {
		$v = isset( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : $default;
		return in_array( $v, array( 'ssl', 'starttls', 'none' ), true ) ? $v : $default;
	};
	$out = array(
		'mail_enabled'   => empty( $_POST['mail_enabled'] ) ? 0 : 1,
		'mail_page'      => absint( $_POST['mail_page'] ?? 0 ),
		'mail_imap_host' => riict_mail_clean_host( sanitize_text_field( wp_unslash( $_POST['mail_imap_host'] ?? '' ) ) ),
		'mail_imap_port' => max( 1, min( 65535, absint( $_POST['mail_imap_port'] ?? 993 ) ) ),
		'mail_imap_sec'  => $sec( 'mail_imap_sec', 'ssl' ),
		'mail_smtp_host' => riict_mail_clean_host( sanitize_text_field( wp_unslash( $_POST['mail_smtp_host'] ?? '' ) ) ),
		'mail_smtp_port' => max( 1, min( 65535, absint( $_POST['mail_smtp_port'] ?? 465 ) ) ),
		'mail_smtp_sec'  => $sec( 'mail_smtp_sec', 'ssl' ),
		'mail_login'     => ( isset( $_POST['mail_login'] ) && 'local' === sanitize_key( wp_unslash( $_POST['mail_login'] ) ) ) ? 'local' : 'email',
		'mail_verify'    => empty( $_POST['mail_verify'] ) ? 0 : 1,
		'mail_domain'    => riict_mail_clean_host( sanitize_text_field( wp_unslash( $_POST['mail_domain'] ?? '' ) ) ),
		'mail_own'       => empty( $_POST['mail_own'] ) ? 0 : 1,
	);
	// phpcs:enable
	if ( $out['mail_enabled'] && ! $out['mail_page'] ) {
		$out['mail_page'] = riict_mail_create_page();
	}
	return $out;
}

/**
 * Host name without anything else.
 *
 * @param string $host Input.
 * @return string
 */
function riict_mail_clean_host( $host ) {
	return strtolower( preg_replace( '/[^A-Za-z0-9.\-]/', '', (string) $host ) );
}

/**
 * Creates the page with [riict_mail] (once).
 *
 * @return int Page ID.
 */
function riict_mail_create_page() {
	$existing = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			's'              => '[riict_mail]',
		)
	);
	if ( $existing ) {
		return (int) $existing[0];
	}
	$id = wp_insert_post(
		array(
			'post_title'   => __( 'E-mail', 'riict-intranet' ),
			'post_name'    => 'e-mail',
			'post_content' => '[riict_mail]',
			'post_type'    => 'page',
			'post_status'  => 'publish',
		)
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
}

/**
 * URL of the mail page ('' if there is none).
 *
 * @return string
 */
function riict_mail_page_url() {
	if ( ! riict_mail_enabled() ) {
		return '';
	}
	$id = riict_mail_settings()['page'];
	if ( ! $id || 'publish' !== get_post_status( $id ) ) {
		return '';
	}
	$url = get_permalink( $id );
	return $url ? $url : '';
}

/* ==================================================================
 * Provider presets and detection
 * ================================================================== */

/**
 * Server settings of common providers (the fields stay editable).
 *
 * @return array key => label, imap_host, imap_port, imap_sec, smtp_host, smtp_port, smtp_sec, domains, note
 */
function riict_mail_presets() {
	$p = array(
		'infomaniak' => array( 'Infomaniak', 'mail.infomaniak.com', 993, 'ssl', 'mail.infomaniak.com', 465, 'ssl', array( 'ik.me', 'etik.com' ) ),
		'hostpoint'  => array( 'Hostpoint', 'imap.mail.hostpoint.ch', 993, 'ssl', 'asmtp.mail.hostpoint.ch', 465, 'ssl', array() ),
		'cyon'       => array( 'cyon', 'mail.cyon.ch', 993, 'ssl', 'mail.cyon.ch', 465, 'ssl', array() ),
		'bluewin'    => array( 'Swisscom / Bluewin', 'imaps.bluewin.ch', 993, 'ssl', 'smtpauths.bluewin.ch', 465, 'ssl', array( 'bluewin.ch' ) ),
		'gmail'      => array( 'Gmail / Google Workspace', 'imap.gmail.com', 993, 'ssl', 'smtp.gmail.com', 465, 'ssl', array( 'gmail.com', 'googlemail.com' ) ),
		'outlook'    => array( 'Outlook.com / Microsoft 365', 'outlook.office365.com', 993, 'ssl', 'smtp.office365.com', 587, 'starttls', array( 'outlook.com', 'hotmail.com', 'live.com', 'outlook.de', 'hotmail.ch' ) ),
		'icloud'     => array( 'iCloud', 'imap.mail.me.com', 993, 'ssl', 'smtp.mail.me.com', 587, 'starttls', array( 'icloud.com', 'me.com', 'mac.com' ) ),
		'gmx'        => array( 'GMX', 'imap.gmx.net', 993, 'ssl', 'mail.gmx.net', 465, 'ssl', array( 'gmx.ch', 'gmx.de', 'gmx.net', 'gmx.at' ) ),
		'webde'      => array( 'WEB.DE', 'imap.web.de', 993, 'ssl', 'smtp.web.de', 587, 'starttls', array( 'web.de' ) ),
		'ionos'      => array( 'IONOS', 'imap.ionos.de', 993, 'ssl', 'smtp.ionos.de', 465, 'ssl', array() ),
		'strato'     => array( 'STRATO', 'imap.strato.de', 993, 'ssl', 'smtp.strato.de', 465, 'ssl', array() ),
	);
	$out = array();
	foreach ( $p as $key => $v ) {
		$out[ $key ] = array(
			'label'     => $v[0],
			'imap_host' => $v[1],
			'imap_port' => $v[2],
			'imap_sec'  => $v[3],
			'smtp_host' => $v[4],
			'smtp_port' => $v[5],
			'smtp_sec'  => $v[6],
			'domains'   => $v[7],
		);
	}
	return apply_filters( 'riict_mail_presets', $out );
}

/**
 * Can a TLS/TCP connection be opened (short timeout)?
 *
 * @param string $host   Host.
 * @param int    $port   Port.
 * @param bool   $ssl    Implicit TLS.
 * @param bool   $verify Check the certificate.
 * @return string First line of the server ('' if no connection).
 */
function riict_mail_probe( $host, $port, $ssl, $verify ) {
	if ( ! $host || false === gethostbyname( $host ) || gethostbyname( $host ) === $host && ! filter_var( $host, FILTER_VALIDATE_IP ) ) {
		return '';
	}
	$ctx  = stream_context_create(
		array(
			'ssl' => array(
				'verify_peer'      => $verify,
				'verify_peer_name' => $verify,
				'allow_self_signed' => ! $verify,
				'peer_name'        => $host,
			),
		)
	);
	$errno  = 0;
	$errstr = '';
	$sock   = @stream_socket_client( ( $ssl ? 'ssl://' : 'tcp://' ) . $host . ':' . (int) $port, $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed probe is expected.
	if ( ! $sock ) {
		return '';
	}
	stream_set_timeout( $sock, 5 );
	$line = (string) fgets( $sock );
	fclose( $sock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- network socket, not a file.
	return trim( $line );
}

/**
 * Finds the servers of an address: known provider by domain, otherwise
 * the usual host names of the domain (imap./smtp./mail.) are tried.
 *
 * @param string $email  Address.
 * @param bool   $verify Check certificates.
 * @return array|WP_Error Server settings.
 */
function riict_mail_detect( $email, $verify = true ) {
	$domain = strtolower( substr( strrchr( (string) $email, '@' ), 1 ) );
	if ( '' === $domain ) {
		return new WP_Error( 'riict_mail_detect', __( 'Please enter a valid e-mail address.', 'riict-intranet' ) );
	}
	foreach ( riict_mail_presets() as $p ) {
		if ( in_array( $domain, $p['domains'], true ) ) {
			return riict_mail_server_from( $p, $verify );
		}
	}
	$imap = null;
	foreach ( array( 'imap.' . $domain, 'mail.' . $domain, $domain ) as $host ) {
		if ( 0 === strpos( riict_mail_probe( $host, 993, true, $verify ), '* OK' ) ) {
			$imap = array( $host, 993, 'ssl' );
			break;
		}
		if ( 0 === strpos( riict_mail_probe( $host, 143, false, $verify ), '* OK' ) ) {
			$imap = array( $host, 143, 'starttls' );
			break;
		}
	}
	$smtp = null;
	foreach ( array( 'smtp.' . $domain, 'mail.' . $domain, $domain ) as $host ) {
		if ( 0 === strpos( riict_mail_probe( $host, 465, true, $verify ), '220' ) ) {
			$smtp = array( $host, 465, 'ssl' );
			break;
		}
		if ( 0 === strpos( riict_mail_probe( $host, 587, false, $verify ), '220' ) ) {
			$smtp = array( $host, 587, 'starttls' );
			break;
		}
	}
	if ( ! $imap || ! $smtp ) {
		/* translators: %s: domain */
		return new WP_Error( 'riict_mail_detect', sprintf( __( 'The mail servers of %s could not be found automatically. Please choose your provider or enter the servers manually.', 'riict-intranet' ), $domain ) );
	}
	return array(
		'imap_host' => $imap[0],
		'imap_port' => $imap[1],
		'imap_sec'  => $imap[2],
		'smtp_host' => $smtp[0],
		'smtp_port' => $smtp[1],
		'smtp_sec'  => $smtp[2],
		'verify'    => $verify,
	);
}

/**
 * Server array from a preset or form values.
 *
 * @param array $v      Values.
 * @param bool  $verify Check certificates.
 * @return array
 */
function riict_mail_server_from( $v, $verify = true ) {
	$sec = function ( $s, $d ) {
		return in_array( $s, array( 'ssl', 'starttls', 'none' ), true ) ? $s : $d;
	};
	return array(
		'imap_host' => riict_mail_clean_host( $v['imap_host'] ?? '' ),
		'imap_port' => max( 1, min( 65535, (int) ( $v['imap_port'] ?? 993 ) ) ),
		'imap_sec'  => $sec( $v['imap_sec'] ?? 'ssl', 'ssl' ),
		'smtp_host' => riict_mail_clean_host( $v['smtp_host'] ?? '' ),
		'smtp_port' => max( 1, min( 65535, (int) ( $v['smtp_port'] ?? 465 ) ) ),
		'smtp_sec'  => $sec( $v['smtp_sec'] ?? 'ssl', 'ssl' ),
		'verify'    => (bool) $verify,
	);
}

/* ==================================================================
 * Mailboxes (several per user, own server or the central one)
 * ================================================================== */

/**
 * All mailboxes of a user.
 *
 * @param int $user_id User (0 = current).
 * @return array id => mailbox
 */
function riict_mail_boxes( $user_id = 0 ) {
	$user_id = $user_id ? $user_id : get_current_user_id();
	$boxes   = get_user_meta( $user_id, '_riict_mailboxes', true );
	if ( ! is_array( $boxes ) ) {
		$boxes = array();
		$old   = get_user_meta( $user_id, '_riict_mail', true ); // up to 5.0: one mailbox
		if ( is_array( $old ) && ! empty( $old['email'] ) && ! empty( $old['pass'] ) ) {
			$old['id']     = 'm' . substr( md5( $old['email'] ), 0, 8 );
			$old['server'] = '';
			$old['sig_tpl'] = 0;
			$boxes[ $old['id'] ] = $old;
			update_user_meta( $user_id, '_riict_mailboxes', $boxes );
			delete_user_meta( $user_id, '_riict_mail' );
		}
	}
	return array_filter(
		$boxes,
		function ( $b ) {
			return is_array( $b ) && ! empty( $b['email'] ) && ! empty( $b['pass'] );
		}
	);
}

/**
 * Saves a mailbox of a user.
 *
 * @param int   $user_id User.
 * @param array $box     Mailbox (with id).
 */
function riict_mail_box_save( $user_id, $box ) {
	$boxes               = riict_mail_boxes( $user_id );
	$boxes[ $box['id'] ] = $box;
	update_user_meta( $user_id, '_riict_mailboxes', $boxes );
}

/**
 * Removes a mailbox of a user.
 *
 * @param int    $user_id User.
 * @param string $id      Mailbox id.
 */
function riict_mail_box_delete( $user_id, $id ) {
	$boxes = riict_mail_boxes( $user_id );
	unset( $boxes[ $id ] );
	update_user_meta( $user_id, '_riict_mailboxes', $boxes );
}

/**
 * Mailbox id asked for in this request (REST parameter or URL "box").
 *
 * @param string|null $set Set the id (REST permission callback).
 * @return string
 */
function riict_mail_current_box( $set = null ) {
	static $current = null;
	if ( null !== $set ) {
		$current = sanitize_key( $set );
	}
	if ( null === $current ) {
		$current = riict_has_query( 'box' ) ? riict_query_key( 'box' ) : (string) get_user_meta( get_current_user_id(), '_riict_mail_last', true );
	}
	return $current;
}

/**
 * The mailbox the user works with (the one asked for, else the first).
 *
 * @param int    $user_id User (0 = current).
 * @param string $id      Mailbox id ('' = current).
 * @return array|null
 */
function riict_mail_account( $user_id = 0, $id = '' ) {
	$boxes = riict_mail_boxes( $user_id );
	if ( ! $boxes ) {
		return null;
	}
	$id = '' !== $id ? $id : riict_mail_current_box();
	return isset( $boxes[ $id ] ) ? $boxes[ $id ] : reset( $boxes );
}

/**
 * Server settings of a mailbox (own server, else the central one).
 *
 * @param array $acc Mailbox.
 * @return array|null
 */
function riict_mail_server( $acc ) {
	if ( ! empty( $acc['server'] ) && is_array( $acc['server'] ) && ! empty( $acc['server']['imap_host'] ) ) {
		return $acc['server'];
	}
	if ( ! riict_mail_central() ) {
		return null;
	}
	$m = riict_mail_settings();
	return riict_mail_server_from( $m, $m['verify'] );
}

/**
 * Short description of the server of a mailbox (for lists).
 *
 * @param array $acc Mailbox.
 * @return string
 */
function riict_mail_server_label( $acc ) {
	if ( empty( $acc['server'] ) ) {
		return __( 'Server of the intranet', 'riict-intranet' );
	}
	foreach ( riict_mail_presets() as $p ) {
		if ( $p['imap_host'] === $acc['server']['imap_host'] ) {
			return $p['label'];
		}
	}
	return $acc['server']['imap_host'];
}

/**
 * Login name for an e-mail address (central server: according to the settings).
 *
 * @param string $email Address.
 * @return string
 */
function riict_mail_login_name( $email ) {
	return 'local' === riict_mail_settings()['login'] ? strstr( $email, '@', true ) : $email;
}

/**
 * Opens the IMAP connection of a mailbox.
 *
 * @param array|null $acc Mailbox (null = current mailbox of the user).
 * @return Riict_Imap|WP_Error
 */
function riict_mail_connect( $acc = null ) {
	$acc = $acc ? $acc : riict_mail_account();
	if ( ! $acc ) {
		return new WP_Error( 'riict_mail_no_account', __( 'No mailbox is set up yet.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$pass = isset( $acc['plain'] ) ? $acc['plain'] : riict_mail_decrypt( $acc['pass'] );
	if ( '' === $pass ) {
		return new WP_Error( 'riict_mail_password', __( 'The stored password cannot be read any more. Please enter it again under "Account".', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$srv = riict_mail_server( $acc );
	if ( ! $srv ) {
		return new WP_Error( 'riict_mail_server', __( 'No mail server is set for this mailbox.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$imap = new Riict_Imap();
	try {
		$imap->connect( $srv['imap_host'], $srv['imap_port'], $srv['imap_sec'], $srv['verify'] );
		$imap->login( $acc['user'], $pass );
	} catch ( Riict_Imap_Exception $e ) {
		$imap->logout();
		return new WP_Error( 'riict_mail_connect', $e->getMessage(), array( 'status' => 502 ) );
	}
	return $imap;
}

/**
 * Reads the mailbox form (user or administrator), finds the server and
 * tests the login. The caller has checked the nonce.
 *
 * @param array|null $old Existing mailbox (password may be kept).
 * @return array|WP_Error Mailbox ready to store.
 */
function riict_mail_box_from_post( $old ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by the caller.
	$email = isset( $_POST['riict_mail_email'] ) ? sanitize_email( wp_unslash( $_POST['riict_mail_email'] ) ) : '';
	$pass  = isset( $_POST['riict_mail_pass'] ) ? (string) wp_unslash( $_POST['riict_mail_pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password is used as entered and only stored encrypted.
	$login = isset( $_POST['riict_mail_login'] ) ? sanitize_text_field( wp_unslash( $_POST['riict_mail_login'] ) ) : '';
	$mode  = isset( $_POST['riict_mail_server'] ) ? sanitize_key( wp_unslash( $_POST['riict_mail_server'] ) ) : 'central';
	$box   = array(
		'id'        => $old ? $old['id'] : 'm' . strtolower( wp_generate_password( 8, false ) ),
		'email'     => $email,
		'name'      => isset( $_POST['riict_mail_name'] ) ? sanitize_text_field( wp_unslash( $_POST['riict_mail_name'] ) ) : '',
		'signature' => isset( $_POST['riict_mail_signature'] ) ? wp_kses_post( wp_unslash( $_POST['riict_mail_signature'] ) ) : '',
		'sig_tpl'   => isset( $_POST['riict_mail_sig_tpl'] ) ? absint( $_POST['riict_mail_sig_tpl'] ) : 0,
		'server'    => '',
	);
	$verify = ! empty( $_POST['riict_mail_verify'] ) || ! isset( $_POST['riict_mail_server'] );
	$fields = array();
	foreach ( array( 'imap_host', 'imap_port', 'imap_sec', 'smtp_host', 'smtp_port', 'smtp_sec' ) as $f ) {
		$fields[ $f ] = isset( $_POST[ 'riict_mail_' . $f ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'riict_mail_' . $f ] ) ) : '';
	}
	// phpcs:enable
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'bad_email', __( 'Please enter a valid e-mail address.', 'riict-intranet' ) );
	}
	$own_allowed = riict_mail_settings()['own'] || current_user_can( 'manage_options' );
	if ( 'central' === $mode && riict_mail_central() ) {
		$box['server'] = '';
		$box['user']   = '' !== $login ? $login : riict_mail_login_name( $email );
	} elseif ( ! $own_allowed ) {
		return new WP_Error( 'no_server', __( 'Please ask an administrator to set up the mailbox.', 'riict-intranet' ) );
	} elseif ( 'auto' === $mode ) {
		$srv = riict_mail_detect( $email, $verify );
		if ( is_wp_error( $srv ) ) {
			return $srv;
		}
		$box['server'] = $srv;
	} else {
		$presets = riict_mail_presets();
		$src     = isset( $presets[ $mode ] ) && '' === $fields['imap_host'] ? $presets[ $mode ] : $fields;
		$srv     = riict_mail_server_from( $src, $verify );
		if ( '' === $srv['imap_host'] || '' === $srv['smtp_host'] ) {
			return new WP_Error( 'no_server', __( 'Please enter the incoming and the outgoing mail server.', 'riict-intranet' ) );
		}
		$box['server'] = $srv;
	}
	if ( ! isset( $box['user'] ) ) {
		$box['user'] = '' !== $login ? $login : $email;
	}
	// keep the stored password if none was entered (same address)
	if ( '' === $pass && $old && $old['email'] === $email ) {
		$box['pass'] = $old['pass'];
		$test        = $box;
	} else {
		if ( '' === $pass ) {
			return new WP_Error( 'no_pass', __( 'Please enter the password of the mailbox.', 'riict-intranet' ) );
		}
		$test          = $box;
		$test['plain'] = $pass;
		$box['pass']   = riict_mail_encrypt( $pass );
	}
	$imap = riict_mail_connect( $test );
	if ( is_wp_error( $imap ) ) {
		return $imap;
	}
	$imap->logout();
	return $box;
}

/**
 * Handles the mailbox form on the mail page (add, change, remove).
 */
function riict_mail_handle_account() {
	if ( ! isset( $_POST['riict_mail_account_nonce'] ) || ! is_user_logged_in() ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_mail_account_nonce'] ) ), 'riict_mail_account' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'riict-intranet' ) );
	}
	$uid   = get_current_user_id();
	$back  = remove_query_arg( array( 'riict_mail_msg', 'riict_mail_account', 'box' ) );
	$id    = isset( $_POST['riict_mail_box'] ) ? sanitize_key( wp_unslash( $_POST['riict_mail_box'] ) ) : '';
	$boxes = riict_mail_boxes( $uid );
	$old   = isset( $boxes[ $id ] ) ? $boxes[ $id ] : null;
	if ( ! empty( $_POST['riict_mail_remove'] ) && $old ) {
		riict_mail_box_delete( $uid, $id );
		wp_safe_redirect( add_query_arg( array( 'riict_mail_msg' => 'removed', 'riict_mail_account' => 'list' ), $back ) );
		exit;
	}
	$box = riict_mail_box_from_post( $old );
	if ( is_wp_error( $box ) ) {
		set_transient( 'riict_mail_err_' . $uid, $box->get_error_message(), 120 );
		wp_safe_redirect( add_query_arg( array( 'riict_mail_msg' => 'failed', 'riict_mail_account' => $old ? $id : 'new' ), $back ) );
		exit;
	}
	if ( $old && ! empty( $old['added_by'] ) ) {
		$box['added_by'] = $old['added_by'];
	}
	riict_mail_box_save( $uid, $box );
	update_user_meta( $uid, '_riict_mail_last', $box['id'] );
	wp_safe_redirect( add_query_arg( array( 'riict_mail_msg' => 'saved', 'box' => $box['id'] ), $back ) );
	exit;
}
add_action( 'template_redirect', 'riict_mail_handle_account', 5 );

/**
 * Handles the mailbox form of the administrators (frontend admin panel, tab "E-mail").
 */
function riict_mail_handle_admin() {
	if ( ! isset( $_POST['riict_mail_admin_nonce'] ) || ! is_user_logged_in() ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_mail_admin_nonce'] ) ), 'riict_mail_admin' ) || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'riict-intranet' ) );
	}
	$uid   = isset( $_POST['riict_mail_user'] ) ? absint( $_POST['riict_mail_user'] ) : 0;
	$id    = isset( $_POST['riict_mail_box'] ) ? sanitize_key( wp_unslash( $_POST['riict_mail_box'] ) ) : '';
	$back  = remove_query_arg( array( 'msg', 'riict_mail_edit', 'riict_mail_user' ) );
	if ( ! $uid || ! get_userdata( $uid ) ) {
		wp_safe_redirect( add_query_arg( 'msg', 'mail_failed', $back ) );
		exit;
	}
	$boxes = riict_mail_boxes( $uid );
	$old   = isset( $boxes[ $id ] ) ? $boxes[ $id ] : null;
	if ( ! empty( $_POST['riict_mail_remove'] ) && $old ) {
		riict_mail_box_delete( $uid, $id );
		wp_safe_redirect( add_query_arg( 'msg', 'mail_removed', $back ) );
		exit;
	}
	$box = riict_mail_box_from_post( $old );
	if ( is_wp_error( $box ) ) {
		set_transient( 'riict_mail_err_' . get_current_user_id(), $box->get_error_message(), 120 );
		wp_safe_redirect( add_query_arg( array( 'msg' => 'mail_failed', 'riict_mail_edit' => $old ? $id : 'new', 'riict_mail_user' => $uid ), $back ) );
		exit;
	}
	$box['added_by'] = get_current_user_id();
	riict_mail_box_save( $uid, $box );
	wp_safe_redirect( add_query_arg( 'msg', 'mail_saved', $back ) );
	exit;
}
add_action( 'template_redirect', 'riict_mail_handle_admin', 5 );

/* ==================================================================
 * Signature (own text or a document template)
 * ================================================================== */

/**
 * Signature of a mailbox as HTML, placeholders filled.
 *
 * @param array $acc    Mailbox.
 * @param int   $tpl_id Template (0 = the mailbox's choice, -1 = own text).
 * @return string
 */
function riict_mail_signature_html( $acc, $tpl_id = 0 ) {
	if ( ! $acc ) {
		return '';
	}
	$tpl_id = 0 === $tpl_id ? (int) ( $acc['sig_tpl'] ?? 0 ) : $tpl_id;
	$user   = wp_get_current_user();
	$values = array(
		'E-Mail'  => $acc['email'],
		'E-mail'  => $acc['email'],
		'Email'   => $acc['email'],
		'Name'    => '' !== ( $acc['name'] ?? '' ) ? $acc['name'] : $user->display_name,
		'Vorname' => $user->first_name,
		'Nachname' => $user->last_name,
		'Telefon' => (string) get_user_meta( $user->ID, 'riict_phone', true ),
	);
	if ( $tpl_id > 0 && function_exists( 'riict_template_can_view' ) && riict_template_can_view( $tpl_id ) ) {
		$html = riict_templates_fill( get_post( $tpl_id )->post_content, '', $values );
		return riict_mail_flatten_widgets( $html );
	}
	$own = (string) ( $acc['signature'] ?? '' );
	if ( '' === trim( $own ) ) {
		return '';
	}
	$own = function_exists( 'riict_templates_fill' ) ? riict_templates_fill( $own, '', $values ) : $own;
	return wpautop( $own );
}

/**
 * Templates offered as signature: those named "Signatur…"/"Signature…" or of
 * a type with that name; if there are none, all templates the user may use.
 *
 * @param int $keep Template that must be in the list (current choice).
 * @return WP_Post[]
 */
function riict_mail_signature_templates( $keep = 0 ) {
	if ( ! function_exists( 'riict_get_templates' ) ) {
		return array();
	}
	$all   = riict_get_templates( true );
	$arten = riict_get_arten();
	$sig   = array_values(
		array_filter(
			$all,
			function ( $t ) use ( $arten, $keep ) {
				$art = get_post_meta( $t->ID, '_riict_art', true );
				return (int) $t->ID === (int) $keep || preg_match( '/signat/i', $t->post_title ) || preg_match( '/signat/i', $art . ' ' . ( $arten[ $art ] ?? '' ) );
			}
		)
	);
	return $sig ? $sig : $all;
}

/**
 * Inner HTML of the editor widgets (a template as plain e-mail HTML).
 *
 * @param string $html Editor content.
 * @return string
 */
function riict_mail_flatten_widgets( $html ) {
	$html = riict_fpb_kses( $html );
	if ( function_exists( 'riict_fpb_strip_editor_markup' ) ) {
		$html = riict_fpb_strip_editor_markup( $html );
	}
	if ( false === strpos( $html, 'fpb-widget' ) || ! class_exists( 'DOMDocument' ) ) {
		return $html;
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div id="r">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$xp  = new DOMXPath( $doc );
	$out = '';
	foreach ( $xp->query( '//*[contains(concat(" ", normalize-space(@class), " "), " fpb-widget-content ")]' ) as $c ) {
		// only the outermost widgets
		$parent = $c->parentNode ? $c->parentNode->parentNode : null;
		$nested = false;
		for ( $n = $parent; $n && 'r' !== ( $n instanceof DOMElement ? $n->getAttribute( 'id' ) : 'r' ); $n = $n->parentNode ) {
			if ( $n instanceof DOMElement && false !== strpos( ' ' . $n->getAttribute( 'class' ) . ' ', ' fpb-widget-content ' ) ) {
				$nested = true;
				break;
			}
		}
		if ( $nested ) {
			continue;
		}
		foreach ( $c->childNodes as $child ) {
			$out .= $doc->saveHTML( $child );
		}
	}
	return '' !== $out ? $out : $html;
}

/* ==================================================================
 * Shortcode [riict_mail]
 * ================================================================== */

/**
 * The mail client.
 *
 * @return string
 */
function riict_mail_shortcode() {
	if ( ! riict_is_pro() ) {
		return riict_pro_notice( __( 'The e-mail client', 'riict-intranet' ) );
	}
	if ( ! is_user_logged_in() ) {
		return '';
	}
	if ( ! riict_mail_enabled() ) {
		return '<div class="riict-intranet-container"><p>' . esc_html__( 'The e-mail client is not set up yet. An administrator can switch it on under Settings & documentation → E-mail.', 'riict-intranet' ) . '</p></div>';
	}
	riict_enqueue_script( 'riict-mail' );
	riict_enqueue_script( 'riict-chat' );
	wp_enqueue_style( 'riict-mail', RIICT_PLUGIN_URL . 'assets/css/mail.css', array(), riict_asset_version( 'assets/css/mail.css' ) );

	$boxes = riict_mail_boxes();
	$acc   = riict_mail_account();
	$msgs  = array(
		'saved'   => array( 'success', __( 'Mailbox saved.', 'riict-intranet' ) ),
		'removed' => array( 'success', __( 'Mailbox removed from the intranet.', 'riict-intranet' ) ),
		'failed'  => array( 'error', __( 'The mailbox could not be saved.', 'riict-intranet' ) ),
	);
	$msg   = riict_query_key( 'riict_mail_msg' );
	$view  = riict_query_key( 'riict_mail_account' );

	ob_start();
	echo '<div class="riict-intranet-container riict-mail-wrap">';
	if ( isset( $msgs[ $msg ] ) ) {
		echo '<div class="riict-notice-' . esc_attr( $msgs[ $msg ][0] ) . '">' . esc_html( $msgs[ $msg ][1] );
		if ( 'failed' === $msg ) {
			$err = get_transient( 'riict_mail_err_' . get_current_user_id() );
			if ( $err ) {
				echo ' ' . esc_html( $err );
			}
		}
		echo '</div>';
	}
	if ( ! $boxes || 'new' === $view ) {
		riict_mail_render_box_form( null, false );
	} elseif ( 'list' === $view ) {
		riict_mail_render_box_list( $boxes );
	} elseif ( '' !== $view && isset( $boxes[ $view ] ) ) {
		riict_mail_render_box_form( $boxes[ $view ], false );
	} else {
		if ( $acc && (string) get_user_meta( get_current_user_id(), '_riict_mail_last', true ) !== $acc['id'] ) {
			update_user_meta( get_current_user_id(), '_riict_mail_last', $acc['id'] );
		}
		riict_mail_render_app( $acc, $boxes );
	}
	echo '</div>';
	return ob_get_clean();
}
add_shortcode( 'riict_mail', 'riict_mail_shortcode' );

/**
 * List of the user's mailboxes.
 *
 * @param array $boxes Mailboxes.
 */
function riict_mail_render_box_list( $boxes ) {
	echo '<div class="riict-mail-setup">';
	echo '<h2>' . esc_html__( '✉️ My mailboxes', 'riict-intranet' ) . '</h2>';
	echo '<table class="riict-templates-table"><thead><tr><th>' . esc_html__( 'E-mail address', 'riict-intranet' ) . '</th><th>' . esc_html__( 'Server', 'riict-intranet' ) . '</th><th></th></tr></thead><tbody>';
	foreach ( $boxes as $b ) {
		echo '<tr><td><strong>' . esc_html( $b['email'] ) . '</strong>';
		if ( ! empty( $b['added_by'] ) ) {
			echo '<br><small>' . esc_html__( 'set up by the administration', 'riict-intranet' ) . '</small>';
		}
		echo '</td><td>' . esc_html( riict_mail_server_label( $b ) ) . '</td><td class="riict-templates-row-actions">';
		echo '<a class="riict-doc-download-btn" href="' . esc_url( add_query_arg( 'box', $b['id'], remove_query_arg( array( 'riict_mail_account', 'riict_mail_msg' ) ) ) ) . '">' . esc_html__( 'Open', 'riict-intranet' ) . '</a> ';
		echo '<a class="riict-edit-btn" href="' . esc_url( add_query_arg( 'riict_mail_account', $b['id'], remove_query_arg( 'riict_mail_msg' ) ) ) . '">' . esc_html__( '✏️ Edit', 'riict-intranet' ) . '</a>';
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p><a class="riict-doc-download-btn" href="' . esc_url( add_query_arg( 'riict_mail_account', 'new', remove_query_arg( 'riict_mail_msg' ) ) ) . '">' . esc_html__( '➕ Add mailbox', 'riict-intranet' ) . '</a> ';
	echo '<a class="riict-doc-download-btn riict-btn-secondary" href="' . esc_url( remove_query_arg( array( 'riict_mail_account', 'riict_mail_msg' ) ) ) . '">' . esc_html__( '← Back to the mail', 'riict-intranet' ) . '</a></p>';
	echo '</div>';
}

/**
 * Fields of the mailbox form (shared by the mail page and the admin panel).
 *
 * @param array|null $box   Mailbox or null.
 * @param bool       $admin Form of the administration.
 */
function riict_mail_box_fields( $box, $admin ) {
	$m        = riict_mail_settings();
	$user     = wp_get_current_user();
	$central  = riict_mail_central();
	$own      = $m['own'] || current_user_can( 'manage_options' );
	$srv      = $box && ! empty( $box['server'] ) ? $box['server'] : null;
	$mode     = $srv ? 'manual' : ( $central ? 'central' : 'auto' );
	if ( $srv ) {
		foreach ( riict_mail_presets() as $key => $p ) {
			if ( $p['imap_host'] === $srv['imap_host'] && $p['smtp_host'] === $srv['smtp_host'] ) {
				$mode = $key;
			}
		}
	}
	$email = $box ? $box['email'] : ( $admin ? '' : $user->user_email );
	echo '<p><label for="riict_mail_email">' . esc_html__( 'E-mail address', 'riict-intranet' ) . '</label><br>';
	echo '<input type="email" name="riict_mail_email" id="riict_mail_email" required value="' . esc_attr( $email ) . '" placeholder="' . esc_attr( $m['domain'] ? 'name@' . $m['domain'] : 'name@example.com' ) . '" style="width:100%;padding:10px;"></p>';
	echo '<p><label for="riict_mail_pass">' . esc_html__( 'Password of the mailbox', 'riict-intranet' ) . '</label><br>';
	echo '<input type="password" name="riict_mail_pass" id="riict_mail_pass" autocomplete="new-password" ' . ( $box ? '' : 'required' ) . ' style="width:100%;padding:10px;">';
	if ( $box ) {
		echo '<small>' . esc_html__( 'Leave empty to keep the stored password.', 'riict-intranet' ) . '</small>';
	}
	echo '</p>';
	if ( $own || $central ) {
		echo '<fieldset class="riict-mail-serverbox"><legend>' . esc_html__( 'Mail server', 'riict-intranet' ) . '</legend>';
		echo '<p><select name="riict_mail_server" id="riict_mail_server" style="width:100%;padding:8px;">';
		if ( $central ) {
			echo '<option value="central"' . selected( $mode, 'central', false ) . '>' . esc_html( sprintf( /* translators: %s: host name */ __( 'Server of the intranet (%s)', 'riict-intranet' ), $m['imap_host'] ) ) . '</option>';
		}
		if ( $own ) {
			echo '<option value="auto"' . selected( $mode, 'auto', false ) . '>' . esc_html__( '🔍 Find automatically from the e-mail address', 'riict-intranet' ) . '</option>';
			echo '<optgroup label="' . esc_attr__( 'Provider', 'riict-intranet' ) . '">';
			foreach ( riict_mail_presets() as $key => $p ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $mode, $key, false ) . '>' . esc_html( $p['label'] ) . '</option>';
			}
			echo '</optgroup>';
			echo '<option value="manual"' . selected( $mode, 'manual', false ) . '>' . esc_html__( '✏️ Enter manually', 'riict-intranet' ) . '</option>';
		}
		echo '</select></p>';
		if ( $own ) {
			$v   = $srv ? $srv : array( 'imap_host' => '', 'imap_port' => 993, 'imap_sec' => 'ssl', 'smtp_host' => '', 'smtp_port' => 465, 'smtp_sec' => 'ssl', 'verify' => true );
			$sel = function ( $name, $value ) {
				$out = '<select name="' . esc_attr( $name ) . '">';
				foreach ( array( 'ssl' => 'SSL/TLS', 'starttls' => 'STARTTLS', 'none' => __( 'None', 'riict-intranet' ) ) as $k => $l ) {
					$out .= '<option value="' . esc_attr( $k ) . '"' . selected( $value, $k, false ) . '>' . esc_html( $l ) . '</option>';
				}
				return $out . '</select>';
			};
			echo '<div class="riict-mail-manual"' . ( in_array( $mode, array( 'central', 'auto' ), true ) ? ' hidden' : '' ) . '>';
			echo '<p class="riict-mail-srvrow"><label>' . esc_html__( 'Incoming mail (IMAP)', 'riict-intranet' ) . '<br><input type="text" name="riict_mail_imap_host" value="' . esc_attr( $v['imap_host'] ) . '" placeholder="imap.example.com"></label>';
			echo '<label>' . esc_html__( 'Port', 'riict-intranet' ) . '<br><input type="number" name="riict_mail_imap_port" value="' . esc_attr( $v['imap_port'] ) . '"></label>';
			echo '<label>' . esc_html__( 'Encryption', 'riict-intranet' ) . '<br>' . $sel( 'riict_mail_imap_sec', $v['imap_sec'] ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			echo '<p class="riict-mail-srvrow"><label>' . esc_html__( 'Outgoing mail (SMTP)', 'riict-intranet' ) . '<br><input type="text" name="riict_mail_smtp_host" value="' . esc_attr( $v['smtp_host'] ) . '" placeholder="smtp.example.com"></label>';
			echo '<label>' . esc_html__( 'Port', 'riict-intranet' ) . '<br><input type="number" name="riict_mail_smtp_port" value="' . esc_attr( $v['smtp_port'] ) . '"></label>';
			echo '<label>' . esc_html__( 'Encryption', 'riict-intranet' ) . '<br>' . $sel( 'riict_mail_smtp_sec', $v['smtp_sec'] ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			echo '</div>';
			echo '<p><label>' . esc_html__( 'User name for the server (if not the e-mail address)', 'riict-intranet' ) . '<br><input type="text" name="riict_mail_login" value="' . esc_attr( $box && $box['user'] !== $box['email'] ? $box['user'] : '' ) . '" style="width:100%;padding:8px;"></label></p>';
			echo '<p><label><input type="checkbox" name="riict_mail_verify" value="1"' . checked( ! $srv || ! empty( $srv['verify'] ), true, false ) . '> ' . esc_html__( 'Check the certificate of the server (recommended)', 'riict-intranet' ) . '</label></p>';
		}
		echo '<small>' . esc_html__( 'Gmail, iCloud and others with two-step login need an app password instead of the normal password.', 'riict-intranet' ) . '</small>';
		echo '</fieldset>';
	}
	echo '<p><label for="riict_mail_name">' . esc_html__( 'Sender name', 'riict-intranet' ) . '</label><br>';
	echo '<input type="text" name="riict_mail_name" id="riict_mail_name" value="' . esc_attr( $box ? $box['name'] : ( $admin ? '' : $user->display_name ) ) . '" style="width:100%;padding:10px;"></p>';

	// signature: template or own text
	$cur  = $box ? (int) ( $box['sig_tpl'] ?? 0 ) : 0;
	$tpls = riict_mail_signature_templates( $cur );
	echo '<p><label for="riict_mail_sig_tpl">' . esc_html__( 'Signature', 'riict-intranet' ) . '</label><br>';
	echo '<select name="riict_mail_sig_tpl" id="riict_mail_sig_tpl" style="width:100%;padding:8px;">';
	echo '<option value="0">' . esc_html__( 'Own text (below)', 'riict-intranet' ) . '</option>';
	foreach ( $tpls as $t ) {
		echo '<option value="' . esc_attr( $t->ID ) . '"' . selected( $cur, $t->ID, false ) . '>' . esc_html( sprintf( /* translators: %s: template name */ __( 'Template: %s', 'riict-intranet' ), $t->post_title ) ) . '</option>';
	}
	echo '</select></p>';
	echo '<p class="riict-mail-sig-own"' . ( $cur ? ' hidden' : '' ) . '><textarea name="riict_mail_signature" id="riict_mail_signature" rows="4" style="width:100%;padding:10px;">' . esc_textarea( $box ? $box['signature'] : '' ) . '</textarea>';
	echo '<small>' . esc_html__( 'Simple HTML is allowed (e.g. <b>, <br>). Placeholders: {{Name}}, {{E-Mail}}, {{Abteilung}}, {{Datum}}.', 'riict-intranet' ) . '</small></p>';
	echo '<p class="riict-templates-help">' . esc_html__( 'A template used as signature can contain a logo, a table and the placeholders {{Name}}, {{E-Mail}}, {{Benutzer}}, {{Abteilung}}, {{Telefon}} – they are filled in for every mailbox. Templates whose name starts with "Signatur" (or of a type "Signatur") are offered here.', 'riict-intranet' ) . '</p>';
}

/**
 * Form to add or change a mailbox (mail page).
 *
 * @param array|null $box   Mailbox or null.
 * @param bool       $admin Unused (kept for the admin form).
 */
function riict_mail_render_box_form( $box, $admin = false ) {
	$boxes = riict_mail_boxes();
	echo '<div class="riict-mail-setup">';
	echo '<h2>' . esc_html( $box ? __( '✉️ Mailbox', 'riict-intranet' ) : ( $boxes ? __( '✉️ Add mailbox', 'riict-intranet' ) : __( '✉️ Set up your mailbox', 'riict-intranet' ) ) ) . '</h2>';
	if ( ! $box ) {
		echo '<p>' . esc_html__( 'Enter the e-mail address and the password of the mailbox. The server is found from the address or chosen from the list; the password is stored encrypted and tested before saving.', 'riict-intranet' ) . '</p>';
	}
	echo '<form method="post" class="riict-frontend-form riict-mail-boxform">';
	wp_nonce_field( 'riict_mail_account', 'riict_mail_account_nonce' );
	echo '<input type="hidden" name="riict_mail_box" value="' . esc_attr( $box ? $box['id'] : '' ) . '">';
	riict_mail_box_fields( $box, false );
	echo '<p><button type="submit" class="riict-doc-download-btn">' . esc_html__( '💾 Test and save', 'riict-intranet' ) . '</button> ';
	if ( $boxes ) {
		echo '<a class="riict-doc-download-btn riict-btn-secondary" href="' . esc_url( add_query_arg( 'riict_mail_account', 'list', remove_query_arg( 'riict_mail_msg' ) ) ) . '">' . esc_html__( 'Cancel', 'riict-intranet' ) . '</a> ';
	}
	if ( $box ) {
		echo '<button type="submit" name="riict_mail_remove" value="1" formnovalidate class="riict-delete-btn" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Remove the mailbox from the intranet? The mails on the server are not touched.', 'riict-intranet' ) ) ) . ');">' . esc_html__( 'Remove mailbox', 'riict-intranet' ) . '</button>';
	}
	echo '</p></form></div>';
}

/**
 * Tab "E-mail" in the frontend admin panel: mailboxes of all users.
 */
function riict_mail_admin_tab() {
	$msgs = array(
		'mail_saved'   => array( 'success', __( 'Mailbox saved.', 'riict-intranet' ) ),
		'mail_removed' => array( 'success', __( 'Mailbox removed from the intranet.', 'riict-intranet' ) ),
		'mail_failed'  => array( 'error', __( 'The mailbox could not be saved.', 'riict-intranet' ) ),
	);
	$msg = riict_query_key( 'msg' );
	if ( isset( $msgs[ $msg ] ) ) {
		echo '<div class="riict-admin-notice riict-admin-' . esc_attr( $msgs[ $msg ][0] ) . '">' . esc_html( $msgs[ $msg ][1] );
		if ( 'mail_failed' === $msg ) {
			$err = get_transient( 'riict_mail_err_' . get_current_user_id() );
			if ( $err ) {
				echo ' ' . esc_html( $err );
			}
		}
		echo '</div>';
	}
	riict_enqueue_script( 'riict-mail' );
	wp_enqueue_style( 'riict-mail', RIICT_PLUGIN_URL . 'assets/css/mail.css', array(), riict_asset_version( 'assets/css/mail.css' ) );

	echo '<h2 class="riict-admin-heading">' . esc_html__( '✉️ Mailboxes', 'riict-intranet' ) . '</h2>';
	if ( ! riict_mail_enabled() ) {
		echo '<div class="riict-admin-notice riict-admin-error">' . esc_html__( 'The e-mail client is switched off (Settings & documentation → E-mail).', 'riict-intranet' ) . '</div>';
	}
	echo '<p class="riict-admin-desc">' . esc_html__( 'Set up mailboxes for employees, e.g. when every mailbox is created separately at the provider. The employee then finds the mailbox on the mail page without entering anything. Several mailboxes per employee are possible (e.g. info@).', 'riict-intranet' ) . '</p>';

	$edit_uid = riict_query_int( 'riict_mail_user' );
	$edit_id  = riict_query_key( 'riict_mail_edit' );
	$edit_box = null;
	if ( $edit_uid && '' !== $edit_id && 'new' !== $edit_id ) {
		$all      = riict_mail_boxes( $edit_uid );
		$edit_box = isset( $all[ $edit_id ] ) ? $all[ $edit_id ] : null;
	}

	echo '<div class="riict-admin-card riict-mail-setup">';
	echo '<h3 class="riict-admin-card-title">' . esc_html( $edit_box ? __( 'Change mailbox', 'riict-intranet' ) : __( '➕ Add mailbox for an employee', 'riict-intranet' ) ) . '</h3>';
	echo '<form method="post" class="riict-frontend-form riict-mail-boxform">';
	wp_nonce_field( 'riict_mail_admin', 'riict_mail_admin_nonce' );
	echo '<input type="hidden" name="riict_mail_box" value="' . esc_attr( $edit_box ? $edit_box['id'] : '' ) . '">';
	echo '<p><label for="riict_mail_user">' . esc_html__( 'Employee', 'riict-intranet' ) . '</label><br><select name="riict_mail_user" id="riict_mail_user" required style="width:100%;padding:8px;"' . ( $edit_box ? ' disabled' : '' ) . '>';
	echo '<option value="">' . esc_html__( '— Please select —', 'riict-intranet' ) . '</option>';
	foreach ( get_users( array( 'orderby' => 'display_name', 'number' => 2000, 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $u ) {
		echo '<option value="' . esc_attr( $u->ID ) . '"' . selected( $edit_uid, (int) $u->ID, false ) . '>' . esc_html( $u->display_name . ' (' . $u->user_email . ')' ) . '</option>';
	}
	echo '</select></p>';
	if ( $edit_box ) {
		echo '<input type="hidden" name="riict_mail_user" value="' . esc_attr( $edit_uid ) . '">';
	}
	riict_mail_box_fields( $edit_box, true );
	echo '<p><button type="submit" class="riict-admin-btn riict-admin-btn-primary">' . esc_html__( '💾 Test and save', 'riict-intranet' ) . '</button>';
	if ( $edit_box ) {
		echo ' <a class="riict-admin-btn" href="' . esc_url( remove_query_arg( array( 'riict_mail_edit', 'riict_mail_user', 'msg' ) ) ) . '">' . esc_html__( 'Cancel', 'riict-intranet' ) . '</a>';
	}
	echo '</p></form></div>';

	// all mailboxes
	$rows = array();
	foreach ( get_users( array( 'meta_key' => '_riict_mailboxes', 'number' => 2000 ) ) as $u ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin list, small.
		foreach ( riict_mail_boxes( $u->ID ) as $b ) {
			$rows[] = array( $u, $b );
		}
	}
	foreach ( get_users( array( 'meta_key' => '_riict_mail', 'number' => 2000 ) ) as $u ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- mailboxes of version 5.0, converted on first use.
		foreach ( riict_mail_boxes( $u->ID ) as $b ) {
			$rows[] = array( $u, $b );
		}
	}
	echo '<h3 class="riict-admin-heading" style="margin-top:24px">' . esc_html__( 'Mailboxes of the employees', 'riict-intranet' ) . '</h3>';
	if ( ! $rows ) {
		echo '<div class="riict-admin-empty">' . esc_html__( 'No mailboxes yet.', 'riict-intranet' ) . '</div>';
		return;
	}
	echo '<table class="riict-admin-table"><thead><tr><th>' . esc_html__( 'Employee', 'riict-intranet' ) . '</th><th>' . esc_html__( 'E-mail address', 'riict-intranet' ) . '</th><th>' . esc_html__( 'Server', 'riict-intranet' ) . '</th><th>' . esc_html__( 'Set up by', 'riict-intranet' ) . '</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		list( $u, $b ) = $r;
		$by            = ! empty( $b['added_by'] ) ? get_userdata( $b['added_by'] ) : null;
		echo '<tr><td>' . esc_html( $u->display_name ) . '</td><td>' . esc_html( $b['email'] ) . '</td><td>' . esc_html( riict_mail_server_label( $b ) ) . '</td>';
		echo '<td>' . esc_html( $by ? $by->display_name : __( 'the employee', 'riict-intranet' ) ) . '</td><td>';
		echo '<a class="riict-admin-btn riict-admin-btn-small" href="' . esc_url( add_query_arg( array( 'riict_mail_user' => $u->ID, 'riict_mail_edit' => $b['id'] ), remove_query_arg( 'msg' ) ) ) . '">' . esc_html__( '✏️ Edit', 'riict-intranet' ) . '</a> ';
		echo '<form method="post" style="display:inline" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Remove the mailbox from the intranet? The mails on the server are not touched.', 'riict-intranet' ) ) ) . ');">';
		wp_nonce_field( 'riict_mail_admin', 'riict_mail_admin_nonce' );
		echo '<input type="hidden" name="riict_mail_user" value="' . esc_attr( $u->ID ) . '"><input type="hidden" name="riict_mail_box" value="' . esc_attr( $b['id'] ) . '">';
		echo '<button type="submit" name="riict_mail_remove" value="1" class="riict-admin-btn riict-admin-btn-danger riict-admin-btn-small">' . esc_html__( '🗑️ Delete', 'riict-intranet' ) . '</button></form>';
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * The mail application (markup; the logic is in assets/js/mail.js).
 *
 * @param array $acc   Current mailbox.
 * @param array $boxes All mailboxes of the user.
 */
function riict_mail_render_app( $acc, $boxes = array() ) {
	echo '<div class="riict-mail" id="riict-mail">';
	echo '<div class="riict-mail-bar">';
	echo '<button type="button" class="riict-new-post-btn riict-mail-new" data-act="compose">' . esc_html__( '✏️ New e-mail', 'riict-intranet' ) . '</button>';
	echo '<input type="search" class="riict-mail-search" placeholder="' . esc_attr__( 'Search subject, sender, recipient, text …', 'riict-intranet' ) . '">';
	echo '<label class="riict-mail-all-label"><input type="checkbox" class="riict-mail-all"> ' . esc_html__( 'All folders', 'riict-intranet' ) . '</label>';
	echo '<button type="button" class="riict-mail-refresh" data-act="refresh" title="' . esc_attr__( 'Refresh', 'riict-intranet' ) . '">⟳</button>';
	echo '<button type="button" class="riict-mail-refresh riict-mail-vacation-btn" data-act="vacation" title="' . esc_attr__( '🏖 Absence', 'riict-intranet' ) . '">🏖</button>';
	if ( count( $boxes ) > 1 ) {
		echo '<select class="riict-mail-boxes" aria-label="' . esc_attr__( 'Mailbox', 'riict-intranet' ) . '">';
		foreach ( $boxes as $b ) {
			echo '<option value="' . esc_attr( add_query_arg( 'box', $b['id'], remove_query_arg( array( 'riict_mail_msg', 'riict_mail_account', 'riict_mail_folder', 'riict_mail_uid' ) ) ) ) . '"' . selected( $acc['id'], $b['id'], false ) . '>' . esc_html( $b['email'] ) . '</option>';
		}
		echo '</select>';
	} else {
		echo '<span class="riict-mail-who">' . esc_html( $acc['email'] ) . '</span>';
	}
	echo '<a class="riict-mail-account" href="' . esc_url( add_query_arg( 'riict_mail_account', 'list', remove_query_arg( 'riict_mail_msg' ) ) ) . '">' . esc_html__( '⚙️ Mailboxes', 'riict-intranet' ) . '</a>';
	echo '</div>';
	echo '<span id="riict-mail-new" class="riict-mail-anchor"></span>';
	echo '<div class="riict-mail-tabs" role="tablist" aria-label="' . esc_attr__( 'Mail and chat', 'riict-intranet' ) . '">';
	echo '<button type="button" class="riict-mail-tab is-active" data-chat-tab="mail" role="tab" aria-selected="true">' . esc_html__( '✉️ E-mail', 'riict-intranet' ) . '</button>';
	echo '<button type="button" class="riict-mail-tab riict-chat-tab" data-chat-tab="chat" role="tab" aria-selected="false">' . esc_html__( '💬 Chat', 'riict-intranet' ) . '<span class="riict-chat-tab-badge" hidden></span></button>';
	echo '</div>';

	echo '<div class="riict-mail-view riict-mail-view-mail">';
	echo '<div class="riict-mail-msg-tabs" role="tablist" aria-label="' . esc_attr__( 'Messages', 'riict-intranet' ) . '" hidden></div>';
	echo '<div class="riict-mail-main">';
	echo '<nav class="riict-mail-folders" aria-label="' . esc_attr__( 'Folders', 'riict-intranet' ) . '"></nav>';
	echo '<section class="riict-mail-list" aria-label="' . esc_attr__( 'Messages', 'riict-intranet' ) . '"></section>';
	echo '<section class="riict-mail-read" aria-label="' . esc_attr__( 'Message', 'riict-intranet' ) . '"><div class="riict-mail-empty">' . esc_html__( 'Select a message.', 'riict-intranet' ) . '</div></section>';
	echo '</div>';
	echo '</div>';

	echo '<div class="riict-mail-view riict-mail-view-chat" hidden>';
	echo '<nav class="riict-chat-people" aria-label="' . esc_attr__( 'Chat contacts', 'riict-intranet' ) . '">';
	echo '<div class="riict-chat-people-head">' . esc_html__( 'Chat contacts', 'riict-intranet' ) . '</div>';
	echo '<input type="search" class="riict-chat-search" placeholder="' . esc_attr__( 'Search people …', 'riict-intranet' ) . '">';
	echo '<div class="riict-chat-people-list"></div>';
	echo '</nav>';
	echo '<section class="riict-chat-thread" aria-label="' . esc_attr__( 'Conversation', 'riict-intranet' ) . '">';
	echo '<div class="riict-chat-empty">' . esc_html__( 'Choose a person or group to start chatting.', 'riict-intranet' ) . '</div>';
	echo '</section>';
	echo '</div>';

	// Compose window with the editor of the intranet (Word functions, templates).
	echo '<div class="riict-mail-compose" hidden>';
	echo '<form class="riict-mail-compose-form" onsubmit="return false;">';
	echo '<div class="riict-mail-compose-head"><strong class="riict-mail-compose-title">' . esc_html__( 'New e-mail', 'riict-intranet' ) . '</strong>';
	echo '<button type="button" class="riict-mail-x" data-act="close-compose" title="' . esc_attr__( 'Close', 'riict-intranet' ) . '">✕</button></div>';
	echo '<div class="riict-mail-fields">';
	echo '<label>' . esc_html__( 'From', 'riict-intranet' ) . '<input type="text" class="riict-mail-from" value="' . esc_attr( ( $acc['name'] ? $acc['name'] . ' ' : '' ) . '<' . $acc['email'] . '>' ) . '" readonly></label>';
	echo '<label>' . esc_html__( 'To', 'riict-intranet' ) . '<input type="text" name="to" autocomplete="off" list="riict-mail-contacts"></label>';
	echo '<label>' . esc_html__( 'Cc', 'riict-intranet' ) . '<input type="text" name="cc" autocomplete="off" list="riict-mail-contacts"></label>';
	echo '<label class="riict-mail-bcc" hidden>' . esc_html__( 'Bcc', 'riict-intranet' ) . '<input type="text" name="bcc" autocomplete="off" list="riict-mail-contacts"></label>';
	echo '<label>' . esc_html__( 'Subject', 'riict-intranet' ) . '<input type="text" name="subject"></label>';
	echo '<datalist id="riict-mail-contacts"></datalist>';
	echo '</div>';
	echo '<div class="riict-mail-compose-tools">';
	echo '<select class="riict-mail-template"><option value="">' . esc_html__( '📑 Insert template …', 'riict-intranet' ) . '</option></select> ';
	echo '<select class="riict-mail-sigsel" title="' . esc_attr__( 'Signature', 'riict-intranet' ) . '"></select> ';
	echo '<button type="button" class="riict-doc-download-btn riict-btn-secondary" data-act="attach-upload">' . esc_html__( '📎 From the computer', 'riict-intranet' ) . '</button> ';
	echo '<button type="button" class="riict-doc-download-btn riict-btn-secondary" data-act="attach-store">' . esc_html__( '📂 From the file store', 'riict-intranet' ) . '</button> ';
	echo '<button type="button" class="riict-mail-link" data-act="show-bcc">' . esc_html__( '+ Bcc', 'riict-intranet' ) . '</button>';
	echo '<input type="file" class="riict-mail-files" multiple hidden>';
	echo '</div>';
	echo '<ul class="riict-mail-attach-list"></ul>';
	echo '<div class="riict-mail-editor">';
	if ( function_exists( 'riict_fpb_editor' ) ) {
		riict_fpb_editor(
			'',
			'riict_mail_body',
			array(
				'height'        => '420px',
				'content_width' => '100%',
				'role'          => 'mail',
			)
		);
	} else {
		echo '<textarea name="riict_mail_body" rows="14" style="width:100%"></textarea>';
	}
	echo '</div>';
	echo '<div class="riict-mail-compose-foot">';
	echo '<button type="button" class="riict-doc-download-btn riict-btn-secondary" data-act="save-draft">' . esc_html__( '💾 Save draft', 'riict-intranet' ) . '</button> ';
	echo '<button type="button" class="riict-new-post-btn" data-act="send">' . esc_html__( '📤 Send', 'riict-intranet' ) . '</button>';
	echo '<span class="riict-mail-status" role="status"></span>';
	echo '</div>';
	echo '</form></div>';

	echo '</div>';
}

/* ==================================================================
 * Script data
 * ================================================================== */

/**
 * Intranet contacts for the recipient autocomplete.
 *
 * Every user of the intranet with an e-mail address is offered
 * as "Name <e-mail>" in the datalist of the compose window.
 *
 * @return string[]
 */
function riict_mail_user_contacts() {
	$out  = array();
	$seen = array();
	foreach ( get_users( array( 'fields' => array( 'display_name', 'user_email' ) ) ) as $u ) {
		$email = sanitize_email( (string) $u->user_email );
		if ( ! $email || isset( $seen[ $email ] ) ) {
			continue;
		}
		$seen[ $email ] = true;
		$name = trim( str_replace( array( '<', '>' ), '', (string) $u->display_name ) );
		$out[] = $name ? $name . ' <' . $email . '>' : $email;
	}
	natcasesort( $out );
	return array_slice( array_values( $out ), 0, 500 );
}

/**
 * Data for assets/js/mail.js (window.RIICT_MAIL_DATA).
 *
 * @return array
 */
function riict_mail_script_data() {
	if ( ! is_user_logged_in() || ! riict_mail_enabled() ) {
		return array();
	}
	if ( ! riict_mail_boxes() ) {
		return array( 'presets' => riict_mail_presets() );
	}
	$acc       = riict_mail_account();
	$vac       = riict_mail_vacation_data( get_current_user_id(), $acc ? (string) $acc['id'] : '' );
	$vac['running'] = riict_mail_vacation_running( $vac ) ? 1 : 0;
	$templates = array();
	$sigs      = array();
	if ( function_exists( 'riict_get_templates' ) ) {
		$arten = riict_get_arten();
		foreach ( riict_mail_signature_templates( $acc ? (int) ( $acc['sig_tpl'] ?? 0 ) : 0 ) as $tpl ) {
			$sigs[] = array( $tpl->ID, $tpl->post_title );
		}
		foreach ( riict_get_templates( true ) as $tpl ) {
			$art         = get_post_meta( $tpl->ID, '_riict_art', true );
			$templates[] = array(
				'id'    => $tpl->ID,
				'title' => $tpl->post_title,
				'group' => isset( $arten[ $art ] ) ? $arten[ $art ] : '',
			);
		}
	}
	$abts = array();
	foreach ( riict_get_abteilungen() as $k => $n ) {
		$abts[] = array( $k, $n );
	}
	$arten = array();
	foreach ( riict_get_arten() as $k => $n ) {
		$arten[] = array( $k, $n );
	}
	$start_folder = (string) riict_query_key( 'riict_mail_folder' );
	$start_folder = wp_check_invalid_utf8( $start_folder );
	$start_folder = preg_replace( '/[\x00-\x1f\x7f]/', '', $start_folder );
	return array(
		'rest'       => esc_url_raw( rest_url( RIICT_MAIL_NS . '/mail/' ) ),
		'nonce'      => wp_create_nonce( 'wp_rest' ),
		'attUrl'     => esc_url_raw( add_query_arg( 'riict_mail_att', 1, home_url( '/' ) ) ),
		'attNonce'   => wp_create_nonce( 'riict_mail_att' ),
		'users'      => riict_mail_user_contacts(),
		'vacation'   => $acc ? $vac : null,
		'box'        => $acc ? $acc['id'] : '',
		'email'      => $acc ? $acc['email'] : '',
		'name'       => $acc ? $acc['name'] : '',
		'signature'  => $acc ? riict_mail_signature_html( $acc ) : '',
		'sigTpl'     => $acc ? (int) ( $acc['sig_tpl'] ?? 0 ) : 0,
		'sigOwn'     => $acc && '' !== trim( (string) ( $acc['signature'] ?? '' ) ),
		'sigs'       => $sigs,
		'presets'    => riict_mail_presets(),
		'templates'  => $templates,
		'arten'      => $arten,
		'abts'       => $abts,
		'userAbt'    => riict_get_user_abteilung(),
		'maxUpload'  => riict_max_upload_size(),
		'startFolder' => $start_folder,
		'startUid'    => absint( riict_query_key( 'riict_mail_uid' ) ),
		'locale'     => str_replace( '_', '-', get_locale() ),
		't'          => riict_mail_texts(),
	);
}

/**
 * Texts of the mail client.
 *
 * @return array
 */
function riict_mail_texts() {
	return array(
		'inbox'        => __( 'Inbox', 'riict-intranet' ),
		'folders'      => __( 'Folders', 'riict-intranet' ),
		'sent'         => __( 'Sent', 'riict-intranet' ),
		'trash'        => __( 'Trash', 'riict-intranet' ),
		'drafts'       => __( 'Drafts', 'riict-intranet' ),
		'junk'         => __( 'Junk', 'riict-intranet' ),
		'archive'      => __( 'Archive', 'riict-intranet' ),
		'loading'      => __( 'Loading …', 'riict-intranet' ),
		'empty'        => __( 'No messages in this folder.', 'riict-intranet' ),
		'noSubject'    => __( '(no subject)', 'riict-intranet' ),
		'from'         => __( 'From', 'riict-intranet' ),
		'to'           => __( 'To', 'riict-intranet' ),
		'cc'           => __( 'Cc', 'riict-intranet' ),
		'date'         => __( 'Date', 'riict-intranet' ),
		'reply'        => __( '↩ Reply', 'riict-intranet' ),
		'replyAll'     => __( '↩↩ Reply all', 'riict-intranet' ),
		'forward'      => __( '↪ Forward', 'riict-intranet' ),
		'delete'       => __( '🗑 Delete', 'riict-intranet' ),
		'moveTo'       => __( 'Move to …', 'riict-intranet' ),
		'read'         => __( 'Mark as read', 'riict-intranet' ),
		'unread'       => __( 'Mark as unread', 'riict-intranet' ),
		'flag'         => __( '⚑ Flag', 'riict-intranet' ),
		'unflag'       => __( '⚑ Remove flag', 'riict-intranet' ),
		'savePost'     => __( '📄 Save as post', 'riict-intranet' ),
		'saveMail'     => __( '💾 Save mail in the file store', 'riict-intranet' ),
		'saveAtt'      => __( '📂 Save in the file store', 'riict-intranet' ),
		'folderNew'    => __( '＋ New folder', 'riict-intranet' ),
		'folderCreate' => __( 'Create folder', 'riict-intranet' ),
		'folderParent' => __( 'Parent folder', 'riict-intranet' ),
		'folderName'   => __( 'Folder name', 'riict-intranet' ),
		'folderRoot'   => __( 'Top level', 'riict-intranet' ),
		'folderExists' => __( 'This folder already exists.', 'riict-intranet' ),
		'folderRootName' => __( 'Please enter a folder name.', 'riict-intranet' ),
		'folderMany'   => __( 'Too many folders.', 'riict-intranet' ),
		'download'     => __( '⬇ Download', 'riict-intranet' ),
		'attachments'  => __( 'Attachments', 'riict-intranet' ),
		'showImages'   => __( 'External images are blocked to protect your privacy.', 'riict-intranet' ),
		'loadImages'   => __( 'Load images', 'riict-intranet' ),
		'prev'         => __( '‹ Newer', 'riict-intranet' ),
		'next'         => __( 'Older ›', 'riict-intranet' ),
		/* translators: 1: first message, 2: last message, 3: number of messages */
		'page'         => __( '%1$d–%2$d of %3$d', 'riict-intranet' ),
		'newMail'      => __( 'New e-mail', 'riict-intranet' ),
		'replyTitle'   => __( 'Reply', 'riict-intranet' ),
		'fwdTitle'     => __( 'Forward', 'riict-intranet' ),
		/* translators: 1: date, 2: sender */
		'wrote'        => __( 'On %1$s, %2$s wrote:', 'riict-intranet' ),
		'fwdHeader'    => __( '-------- Forwarded message --------', 'riict-intranet' ),
		'sending'      => __( 'Sending …', 'riict-intranet' ),
		'sent_ok'      => __( 'The e-mail has been sent.', 'riict-intranet' ),
		'needTo'       => __( 'Please enter at least one recipient.', 'riict-intranet' ),
		'noSubjectAsk' => __( 'Send without a subject?', 'riict-intranet' ),
		'confirmDel'   => __( 'Delete this message permanently?', 'riict-intranet' ),
		'tooBig'       => __( 'The file is too large.', 'riict-intranet' ),
		'storeTitle'   => __( 'Choose files from the file store', 'riict-intranet' ),
		'storeFolder'  => __( 'Choose a folder in the file store', 'riict-intranet' ),
		'storeUp'      => __( '⬆ Up', 'riict-intranet' ),
		'storeRoot'    => __( 'File store', 'riict-intranet' ),
		'storeHere'    => __( '📂 Save here', 'riict-intranet' ),
		'add'          => __( 'Add', 'riict-intranet' ),
		'cancel'       => __( 'Cancel', 'riict-intranet' ),
		'save'         => __( 'Save', 'riict-intranet' ),
		/* translators: %s: path of the saved file */
		'saved'        => __( 'Saved: %s', 'riict-intranet' ),
		'postTitle'    => __( 'Save e-mail as post', 'riict-intranet' ),
		'title'        => __( 'Title', 'riict-intranet' ),
		'type'         => __( 'Type', 'riict-intranet' ),
		'department'   => __( 'Department', 'riict-intranet' ),
		'visibility'   => __( 'Visibility', 'riict-intranet' ),
		'visAll'       => __( '👥 All employees', 'riict-intranet' ),
		'visAbt'       => __( '🏢 Only members of the selected department', 'riict-intranet' ),
		'visPrivate'   => __( '🔒 Private (only visible to me)', 'riict-intranet' ),
		'none'         => __( '-- None --', 'riict-intranet' ),
		'attToStore'   => __( 'Save the attachments in the file store (folder below)', 'riict-intranet' ),
		'postSaved'    => __( 'The post has been created.', 'riict-intranet' ),
		'open'         => __( 'Open', 'riict-intranet' ),
		'error'        => __( 'Error', 'riict-intranet' ),
		'tplReplace'   => __( 'Replace the current text with the template?', 'riict-intranet' ),
		'fromStore'    => __( 'File store', 'riict-intranet' ),
		'remove'       => __( 'Remove', 'riict-intranet' ),
		'select'       => __( 'Select', 'riict-intranet' ),
		'mailTab'      => __( '✉️ E-mail', 'riict-intranet' ),
		'openTab'      => __( 'Open in tab', 'riict-intranet' ),
		'closeTab'     => __( 'Close tab', 'riict-intranet' ),
		/* translators: %d: number of selected messages */
		'selectedCount' => __( '%d selected', 'riict-intranet' ),
		'selectAll'    => __( 'Select all', 'riict-intranet' ),
		'clearSelection' => __( 'Clear selection', 'riict-intranet' ),
		'deleteSelected' => __( 'Delete selected', 'riict-intranet' ),
		'moveSelected' => __( 'Move selected to …', 'riict-intranet' ),
		'confirmDelMulti' => __( 'Delete the selected messages permanently?', 'riict-intranet' ),
		'undo'         => __( 'Undo', 'riict-intranet' ),
		/* translators: 1: number of messages, 2: folder name */
		'movedTo'      => __( '%1$d moved to %2$s.', 'riict-intranet' ),
		'undoDone'     => __( 'The action has been undone.', 'riict-intranet' ),
		'deletedForever' => __( 'Deleted permanently.', 'riict-intranet' ),
		'noArchive'    => __( 'No archive folder found.', 'riict-intranet' ),
		'sigNone'      => __( '✍ No signature', 'riict-intranet' ),
		'sigOwn'       => __( '✍ My signature', 'riict-intranet' ),
		/* translators: %s: template name */
		'sigTpl'       => __( '✍ Template: %s', 'riict-intranet' ),
		'unreadOnly'   => __( 'Unread only', 'riict-intranet' ),
		'emptyTrash'   => __( '🗑 Empty trash', 'riict-intranet' ),
		'emptyJunk'    => __( '🗑 Empty junk', 'riict-intranet' ),
		'confirmEmpty' => __( 'Delete all messages in this folder permanently?', 'riict-intranet' ),
		'emptied1'     => __( 'The message was deleted permanently.', 'riict-intranet' ),
		/* translators: %d: number of messages */
		'emptied'      => __( '%d messages deleted permanently.', 'riict-intranet' ),
		'searchAll'    => __( 'Searching all folders', 'riict-intranet' ),
		'print'        => __( '🖨 Print', 'riict-intranet' ),
		'saveDraft'    => __( '💾 Save draft', 'riict-intranet' ),
		'draftEdit'    => __( 'Edit draft', 'riict-intranet' ),
		/* translators: %s: time of day */
		'draftAt'      => __( 'Draft saved: %s', 'riict-intranet' ),
		'draftNoAtt'   => __( 'Attachments are not saved in drafts.', 'riict-intranet' ),
		'vacationBtn'  => __( '🏖 Absence', 'riict-intranet' ),
		'vacTitle'     => __( 'Absence note', 'riict-intranet' ),
		'vacActive'    => __( 'Absence note active', 'riict-intranet' ),
		'vacFrom'      => __( 'From (date)', 'riict-intranet' ),
		'vacUntil'     => __( 'Until (date)', 'riict-intranet' ),
		'vacSubject'   => __( 'Subject of the absence note', 'riict-intranet' ),
		'vacText'      => __( 'Text of the absence note', 'riict-intranet' ),
		'vacHint'      => __( 'While the note is active, everyone who writes to this mailbox automatically gets this reply (at most once per sender and 4 days).', 'riict-intranet' ),
		'vacSaved'     => __( 'The absence note has been saved.', 'riict-intranet' ),
	);
}

/* ==================================================================
 * REST API
 * ================================================================== */

/**
 * Registers the routes.
 */
function riict_mail_rest_routes() {
	$p = 'riict_mail_rest_permission';
	$r = function ( $path, $method, $cb ) use ( $p ) {
		register_rest_route(
			RIICT_MAIL_NS,
			'/mail/' . $path,
			array(
				'methods'             => $method,
				'callback'            => $cb,
				'permission_callback' => $p,
			)
		);
	};
	$r( 'folders', 'GET', 'riict_mail_ep_folders' );
	$r( 'folder-create', 'POST', 'riict_mail_ep_virtual_create' );
	$r( 'list', 'GET', 'riict_mail_ep_list' );
	$r( 'message', 'GET', 'riict_mail_ep_message' );
	$r( 'flag', 'POST', 'riict_mail_ep_flag' );
	$r( 'move', 'POST', 'riict_mail_ep_move' );
	$r( 'unassign', 'POST', 'riict_mail_ep_unassign' );
	$r( 'delete', 'POST', 'riict_mail_ep_delete' );
	$r( 'send', 'POST', 'riict_mail_ep_send' );
	$r( 'save-attachment', 'POST', 'riict_mail_ep_save_attachment' );
	$r( 'save-message', 'POST', 'riict_mail_ep_save_message' );
	$r( 'save-post', 'POST', 'riict_mail_ep_save_post' );
	$r( 'store', 'GET', 'riict_mail_ep_store' );
	$r( 'template', 'GET', 'riict_mail_ep_template' );
	$r( 'signature', 'GET', 'riict_mail_ep_signature' );
	$r( 'draft', 'GET', 'riict_mail_ep_draft' );
	$r( 'draft-save', 'POST', 'riict_mail_ep_draft_save' );
	$r( 'folder-empty', 'POST', 'riict_mail_ep_folder_empty' );
	$r( 'vacation', 'GET', 'riict_mail_ep_vacation_get' );
	$r( 'vacation', 'POST', 'riict_mail_ep_vacation_save' );
}
add_action( 'rest_api_init', 'riict_mail_rest_routes' );

/**
 * Logged in, mail client switched on and a mailbox set up.
 *
 * @return bool|WP_Error
 */
function riict_mail_rest_permission( $req = null ) {
	if ( ! riict_is_pro() ) {
		return new WP_Error( 'riict_pro_required', __( 'The e-mail client is part of the Pro license.', 'riict-intranet' ), array( 'status' => 403 ) );
	}
	if ( ! is_user_logged_in() ) {
		return new WP_Error( 'rest_forbidden', __( 'Please log in.', 'riict-intranet' ), array( 'status' => 401 ) );
	}
	if ( ! riict_mail_enabled() ) {
		return new WP_Error( 'rest_forbidden', __( 'The e-mail client is switched off.', 'riict-intranet' ), array( 'status' => 403 ) );
	}
	if ( $req instanceof WP_REST_Request && null !== $req->get_param( 'box' ) ) {
		riict_mail_current_box( (string) $req->get_param( 'box' ) );
	}
	return true;
}

/**
 * Runs a function with an open IMAP connection.
 *
 * @param callable     $fn  Receives the connection.
 * @param array|null   $acc Mailbox (null = current mailbox of the user).
 * @return mixed|WP_Error
 */
function riict_mail_with( $fn, $acc = null ) {
	$imap = riict_mail_connect( $acc );
	if ( is_wp_error( $imap ) ) {
		return $imap;
	}
	try {
		$out = $fn( $imap );
	} catch ( Riict_Imap_Exception $e ) {
		$out = new WP_Error( 'riict_mail', $e->getMessage(), array( 'status' => 502 ) );
	}
	$imap->logout();
	return $out;
}

/**
 * Folder name from a request (UTF-8, as listed).
 *
 * @param WP_REST_Request $req Request.
 * @param string          $key Parameter.
 * @return string
 */
function riict_mail_req_folder( $req, $key = 'folder' ) {
	$f = (string) $req->get_param( $key );
	$f = wp_check_invalid_utf8( $f );
	$f = preg_replace( '/[\x00-\x1f\x7f]/', '', $f );
	return '' === $f ? 'INBOX' : $f;
}

/**
 * Real IMAP folder for a request: for virtual folders the source is sent separately.
 *
 * @param WP_REST_Request $req Request.
 * @return string
 */
function riict_mail_source_folder( $req ) {
	$folder = riict_mail_req_folder( $req );
	if ( false === riict_mail_virtual_from_name( $folder ) ) {
		return $folder;
	}
	$source = wp_check_invalid_utf8( (string) $req->get_param( 'source' ) );
	$source = preg_replace( '/[\x00-\x1f\x7f]/', '', $source );
	return '' === $source ? 'INBOX' : $source;
}

/**
 * UIDs from a request.
 *
 * @param WP_REST_Request $req Request.
 * @return int[]
 */
function riict_mail_req_uids( $req ) {
	$u = $req->get_param( 'uids' );
	if ( ! is_array( $u ) ) {
		$u = array( $req->get_param( 'uid' ) );
	}
	return array_values( array_filter( array_map( 'absint', $u ) ) );
}

/* ==================================================================
 * Virtual folders (local only – the IMAP mailbox is not changed)
 * ================================================================== */

/**
 * All virtual folder data of the current user.
 *
 * @return array
 */
function riict_mail_virtual_all() {
	$uid = get_current_user_id();
	$all = $uid ? get_user_meta( $uid, RIICT_MAIL_VIRTUAL_META, true ) : array();
	return is_array( $all ) ? $all : array();
}

/**
 * Persists all virtual folder data of the current user.
 *
 * @param array $all Data.
 * @return void
 */
function riict_mail_virtual_save_all( $all ) {
	$uid = get_current_user_id();
	if ( $uid ) {
		update_user_meta( $uid, RIICT_MAIL_VIRTUAL_META, $all );
	}
}

/**
 * Virtual folders and assignments of one mailbox.
 *
 * @param string $box Mailbox id.
 * @return array folders (list), items (key => item)
 */
function riict_mail_virtual_box( $box ) {
	$all = riict_mail_virtual_all();
	$key = (string) $box;
	$data = isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? $all[ $key ] : array();
	$data['folders'] = isset( $data['folders'] ) && is_array( $data['folders'] ) ? $data['folders'] : array();
	$data['items']   = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array();
	return $data;
}

/**
 * Stores the virtual folder data of one mailbox.
 *
 * @param string $box  Mailbox id.
 * @param array  $data Data.
 * @return void
 */
function riict_mail_virtual_save_box( $box, $data ) {
	$all = riict_mail_virtual_all();
	$all[ (string) $box ] = $data;
	riict_mail_virtual_save_all( $all );
}

/**
 * Mailbox id of the current request (the permission callback sets it).
 *
 * @return string
 */
function riict_mail_virtual_box_id() {
	$acc = riict_mail_account();
	return $acc ? (string) $acc['id'] : '';
}

/**
 * Cleans a virtual folder name; "/" separates levels.
 *
 * @param string $name Name.
 * @return string Empty when invalid.
 */
function riict_mail_virtual_clean_name( $name ) {
	$parts = explode( '/', str_replace( '\\', '/', wp_check_invalid_utf8( (string) $name ) ) );
	$clean = array();
	foreach ( $parts as $part ) {
		$part = trim( $part );
		if ( '' === $part || strlen( $part ) > 60 || false !== strpos( $part, RIICT_MAIL_VIRTUAL_PREFIX ) ) {
			return '';
		}
		$part = riict_sanitize_folder_name( $part );
		if ( '' === $part ) {
			return '';
		}
		$clean[] = $part;
	}
	if ( ! $clean || count( $clean ) > 5 ) {
		return '';
	}
	return implode( '/', $clean );
}

/**
 * Is this folder a locally created virtual folder?
 *
 * @param string $folder Folder name from the request.
 * @return string|false Virtual folder name or false.
 */
function riict_mail_virtual_from_name( $folder ) {
	$folder = (string) $folder;
	if ( 0 !== strpos( $folder, RIICT_MAIL_VIRTUAL_PREFIX ) ) {
		return false;
	}
	$name = riict_mail_virtual_clean_name( substr( $folder, strlen( RIICT_MAIL_VIRTUAL_PREFIX ) ) );
	return '' === $name ? false : $name;
}

/**
 * Stable key for a message assignment (Message-ID preferred, UID fallback).
 *
 * @param string $source IMAP folder.
 * @param int    $uid    UID.
 * @param string $msgid  Message-ID header.
 * @return string
 */
function riict_mail_virtual_key( $source, $uid, $msgid = '' ) {
	$msgid = trim( (string) $msgid );
	if ( '' !== $msgid ) {
		return 'm:' . sha1( $msgid );
	}
	return 'u:' . sha1( (string) $source . '|' . (int) $uid );
}

/**
 * Finds an assignment by key or by source and UID.
 *
 * @param array  $data  Virtual folder data of the mailbox.
 * @param string $key   Assignment key.
 * @param string $source IMAP folder.
 * @param int    $uid   UID.
 * @return array|null item with its key in "key".
 */
function riict_mail_virtual_find( $data, $key, $source, $uid ) {
	if ( '' !== (string) $key && isset( $data['items'][ $key ] ) ) {
		$found = $data['items'][ $key ];
		$found['key'] = $key;
		return $found;
	}
	foreach ( (array) $data['items'] as $item_key => $item ) {
		if ( (string) ( $item['source'] ?? '' ) === (string) $source && (int) ( $item['uid'] ?? 0 ) === (int) $uid ) {
			$found = $item;
			$found['key'] = $item_key;
			return $found;
		}
	}
	return null;
}

/**
 * Assigns (or removes) messages of a virtual folder.
 *
 * @param string $box    Mailbox id.
 * @param string $source IMAP folder of the messages.
 * @param int[]  $uids   UIDs.
 * @param string $target Virtual folder name, '' removes the assignment.
 * @return true|WP_Error
 */
function riict_mail_virtual_assign( $box, $source, $uids, $target ) {
	$data = riict_mail_virtual_box( $box );
	if ( '' !== $target && ! in_array( $target, (array) $data['folders'], true ) ) {
		return new WP_Error( 'riict_mail_vfolder', __( 'Folder not found.', 'riict-intranet' ), array( 'status' => 404 ) );
	}
	$uids = array_unique( array_map( 'absint', $uids ) );
	$parsed_all = array();
	if ( '' !== $target && $uids ) {
		$parsed_all = riict_mail_with(
			function ( $imap ) use ( $source, $uids ) {
				$imap->select( $source, true );
				return $imap->overview( $uids );
			}
		);
		if ( is_wp_error( $parsed_all ) ) {
			return $parsed_all;
		}
	}
	foreach ( $uids as $uid ) {
		$found = riict_mail_virtual_find( $data, '', $source, $uid );
		if ( $found ) {
			unset( $data['items'][ $found['key'] ] );
		}
		if ( '' === $target ) {
			continue;
		}
		$parsed = isset( $parsed_all[ $uid ] ) ? $parsed_all[ $uid ] : array();
		$key = riict_mail_virtual_key( $source, $uid, $parsed['message_id'] ?? '' );
		$data['items'][ $key ] = array(
			'folder'  => $target,
			'source'  => $source,
			'uid'     => $uid,
			'msgid'   => (string) ( $parsed['message_id'] ?? '' ),
			'subject' => (string) ( $parsed['subject'] ?? '' ),
			'from'    => isset( $parsed['from'] ) && is_array( $parsed['from'] ) ? $parsed['from'] : array(),
			'date'    => (int) ( $parsed['date'] ?? 0 ),
			'seen'    => ! empty( $parsed['seen'] ),
		);
	}
	riict_mail_virtual_save_box( $box, $data );
	return true;
}

/**
 * Removes assignments of the given messages (after IMAP move/delete).
 *
 * @param string $box    Mailbox id.
 * @param string $source IMAP folder.
 * @param int[]  $uids   UIDs.
 * @return void
 */
function riict_mail_virtual_remove( $box, $source, $uids ) {
	$data = riict_mail_virtual_box( $box );
	foreach ( array_unique( array_map( 'absint', $uids ) ) as $uid ) {
		$found = riict_mail_virtual_find( $data, '', $source, $uid );
		if ( $found ) {
			unset( $data['items'][ $found['key'] ] );
		}
	}
	riict_mail_virtual_save_box( $box, $data );
}

/**
 * Updates stored metadata and re-keys assignments when a list was loaded.
 *
 * @param string $box    Mailbox id.
 * @param string $source IMAP folder.
 * @param array  $items  Overview rows, keyed by UID.
 * @return void
 */
function riict_mail_virtual_sync( $box, $source, $items ) {
	$data = riict_mail_virtual_box( $box );
	$changed = false;
	foreach ( (array) $items as $uid => $row ) {
		$found = riict_mail_virtual_find( $data, '', $source, (int) $uid );
		if ( ! $found ) {
			continue;
		}
		$old_key = $found['key'];
		$new_key = riict_mail_virtual_key( $source, (int) $uid, (string) ( $row['message_id'] ?? '' ) );
		unset( $found['key'] );
		$found['msgid']   = (string) ( $row['message_id'] ?? '' );
		$found['subject'] = (string) ( $row['subject'] ?? '' );
		$found['from']    = isset( $row['from'] ) && is_array( $row['from'] ) ? $row['from'] : $found['from'];
		$found['date']    = (int) ( $row['date'] ?? $found['date'] );
		$found['seen']    = ! empty( $row['seen'] );
		unset( $data['items'][ $old_key ] );
		$data['items'][ $new_key ] = $found;
		$changed = true;
	}
	if ( $changed ) {
		riict_mail_virtual_save_box( $box, $data );
	}
}

/**
 * Updates the stored seen state of assigned messages.
 *
 * @param string $box    Mailbox id.
 * @param string $source IMAP folder.
 * @param int[]  $uids   UIDs.
 * @param bool   $seen   New state.
 * @return void
 */
function riict_mail_virtual_mark_seen( $box, $source, $uids, $seen ) {
	$data = riict_mail_virtual_box( $box );
	foreach ( array_unique( array_map( 'absint', $uids ) ) as $uid ) {
		$found = riict_mail_virtual_find( $data, '', $source, $uid );
		if ( $found ) {
			$data['items'][ $found['key'] ]['seen'] = (bool) $seen;
		}
	}
	riict_mail_virtual_save_box( $box, $data );
}

/**
 * Creates a virtual folder (optionally below an existing one).
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_virtual_create( $req ) {
	$box   = riict_mail_virtual_box_id();
	$name  = riict_mail_virtual_clean_name( $req->get_param( 'name' ) );
	$parent = riict_mail_virtual_clean_name( $req->get_param( 'parent' ) );
	if ( '' === $name ) {
		return new WP_Error( 'riict_mail_vfolder', __( 'Please enter a folder name.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$folder = '' === $parent ? $name : $parent . '/' . $name;
	$data   = riict_mail_virtual_box( $box );
	if ( '' !== $parent && ! in_array( $parent, $data['folders'], true ) ) {
		return new WP_Error( 'riict_mail_vfolder', __( 'Folder not found.', 'riict-intranet' ), array( 'status' => 404 ) );
	}
	if ( count( $data['folders'] ) >= 100 ) {
		return new WP_Error( 'riict_mail_vfolder', __( 'Too many folders.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	foreach ( $data['folders'] as $existing ) {
		if ( 0 === strcasecmp( $existing, $folder ) ) {
			return new WP_Error( 'riict_mail_vfolder', __( 'This folder already exists.', 'riict-intranet' ), array( 'status' => 400 ) );
		}
	}
	$data['folders'][] = $folder;
	sort( $data['folders'], SORT_NATURAL | SORT_FLAG_CASE );
	riict_mail_virtual_save_box( $box, $data );
	return array(
		'ok'     => true,
		'name'   => RIICT_MAIL_VIRTUAL_PREFIX . $folder,
		'label'  => $name,
		'depth'  => substr_count( $folder, '/' ) + 1,
		'special' => 'virtual',
		'unseen' => 0,
		'total'  => 0,
	);
}

/**
 * Folders with unread counts.
 *
 * @return array|WP_Error
 */
function riict_mail_ep_folders() {
	// An open mail page also triggers the absence check (throttled inside).
	riict_mail_vacation_maybe_run();
	$result = riict_mail_with(
		function ( $imap ) {
			$folders = $imap->folders();
			$order   = array( 'inbox' => 0, 'drafts' => 1, 'sent' => 2, 'archive' => 3, 'junk' => 4, 'trash' => 5, '' => 6 );
			usort(
				$folders,
				function ( $a, $b ) use ( $order ) {
					$x = $order[ $a['special'] ] ?? 6;
					$y = $order[ $b['special'] ] ?? 6;
					return $x === $y ? strnatcasecmp( $a['name'], $b['name'] ) : $x - $y;
				}
			);
			$out = array();
			foreach ( array_slice( $folders, 0, 60 ) as $f ) {
				$st    = array( 'messages' => 0, 'unseen' => 0 );
				try {
					$st = $imap->status( $f['name'] );
				} catch ( Riict_Imap_Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- folder shown without counts.
				}
				$depth = $f['delim'] ? substr_count( $f['name'], $f['delim'] ) : 0;
				$label = $f['delim'] && $depth ? substr( $f['name'], strrpos( $f['name'], $f['delim'] ) + 1 ) : $f['name'];
				$out[] = array(
					'name'    => $f['name'],
					'label'   => $label,
					'depth'   => $depth,
					'special' => $f['special'],
					'unseen'  => (int) $st['unseen'],
					'total'   => (int) $st['messages'],
				);
			}
			return $out;
		}
	);
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$data = riict_mail_virtual_box( riict_mail_virtual_box_id() );
	foreach ( (array) $data['folders'] as $folder ) {
		$total  = 0;
		$unseen = 0;
		foreach ( (array) $data['items'] as $item ) {
			if ( ( $item['folder'] ?? '' ) === $folder ) {
				++$total;
				if ( empty( $item['seen'] ) ) {
					++$unseen;
				}
			}
		}
		$result[] = array(
			'name'    => RIICT_MAIL_VIRTUAL_PREFIX . $folder,
			'label'   => $folder,
			'depth'   => substr_count( $folder, '/' ) + 1,
			'special' => 'virtual',
			'unseen'  => $unseen,
			'total'   => $total,
		);
	}
	return $result;
}

/**
 * Messages of a folder (one page).
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_list( $req ) {
	$folder   = riict_mail_req_folder( $req );
	$virtual  = riict_mail_virtual_from_name( $folder );
	$box      = riict_mail_virtual_box_id();
	$page     = max( 1, absint( $req->get_param( 'page' ) ) );
	$q        = sanitize_text_field( (string) $req->get_param( 'q' ) );
	$unread   = (bool) $req->get_param( 'unread' );
	$scope    = sanitize_key( (string) $req->get_param( 'scope' ) );
	$vdata    = riict_mail_virtual_box( $box );
	$assigned = array();
	foreach ( (array) $vdata['items'] as $item ) {
		$assigned[ (string) ( $item['source'] ?? '' ) ][] = (int) ( $item['uid'] ?? 0 );
	}

	// A virtual folder is assembled from the messages of their real IMAP folders.
	if ( false !== $virtual ) {
		$groups = array();
		foreach ( (array) $vdata['items'] as $key => $item ) {
			if ( ( $item['folder'] ?? '' ) !== $virtual ) {
				continue;
			}
			$groups[ (string) ( $item['source'] ?? '' ) ][ $key ] = (int) ( $item['uid'] ?? 0 );
		}
		return riict_mail_with(
			function ( $imap ) use ( $groups, $folder, $virtual, $page, $q, $unread, $box ) {
				$all = array();
				foreach ( $groups as $source => $entries ) {
					$uids = array_values( array_unique( array_filter( $entries ) ) );
					if ( ! $uids ) {
						continue;
					}
					$imap->select( (string) $source, true );
					$rows = $imap->overview( $uids );
					foreach ( $entries as $key => $uid ) {
						if ( ! isset( $rows[ $uid ] ) ) {
							continue;
						}
						$row = $rows[ $uid ];
						if ( riict_mail_virtual_key( (string) $source, (int) $uid, (string) ( $row['message_id'] ?? '' ) ) !== $key ) {
							continue;
						}
						$row['source'] = (string) $source;
						$row['virtual'] = $virtual;
						$all[] = $row;
					}
					riict_mail_virtual_sync( $box, (string) $source, $rows );
				}
				usort(
					$all,
					function ( $a, $b ) {
						return (int) ( $b['date'] ?? 0 ) - (int) ( $a['date'] ?? 0 );
					}
				);
				if ( '' !== $q ) {
					$all = array_values(
						array_filter(
							$all,
							function ( $row ) use ( $q ) {
								$text = (string) ( $row['subject'] ?? '' ) . ' ' . (string) ( $row['from'][0]['name'] ?? '' ) . ' ' . (string) ( $row['from'][0]['email'] ?? '' );
								return false !== stripos( $text, $q );
							}
						)
					);
				}
				if ( $unread ) {
					$all = array_values(
						array_filter(
							$all,
							function ( $row ) {
								return empty( $row['seen'] );
							}
						)
					);
				}
				$total = count( $all );
				$slice = array_slice( $all, ( $page - 1 ) * RIICT_MAIL_PER_PAGE, RIICT_MAIL_PER_PAGE );
				return array(
					'folder'   => $folder,
					'total'    => $total,
					'page'     => $page,
					'per_page' => RIICT_MAIL_PER_PAGE,
					'items'    => array_values( $slice ),
				);
			}
		);
	}

	// "All folders": search the real IMAP folders and merge the results.
	if ( 'all' === $scope ) {
		return riict_mail_with(
			function ( $imap ) use ( $page, $q, $unread ) {
				$all = array();
				foreach ( $imap->folders() as $f ) {
					$imap->select( $f['name'], true );
					$uids = $imap->search( $q, $unread );
					if ( ! $uids ) {
						continue;
					}
					// Cap per folder: the search stays fast, the newest matches win.
					$rows = $imap->overview( array_slice( $uids, 0, 100 ) );
					foreach ( $rows as $row ) {
						$row['source'] = $f['name'];
						$all[]         = $row;
					}
				}
				usort(
					$all,
					function ( $a, $b ) {
						return (int) ( $b['date'] ?? 0 ) - (int) ( $a['date'] ?? 0 );
					}
				);
				$total = count( $all );
				$slice = array_slice( $all, ( $page - 1 ) * RIICT_MAIL_PER_PAGE, RIICT_MAIL_PER_PAGE );
				return array(
					'folder'   => '',
					'total'    => $total,
					'page'     => $page,
					'per_page' => RIICT_MAIL_PER_PAGE,
					'items'    => array_values( $slice ),
				);
			}
		);
	}

	return riict_mail_with(
		function ( $imap ) use ( $folder, $page, $q, $unread, $assigned, $box ) {
			$imap->select( $folder, true );
			$uids = $imap->search( $q, $unread );
			// Messages sorted into a virtual folder are hidden in the real folder.
			$hidden = isset( $assigned[ $folder ] ) ? array_map( 'intval', $assigned[ $folder ] ) : array();
			if ( $hidden ) {
				$uids = array_values( array_filter( $uids, function ( $uid ) use ( $hidden ) { return ! in_array( (int) $uid, $hidden, true ); } ) );
			}
			$total = count( $uids );
			$slice = array_slice( $uids, ( $page - 1 ) * RIICT_MAIL_PER_PAGE, RIICT_MAIL_PER_PAGE );
			$data  = $imap->overview( $slice );
			$items = array();
			foreach ( $slice as $uid ) {
				if ( isset( $data[ $uid ] ) ) {
					$row = $data[ $uid ];
					$row['source'] = $folder;
					$items[] = $row;
				}
			}
			riict_mail_virtual_sync( $box, $folder, $data );
			return array(
				'folder'   => $folder,
				'total'    => $total,
				'page'     => $page,
				'per_page' => RIICT_MAIL_PER_PAGE,
				'items'    => $items,
			);
		}
	);
}

/**
 * One message for reading (marked as read).
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_message( $req ) {
	$folder = riict_mail_source_folder( $req );
	$uid    = absint( $req->get_param( 'uid' ) );
	$remote = (bool) $req->get_param( 'remote' );
	$result = riict_mail_with(
		function ( $imap ) use ( $folder, $uid, $remote ) {
			$imap->select( $folder );
			$raw = $imap->source( $uid );
			if ( '' === $raw ) {
				return new WP_Error( 'riict_mail_notfound', __( 'The message no longer exists.', 'riict-intranet' ), array( 'status' => 404 ) );
			}
			$imap->flag( array( $uid ), '\\Seen', true );
			$p  = Riict_Mime::parse( $raw, '*' );
			$h  = $p['headers'];
			$html     = '' !== trim( $p['html'] ) ? $p['html'] : '';
			$has_html = '' !== $html;
			if ( ! $has_html ) {
				$html = '<div style="white-space:pre-wrap;font-family:inherit">' . make_clickable( esc_html( $p['text'] ) ) . '</div>';
			}
			// inline images (cid:) as data URLs
			foreach ( $p['inline'] as $img ) {
				if ( isset( $img['content'] ) && strlen( $img['content'] ) < 3 * 1024 * 1024 && preg_match( '#^image/(png|jpe?g|gif|webp)$#', $img['type'] ) ) {
					$html = str_ireplace( 'cid:' . $img['cid'], 'data:' . $img['type'] . ';base64,' . base64_encode( $img['content'] ), $html );
				}
			}
			$clean = riict_mail_clean_html( $html, $remote );
			$atts  = array();
			foreach ( $p['attachments'] as $a ) {
				$atts[] = array(
					'part' => $a['part'],
					'name' => $a['name'],
					'type' => $a['type'],
					'size' => $a['size'],
				);
			}
			return array(
				'folder'      => $folder,
				'source'      => $folder,
				'uid'         => $uid,
				'subject'     => $h['subject'] ?? '',
				'from'        => Riict_Mime::parse_addresses( $h['from'] ?? '' ),
				'to'          => Riict_Mime::parse_addresses( $h['to'] ?? '' ),
				'cc'          => Riict_Mime::parse_addresses( $h['cc'] ?? '' ),
				'reply_to'    => Riict_Mime::parse_addresses( $h['reply-to'] ?? '' ),
				'date'        => isset( $h['date'] ) ? (int) strtotime( $h['date'] ) : 0,
				'message_id'  => trim( $h['message-id'] ?? '' ),
				'references'  => trim( $h['references'] ?? '' ),
				'html'        => $clean['html'],
				'has_remote'  => $clean['remote'],
				'text'        => $p['text'],
				'attachments' => $atts,
			);
		}
	);
	riict_mail_card_cache_clear();
	return $result;
}

/* ==================================================================
 * Empty trash/junk, drafts, absence note
 * ================================================================== */

/**
 * Empties the trash or the junk folder permanently.
 *
 * @param WP_REST_Request $req Request (folder).
 * @return array|WP_Error
 */
function riict_mail_ep_folder_empty( $req ) {
	$folder  = riict_mail_req_folder( $req );
	$virtual = riict_mail_virtual_from_name( $folder );
	if ( false !== $virtual ) {
		return new WP_Error( 'riict_mail_empty', __( 'Virtual folders cannot be emptied.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	return riict_mail_with(
		function ( $imap ) use ( $folder ) {
			$special = '';
			foreach ( $imap->folders() as $f ) {
				if ( $f['name'] === $folder ) {
					$special = (string) $f['special'];
				}
			}
			if ( ! in_array( $special, array( 'trash', 'junk' ), true ) ) {
				return new WP_Error( 'riict_mail_empty', __( 'Only the trash and the junk folder can be emptied.', 'riict-intranet' ), array( 'status' => 403 ) );
			}
			$imap->select( $folder, true );
			$uids = $imap->search( '' );
			if ( ! $uids ) {
				return array( 'ok' => true, 'count' => 0 );
			}
			foreach ( array_chunk( $uids, 500 ) as $chunk ) {
				$imap->delete( $chunk );
			}
			return array(
				'ok'    => true,
				'count' => count( $uids ),
			);
		}
	);
}

/**
 * One draft for editing: fields and HTML as saved.
 *
 * @param WP_REST_Request $req Request (folder, source, uid).
 * @return array|WP_Error
 */
function riict_mail_ep_draft( $req ) {
	$folder = riict_mail_source_folder( $req );
	$uid    = absint( $req->get_param( 'uid' ) );
	return riict_mail_with(
		function ( $imap ) use ( $folder, $uid ) {
			$imap->select( $folder, true );
			$raw = $imap->source( $uid );
			if ( '' === $raw ) {
				return new WP_Error( 'riict_mail_notfound', __( 'The message no longer exists.', 'riict-intranet' ), array( 'status' => 404 ) );
			}
			$p = Riict_Mime::parse( $raw, '*' );
			$h = $p['headers'];
			$html = '' !== trim( (string) $p['html'] ) ? (string) $p['html'] : ( '' !== trim( (string) $p['text'] ) ? '<p>' . esc_html( $p['text'] ) . '</p>' : '' );
			return array(
				'ok'        => true,
				'subject'   => (string) ( $h['subject'] ?? '' ),
				'to'        => Riict_Mime::parse_addresses( (string) ( $h['to'] ?? '' ) ),
				'cc'        => Riict_Mime::parse_addresses( (string) ( $h['cc'] ?? '' ) ),
				'bcc'       => Riict_Mime::parse_addresses( (string) ( $h['x-riict-bcc'] ?? '' ) ),
				'html'      => riict_mail_body_html( $html ),
				'draft_id'  => trim( (string) ( $h['message-id'] ?? '' ) ),
			);
		}
	);
}

/**
 * Saves a draft in the drafts folder of the mailbox.
 *
 * A previously saved version with the same Message-ID is removed first,
 * so saving again replaces the draft.
 *
 * @param WP_REST_Request $req Request (draft_id, to, cc, bcc, subject, html).
 * @return array|WP_Error
 */
function riict_mail_ep_draft_save( $req ) {
	$acc = riict_mail_account();
	if ( ! $acc ) {
		return new WP_Error( 'riict_mail_no_account', __( 'No mailbox is set up yet.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$to      = riict_mail_addresses( $req->get_param( 'to' ) );
	$cc      = riict_mail_addresses( $req->get_param( 'cc' ) );
	$bcc     = riict_mail_addresses( $req->get_param( 'bcc' ) );
	$subject = sanitize_text_field( (string) $req->get_param( 'subject' ) );
	$html    = riict_mail_body_html( (string) $req->get_param( 'html' ) );
	$id      = trim( preg_replace( '/[^\x21-\x7e]/', '', (string) $req->get_param( 'draft_id' ) ) );
	if ( '' === $id ) {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$id   = '<riict-' . wp_generate_password( 20, false ) . '@' . ( $host ? $host : 'riict.local' ) . '>';
	}
	$from = $acc['email'];
	if ( ! empty( $acc['name'] ) ) {
		$from = $acc['name'] . ' <' . $acc['email'] . '>';
	}
	$text  = html_entity_decode( wp_strip_all_tags( preg_replace( '#<(br|/p|/div|/li|/tr|/h\d)[^>]*>#i', "\n", $html ) ), ENT_QUOTES, 'UTF-8' );
	$bound = '=_riict' . wp_generate_password( 12, false );
	$mime  = 'Date: ' . gmdate( 'r' ) . "\r\n";
	$mime .= 'From: ' . $from . "\r\n";
	if ( $to ) {
		$mime .= 'To: ' . implode( ', ', $to ) . "\r\n";
	}
	if ( $cc ) {
		$mime .= 'Cc: ' . implode( ', ', $cc ) . "\r\n";
	}
	if ( $bcc ) {
		$mime .= 'X-Riict-Bcc: ' . implode( ', ', $bcc ) . "\r\n";
	}
	$mime .= 'Subject: ' . $subject . "\r\n";
	$mime .= 'Message-ID: ' . $id . "\r\n";
	$mime .= "MIME-Version: 1.0\r\n";
	$mime .= 'Content-Type: multipart/alternative; boundary="' . $bound . "\"\r\n\r\n";
	$mime .= '--' . $bound . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text . "\r\n";
	$mime .= '--' . $bound . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $html . "\r\n";
	$mime .= '--' . $bound . "--\r\n";

	return riict_mail_with(
		function ( $imap ) use ( $mime, $id ) {
			$drafts = '';
			foreach ( $imap->folders() as $f ) {
				if ( 'drafts' === $f['special'] ) {
					$drafts = $f['name'];
				}
			}
			if ( ! $drafts ) {
				$drafts = 'Drafts';
				$imap->create( $drafts );
			}
			$imap->select( $drafts );
			$old = $imap->search_message_id( $id );
			if ( $old ) {
				$imap->delete( $old );
			}
			$imap->append( $drafts, $mime, '\Draft \Seen' );
			return array(
				'ok' => true,
				'id' => $id,
			);
		}
	);
}

/* ==================================================================
 * Absence note (automatic reply)
 * ================================================================== */

/**
 * Vacation settings of a mailbox.
 *
 * @param int    $user_id User.
 * @param string $box_id  Mailbox id ('' = current).
 * @return array
 */
function riict_mail_vacation_data( $user_id, $box_id = '' ) {
	$user_id = (int) $user_id;
	$all     = get_user_meta( $user_id, '_riict_mail_vacation', true );
	if ( ! is_array( $all ) ) {
		$all = array();
	}
	$box_id = '' !== $box_id ? $box_id : riict_mail_current_box();
	$d      = isset( $all[ $box_id ] ) && is_array( $all[ $box_id ] ) ? $all[ $box_id ] : array();
	return wp_parse_args(
		$d,
		array(
			'active'  => 0,
			'from'    => '',
			'until'   => '',
			'subject' => '',
			'text'    => '',
		)
	);
}

/**
 * Saves the vacation settings of a mailbox.
 *
 * @param int    $user_id User.
 * @param string $box_id  Mailbox id.
 * @param array  $data    Settings.
 */
function riict_mail_vacation_save_data( $user_id, $box_id, $data ) {
	$user_id = (int) $user_id;
	$all     = get_user_meta( $user_id, '_riict_mail_vacation', true );
	if ( ! is_array( $all ) ) {
		$all = array();
	}
	$all[ $box_id ] = $data;
	update_user_meta( $user_id, '_riict_mail_vacation', $all );
}

/**
 * Whether the absence note is currently running (active and in the time window).
 *
 * @param array $d Settings.
 * @return bool
 */
function riict_mail_vacation_running( $d ) {
	if ( empty( $d['active'] ) ) {
		return false;
	}
	$now   = current_time( 'timestamp' );
	$from  = ! empty( $d['from'] ) ? strtotime( $d['from'] . ' 00:00' ) : 0;
	$until = ! empty( $d['until'] ) ? strtotime( $d['until'] . ' 23:59' ) : 0;
	if ( $from && $now < $from ) {
		return false;
	}
	if ( $until && $now > $until ) {
		return false;
	}
	return true;
}

/**
 * Reads the vacation settings of the current mailbox.
 *
 * @return array|WP_Error
 */
function riict_mail_ep_vacation_get() {
	$acc = riict_mail_account();
	if ( ! $acc ) {
		return new WP_Error( 'riict_mail_no_account', __( 'No mailbox is set up yet.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$d           = riict_mail_vacation_data( get_current_user_id(), $acc['id'] );
	$d['running'] = riict_mail_vacation_running( $d ) ? 1 : 0;
	return $d;
}

/**
 * Saves the vacation settings of the current mailbox.
 *
 * @param WP_REST_Request $req Request (active, from, until, subject, text).
 * @return array|WP_Error
 */
function riict_mail_ep_vacation_save( $req ) {
	$acc = riict_mail_account();
	if ( ! $acc ) {
		return new WP_Error( 'riict_mail_no_account', __( 'No mailbox is set up yet.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$from  = sanitize_text_field( (string) $req->get_param( 'from' ) );
	$until = sanitize_text_field( (string) $req->get_param( 'until' ) );
	if ( $from && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
		$from = '';
	}
	if ( $until && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) ) {
		$until = '';
	}
	$d = array(
		'active'  => $req->get_param( 'active' ) ? 1 : 0,
		'from'    => $from,
		'until'   => $until,
		'subject' => sanitize_text_field( (string) $req->get_param( 'subject' ) ),
		'text'    => wp_kses_post( (string) $req->get_param( 'text' ) ),
	);
	riict_mail_vacation_save_data( get_current_user_id(), $acc['id'], $d );
	$d['running'] = riict_mail_vacation_running( $d ) ? 1 : 0;
	return array( 'ok' => true ) + $d;
}

/**
 * Sends one reply with the SMTP data of the mailbox (like the send endpoint).
 *
 * @param array  $acc            Mailbox.
 * @param string $email          Recipient.
 * @param string $subject        Subject.
 * @param string $html           HTML body.
 * @param array  $extra_headers  Additional headers.
 * @return bool
 */
function riict_mail_vacation_reply( $acc, $email, $subject, $html, $extra_headers ) {
	$m = riict_mail_server( $acc );
	if ( ! $m ) {
		return false;
	}
	$pass  = riict_mail_decrypt( $acc['pass'] );
	$error = '';
	$setup = function ( $pm ) use ( $m, $acc, $pass, $html ) {
		$pm->isSMTP();
		$pm->Host        = $m['smtp_host'];
		$pm->Port        = $m['smtp_port'];
		$pm->SMTPAuth    = true;
		$pm->Username    = $acc['user'];
		$pm->Password    = $pass;
		$pm->SMTPSecure  = 'ssl' === $m['smtp_sec'] ? 'ssl' : ( 'starttls' === $m['smtp_sec'] ? 'tls' : '' );
		$pm->SMTPAutoTLS = 'none' !== $m['smtp_sec'];
		$pm->Timeout     = 20;
		if ( ! $m['verify'] ) {
			$pm->SMTPOptions = array(
				'ssl' => array(
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'allow_self_signed' => true,
				),
			);
		}
		$pm->setFrom( $acc['email'], $acc['name'] ? $acc['name'] : '', false );
		$pm->Sender  = $acc['email'];
		$pm->AltBody = html_entity_decode( wp_strip_all_tags( preg_replace( '#<(br|/p|/div|/li|/tr|/h\d)[^>]*>#i', "\n", $html ) ), ENT_QUOTES, 'UTF-8' );
	};
	$fail    = function ( $err ) use ( &$error ) {
		$error = $err->get_error_message();
	};
	$headers = array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), (array) $extra_headers );
	add_action( 'phpmailer_init', $setup, 999 );
	add_action( 'wp_mail_failed', $fail );
	$ok = wp_mail( $email, $subject, $html, $headers, array() );
	remove_action( 'phpmailer_init', $setup, 999 );
	remove_action( 'wp_mail_failed', $fail );
	return $ok;
}

/**
 * Checks new mails and answers them with the absence note.
 *
 * Called by the cron job and by the regular folder refresh of an
 * open mail page (throttled to one check per 5 minutes).
 *
 * @param int   $user_id User (0 = current).
 * @param array $acc     Mailbox (null = current).
 */
function riict_mail_vacation_maybe_run( $user_id = 0, $acc = null ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id ) {
		return;
	}
	if ( ! $acc ) {
		$acc = riict_mail_account( $user_id );
	}
	if ( ! $acc || empty( $acc['id'] ) ) {
		return;
	}
	$d = riict_mail_vacation_data( $user_id, $acc['id'] );
	if ( ! riict_mail_vacation_running( $d ) ) {
		return;
	}
	$now  = current_time( 'timestamp' );
	$last = (int) get_user_meta( $user_id, '_riict_mail_vac_last_' . $acc['id'], true );
	if ( $now - $last < 300 ) {
		return;
	}
	update_user_meta( $user_id, '_riict_mail_vac_last_' . $acc['id'], $now );

	$sent = get_user_meta( $user_id, '_riict_mail_vac_sent_' . $acc['id'], true );
	$sent = is_array( $sent ) ? $sent : array();
	// Drop entries older than 30 days.
	foreach ( $sent as $email => $ts ) {
		if ( ( $now - (int) $ts ) >= 30 * DAY_IN_SECONDS ) {
			unset( $sent[ $email ] );
		}
	}

	riict_mail_with(
		function ( $imap ) use ( $acc, $d, $now, &$sent ) {
			$inbox = 'INBOX';
			foreach ( $imap->folders() as $f ) {
				if ( 'inbox' === $f['special'] ) {
					$inbox = $f['name'];
				}
			}
			$imap->select( $inbox, true );
			$since = ! empty( $d['from'] ) ? strtotime( $d['from'] . ' 00:00' ) : 0;
			$since = max( $since ? $since : 0, $now - 7 * DAY_IN_SECONDS );
			$uids  = array_slice( $imap->search_since( $since ), 0, 50 );
			$me    = strtolower( (string) $acc['email'] );
			foreach ( $uids as $uid ) {
				$raw = $imap->source( $uid );
				if ( '' === $raw ) {
					continue;
				}
				$p = Riict_Mime::parse( $raw, '*' );
				$h = $p['headers'];
				// Do not answer machines and mailing lists.
				$auto = strtolower( trim( (string) ( $h['auto-submitted'] ?? '' ) ) );
				if ( '' !== $auto && 'no' !== $auto ) {
					continue;
				}
				if ( ! empty( $h['x-auto-response-suppress'] ) ) {
					continue;
				}
				$pre = strtolower( trim( (string) ( $h['precedence'] ?? '' ) ) );
				if ( false !== strpos( $pre, 'bulk' ) || false !== strpos( $pre, 'list' ) || false !== strpos( $pre, 'junk' ) ) {
					continue;
				}
				$from = Riict_Mime::parse_addresses( (string) ( $h['reply-to'] ?? '' ) );
				if ( ! $from ) {
					$from = Riict_Mime::parse_addresses( (string) ( $h['from'] ?? '' ) );
				}
				if ( ! $from || empty( $from[0]['email'] ) ) {
					continue;
				}
				$email = strtolower( (string) $from[0]['email'] );
				if ( ! is_email( $email ) || $email === $me ) {
					continue;
				}
				// At most one reply per sender and 4 days.
				if ( isset( $sent[ $email ] ) && ( $now - (int) $sent[ $email ] ) < 4 * DAY_IN_SECONDS ) {
					continue;
				}
				$subject = '' !== trim( (string) $d['subject'] ) ? (string) $d['subject'] : __( 'Out of office', 'riict-intranet' );
				$text    = '' !== trim( wp_strip_all_tags( (string) $d['text'] ) ) ? (string) $d['text'] : esc_html__( 'Thank you for your message. I am absent and will answer as soon as possible.', 'riict-intranet' );
				$mid     = trim( (string) ( $h['message-id'] ?? '' ) );
				$extra   = array( 'Auto-Submitted: auto-replied', 'X-Auto-Response-Suppress: All' );
				if ( $mid ) {
					$extra[] = 'In-Reply-To: ' . $mid;
					$extra[] = 'References: ' . $mid;
				}
				if ( riict_mail_vacation_reply( $acc, (string) $from[0]['email'], $subject, '<div>' . trim( $text ) . '</div>', $extra ) ) {
					$sent[ $email ] = $now;
				}
			}
		},
		$acc
	);

	// Keep the map small.
	if ( count( $sent ) > 300 ) {
		$sent = array_slice( $sent, -300, null, true );
	}
	update_user_meta( $user_id, '_riict_mail_vac_sent_' . $acc['id'], $sent );
}

/**
 * Cron job: checks all mailboxes with an active absence note.
 */
function riict_mail_vacation_cron() {
	if ( ! riict_is_pro() ) {
		return;
	}
	if ( ! riict_mail_enabled() ) {
		return;
	}
	$users = get_users(
		array(
			'fields'   => array( 'ID' ),
			'meta_key' => '_riict_mail_vacation',
		)
	);
	foreach ( $users as $u ) {
		foreach ( riict_mail_boxes( $u->ID ) as $box ) {
			riict_mail_vacation_maybe_run( (int) $u->ID, $box );
		}
	}
}
add_action( 'riict_mail_vacation_cron', 'riict_mail_vacation_cron' );

// 15 minute interval for the absence check.
add_filter(
	'cron_schedules',
	function ( $s ) {
		if ( ! isset( $s['riict_mail_vacation'] ) ) {
			$s['riict_mail_vacation'] = array(
				'interval' => 900,
				'display'  => __( 'RIICT mail absence check (15 minutes)', 'riict-intranet' ),
			);
		}
		return $s;
	}
);

// Schedule the check while the mail client is switched on.
add_action(
	'init',
	function () {
		if ( ! riict_mail_enabled() ) {
			return;
		}
		if ( ! wp_next_scheduled( 'riict_mail_vacation_cron' ) ) {
			wp_schedule_event( time() + 900, 'riict_mail_vacation', 'riict_mail_vacation_cron' );
		}
	}
);

/**
 * Cleans the HTML of a mail for display in a sandboxed frame.
 *
 * @param string $html   HTML.
 * @param bool   $remote Allow external images.
 * @return array html, remote (true if external content was found)
 */
function riict_mail_clean_html( $html, $remote = false ) {
	$found = false;
	// keep <style> blocks (without external resources), drop everything else wp_kses does not know
	$styles = array();
	$html   = preg_replace_callback(
		'#<style\b[^>]*>(.*?)</style>#is',
		function ( $m ) use ( &$styles, &$found, $remote ) {
			$css = $m[1];
			$css = preg_replace( '#@import[^;]*;#i', '', $css );
			$css = preg_replace( '#expression\s*\(#i', '(', $css );
			if ( preg_match( '#url\s*\(\s*[\'"]?\s*(https?:)?//#i', $css ) ) {
				$found = true;
				if ( ! $remote ) {
					$css = preg_replace( '#url\s*\([^)]*\)#i', 'none', $css );
				}
			}
			$styles[] = str_replace( '</', '<\/', $css );
			return '';
		},
		(string) $html
	);
	// body tag attributes (bgcolor) are lost; take the content of <body>
	if ( preg_match( '#<body[^>]*>(.*)</body>#is', $html, $m ) ) {
		$html = $m[1];
	}
	$allowed = wp_kses_allowed_html( 'post' );
	foreach ( array( 'table', 'td', 'th', 'tr', 'tbody', 'thead', 'tfoot', 'div', 'span', 'p', 'img', 'a', 'font', 'center', 'font' ) as $tag ) {
		$allowed[ $tag ] = array_merge(
			isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(),
			array(
				'style' => true, 'class' => true, 'align' => true, 'valign' => true, 'bgcolor' => true,
				'width' => true, 'height' => true, 'border' => true, 'cellpadding' => true, 'cellspacing' => true,
				'color' => true, 'face' => true, 'size' => true, 'colspan' => true, 'rowspan' => true,
				'src' => true, 'alt' => true, 'href' => true, 'title' => true,
			)
		);
	}
	$protocols = array( 'http', 'https', 'mailto', 'tel', 'data' );
	$html      = wp_kses( $html, $allowed, $protocols );
	// data: only for images
	$html = preg_replace( '#(<a\b[^>]*\shref=)(["\'])\s*data:[^"\']*\2#i', '$1$2#$2', $html );
	$html = preg_replace( '#(<img\b[^>]*\ssrc=)(["\'])\s*data:(?!image/(png|jpe?g|gif|webp);)[^"\']*\2#i', '$1$2$2', $html );
	// external images
	$html = preg_replace_callback(
		'#(<img\b[^>]*\ssrc=)(["\'])\s*((?:https?:)?//[^"\']*)\2#i',
		function ( $m ) use ( &$found, $remote ) {
			$found = true;
			return $remote ? $m[0] : $m[1] . $m[2] . $m[2] . ' data-riict-src=' . $m[2] . esc_attr( $m[3] ) . $m[2];
		},
		$html
	);
	if ( preg_match( '#style=["\'][^"\']*url\s*\(\s*["\']?\s*(https?:)?//#i', $html ) ) {
		$found = true;
		if ( ! $remote ) {
			$html = preg_replace( '#(style=["\'][^"\']*)url\s*\([^)]*\)#i', '$1none', $html );
		}
	}
	// links open in a new tab
	$html = preg_replace( '#<a\b(?![^>]*\btarget=)#i', '<a target="_blank" rel="noopener noreferrer"', $html );
	$css  = $styles ? '<style>' . implode( "\n", $styles ) . '</style>' : '';
	return array(
		'html'   => $css . $html,
		'remote' => $found,
	);
}

/**
 * Sets or removes \Seen or \Flagged.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_flag( $req ) {
	$folder = riict_mail_source_folder( $req );
	$uids   = riict_mail_req_uids( $req );
	$flag   = 'flagged' === $req->get_param( 'flag' ) ? '\\Flagged' : '\\Seen';
	$on     = (bool) $req->get_param( 'on' );
	$result = riict_mail_with(
		function ( $imap ) use ( $folder, $uids, $flag, $on ) {
			$imap->select( $folder );
			$imap->flag( $uids, $flag, $on );
			return array( 'ok' => true );
		}
	);
	if ( ! is_wp_error( $result ) && '\\Seen' === $flag ) {
		riict_mail_virtual_mark_seen( riict_mail_virtual_box_id(), $folder, $uids, $on );
	}
	riict_mail_card_cache_clear();
	return $result;
}

/**
 * Moves messages to another folder.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_move( $req ) {
	$folder = riict_mail_source_folder( $req );
	$target = riict_mail_req_folder( $req, 'target' );
	$uids   = riict_mail_req_uids( $req );
	$box    = riict_mail_virtual_box_id();
	$msgids = array_values( array_filter( array_map( 'strval', (array) $req->get_param( 'msgids' ) ), 'strlen' ) );

	// An undo may no longer know the UID (IMAP moves assign new ones); find the messages by Message-ID.
	if ( $msgids ) {
		$found = riict_mail_with(
			function ( $imap ) use ( $folder, $msgids ) {
				$imap->select( $folder, true );
				$uids = array();
				foreach ( $msgids as $msgid ) {
					$uids = array_merge( $uids, $imap->search_message_id( $msgid ) );
				}
				return array_values( array_unique( $uids ) );
			}
		);
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! $found ) {
			return new WP_Error( 'riict_mail_notfound', __( 'The message no longer exists.', 'riict-intranet' ), array( 'status' => 404 ) );
		}
		$uids = $found;
	}

	$virtual_target = riict_mail_virtual_from_name( $target );

	if ( false !== $virtual_target ) {
		$done = riict_mail_virtual_assign( $box, $folder, $uids, $virtual_target );
		return is_wp_error( $done ) ? $done : array( 'ok' => true, 'virtual' => true );
	}

	// Moving out of a virtual folder really moves the message on the IMAP server.
	$source = riict_mail_source_folder( $req );
	$result = riict_mail_with(
		function ( $imap ) use ( $source, $target, $uids ) {
			$imap->select( $source );
			$imap->move( $uids, $target );
			return array( 'ok' => true );
		}
	);
	if ( ! is_wp_error( $result ) ) {
		riict_mail_virtual_remove( $box, $source, $uids );
	}
	riict_mail_card_cache_clear();
	return $result;
}

/**
 * Removes messages from a virtual folder without touching the IMAP mailbox.
 * Used when a move is undone.
 *
 * @param WP_REST_Request $req Request.
 * @return array
 */
function riict_mail_ep_unassign( $req ) {
	$source = riict_mail_source_folder( $req );
	$uids   = riict_mail_req_uids( $req );
	riict_mail_virtual_assign( riict_mail_virtual_box_id(), $source, $uids, '' );
	riict_mail_card_cache_clear();
	return array( 'ok' => true );
}

/**
 * Deletes messages: into the trash, or permanently when already in the trash.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_delete( $req ) {
	$folder = riict_mail_source_folder( $req );
	$uids   = riict_mail_req_uids( $req );
	$box    = riict_mail_virtual_box_id();
	$result = riict_mail_with(
		function ( $imap ) use ( $folder, $uids ) {
			$trash = '';
			foreach ( $imap->folders() as $f ) {
				if ( 'trash' === $f['special'] ) {
					$trash = $f['name'];
				}
			}
			$imap->select( $folder );
			if ( $trash && $trash !== $folder ) {
				$imap->move( $uids, $trash );
				return array( 'ok' => true, 'trash' => $trash );
			}
			$imap->delete( $uids );
			return array( 'ok' => true, 'trash' => '' );
		}
	);
	if ( ! is_wp_error( $result ) ) {
		riict_mail_virtual_remove( $box, $folder, $uids );
	}
	riict_mail_card_cache_clear();
	return $result;
}

/* ---------- file store ---------- */

/**
 * Lists a folder of the file store (only what the user may access).
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_store( $req ) {
	$path = riict_sanitize_folder_path( (string) $req->get_param( 'path' ) );
	if ( '' === $path ) {
		$roots = array();
		$shared = riict_folders_shared_slug();
		$roots[] = array( 'path' => $shared, 'name' => riict_folder_display_name( $shared ), 'dir' => true );
		foreach ( riict_get_abteilungen() as $key => $name ) {
			if ( riict_user_can_access_folder( $key ) && is_dir( riict_folder_abspath( $key ) ) ) {
				$roots[] = array( 'path' => $key, 'name' => $name, 'dir' => true );
			}
		}
		$own = riict_user_folder_path();
		if ( $own ) {
			$roots[] = array( 'path' => $own, 'name' => __( 'My folder', 'riict-intranet' ), 'dir' => true );
		}
		return array( 'path' => '', 'parent' => null, 'items' => $roots );
	}
	if ( ! riict_user_can_access_folder( $path ) ) {
		return new WP_Error( 'riict_mail_store', __( 'No access to this folder.', 'riict-intranet' ), array( 'status' => 403 ) );
	}
	$abs = riict_folder_abspath( $path );
	if ( ! $abs || ! is_dir( $abs ) ) {
		return new WP_Error( 'riict_mail_store', __( 'Folder not found.', 'riict-intranet' ), array( 'status' => 404 ) );
	}
	$items = array();
	foreach ( (array) scandir( $abs ) as $name ) {
		if ( '.' === $name[0] || 'index.php' === $name ) {
			continue;
		}
		$full    = $abs . '/' . $name;
		$items[] = array(
			'path' => $path . '/' . $name,
			'name' => $name,
			'dir'  => is_dir( $full ),
			'size' => is_file( $full ) ? (int) filesize( $full ) : 0,
		);
	}
	usort(
		$items,
		function ( $a, $b ) {
			return $a['dir'] === $b['dir'] ? strnatcasecmp( $a['name'], $b['name'] ) : ( $a['dir'] ? -1 : 1 );
		}
	);
	$parent = false !== strpos( $path, '/' ) ? substr( $path, 0, strrpos( $path, '/' ) ) : '';
	if ( riict_folders_user_root() === $parent ) {
		$parent = '';
	}
	return array( 'path' => $path, 'parent' => $parent, 'items' => $items );
}

/**
 * Writes content as a new file into a folder of the file store (unique name).
 *
 * @param string $folder  Relative folder.
 * @param string $name    File name.
 * @param string $content Content.
 * @return string|WP_Error Relative path of the new file.
 */
function riict_mail_store_put( $folder, $name, $content ) {
	$folder = riict_sanitize_folder_path( $folder );
	if ( '' === $folder || ! riict_user_can_access_folder( $folder ) ) {
		return new WP_Error( 'riict_mail_store', __( 'No access to this folder.', 'riict-intranet' ), array( 'status' => 403 ) );
	}
	$abs = riict_folder_abspath( $folder );
	if ( ! $abs || ! is_dir( $abs ) ) {
		return new WP_Error( 'riict_mail_store', __( 'Folder not found.', 'riict-intranet' ), array( 'status' => 404 ) );
	}
	$safe = riict_sanitize_folder_name( $name );
	$ext  = strtolower( pathinfo( $safe, PATHINFO_EXTENSION ) );
	if ( '' === $safe || ! in_array( $ext, riict_allowed_extensions(), true ) ) {
		/* translators: %s: file name */
		return new WP_Error( 'riict_mail_store', sprintf( __( 'This file type cannot be stored in the file store: %s', 'riict-intranet' ), $name ), array( 'status' => 400 ) );
	}
	$base = pathinfo( $safe, PATHINFO_FILENAME );
	$dest = $abs . '/' . $safe;
	$n    = 1;
	while ( file_exists( $dest ) ) {
		$safe = $base . '-' . $n . '.' . $ext;
		$dest = $abs . '/' . $safe;
		++$n;
	}
	if ( ! riict_fs_put( $dest, $content ) ) {
		return new WP_Error( 'riict_mail_store', __( 'The file could not be saved.', 'riict-intranet' ), array( 'status' => 500 ) );
	}
	do_action( 'riict_files_changed' );
	return $folder . '/' . $safe;
}

/**
 * Saves an attachment in the file store.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_save_attachment( $req ) {
	$folder = riict_mail_source_folder( $req );
	$uid    = absint( $req->get_param( 'uid' ) );
	$part   = preg_replace( '/[^0-9.]/', '', (string) $req->get_param( 'part' ) );
	$target = (string) $req->get_param( 'target' );
	return riict_mail_with(
		function ( $imap ) use ( $folder, $uid, $part, $target ) {
			$imap->select( $folder, true );
			$p = Riict_Mime::parse( $imap->source( $uid ), $part );
			foreach ( array_merge( $p['attachments'], $p['inline'] ) as $a ) {
				if ( $a['part'] === $part && isset( $a['content'] ) ) {
					$rel = riict_mail_store_put( $target, $a['name'], $a['content'] );
					return is_wp_error( $rel ) ? $rel : array( 'ok' => true, 'path' => $rel, 'url' => riict_folder_download_url( $rel ) );
				}
			}
			return new WP_Error( 'riict_mail_notfound', __( 'Attachment not found.', 'riict-intranet' ), array( 'status' => 404 ) );
		}
	);
}

/**
 * Saves a whole message as .eml and all attachments as single files in the file store.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_save_message( $req ) {
	$folder = riict_mail_source_folder( $req );
	$uid    = absint( $req->get_param( 'uid' ) );
	$target = (string) $req->get_param( 'target' );
	$result = riict_mail_with(
		function ( $imap ) use ( $folder, $uid, $target ) {
			$imap->select( $folder, true );
			$raw = $imap->source( $uid );
			if ( '' === $raw ) {
				return new WP_Error( 'riict_mail_notfound', __( 'The message no longer exists.', 'riict-intranet' ), array( 'status' => 404 ) );
			}
			$parsed = Riict_Mime::parse( $raw, '*' );
			$subject = trim( (string) ( $parsed['headers']['subject'] ?? '' ) );
			$name = '' === $subject ? __( 'e-mail', 'riict-intranet' ) : $subject;
			$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 80, 'UTF-8' ) : substr( $name, 0, 80 );
			$rel = riict_mail_store_put( $target, sanitize_file_name( $name ) . '.eml', $raw );
			if ( is_wp_error( $rel ) ) {
				return $rel;
			}
			$saved = array( $rel );
			foreach ( (array) $parsed['attachments'] as $att ) {
				if ( ! isset( $att['content'] ) ) {
					continue;
				}
				$att_rel = riict_mail_store_put( $target, (string) $att['name'], $att['content'] );
				if ( is_wp_error( $att_rel ) ) {
					return $att_rel;
				}
				$saved[] = $att_rel;
			}
			return array(
				'ok'    => true,
				'files' => $saved,
				'count' => count( $saved ),
			);
		}
	);
	return $result;
}

/* ---------- attachment download ---------- */

/**
 * Delivers an attachment (?riict_mail_att=1&folder=…&uid=…&part=…&_wpnonce=…).
 */
function riict_mail_handle_attachment() {
	if ( ! riict_has_query( 'riict_mail_att' ) || ! is_user_logged_in() || ! riict_mail_enabled() ) {
		return;
	}
	if ( ! wp_verify_nonce( riict_query_text( '_wpnonce' ), 'riict_mail_att' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'riict-intranet' ), '', array( 'response' => 403 ) );
	}
	$folder = wp_check_invalid_utf8( riict_query_text( 'folder' ) );
	$uid    = riict_query_int( 'uid' );
	$part   = preg_replace( '/[^0-9.]/', '', riict_query_text( 'part' ) );
	$res    = riict_mail_with(
		function ( $imap ) use ( $folder, $uid, $part ) {
			$imap->select( '' === $folder ? 'INBOX' : $folder, true );
			$p = Riict_Mime::parse( $imap->source( $uid ), $part );
			foreach ( array_merge( $p['attachments'], $p['inline'] ) as $a ) {
				if ( $a['part'] === $part && isset( $a['content'] ) ) {
					return $a;
				}
			}
			return null;
		}
	);
	if ( is_wp_error( $res ) || ! $res ) {
		wp_die( esc_html__( 'Attachment not found.', 'riict-intranet' ), '', array( 'response' => 404 ) );
	}
	$inline = riict_has_query( 'inline' ) && preg_match( '#^(image/(png|jpe?g|gif|webp)|application/pdf|text/plain)$#', $res['type'] );
	nocache_headers();
	header( 'Content-Type: ' . ( $inline ? $res['type'] : 'application/octet-stream' ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( "Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox" );
	header( 'Content-Length: ' . strlen( $res['content'] ) );
	header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . "; filename*=UTF-8''" . rawurlencode( $res['name'] ) );
	echo $res['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file download.
	exit;
}
add_action( 'template_redirect', 'riict_mail_handle_attachment', 1 );

/* ---------- templates ---------- */

/**
 * Content of a template for the mail editor (automatic placeholders filled).
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_template( $req ) {
	$id = absint( $req->get_param( 'id' ) );
	if ( ! function_exists( 'riict_template_can_view' ) || ! riict_template_can_view( $id ) ) {
		return new WP_Error( 'riict_mail_tpl', __( 'Template not found.', 'riict-intranet' ), array( 'status' => 404 ) );
	}
	$tpl = get_post( $id );
	return array(
		'title' => $tpl->post_title,
		'html'  => riict_templates_fill( $tpl->post_content, '', array() ),
	);
}

/**
 * Signature of the current mailbox: own text (tpl=-1), a template (tpl=ID) or the mailbox's choice (tpl=0).
 *
 * @param WP_REST_Request $req Request.
 * @return array
 */
function riict_mail_ep_signature( $req ) {
	$tpl = (int) $req->get_param( 'tpl' );
	return array( 'html' => riict_mail_signature_html( riict_mail_account(), $tpl ) );
}

/* ==================================================================
 * Sending
 * ================================================================== */

/**
 * Splits an address field ("a@b.ch, Name <c@d.ch>") into valid addresses.
 *
 * @param string $field Field.
 * @return string[] Addresses as "Name <mail>" or "mail".
 */
function riict_mail_addresses( $field ) {
	$out = array();
	foreach ( Riict_Mime::parse_addresses( str_replace( ';', ',', (string) $field ) ) as $a ) {
		$email = sanitize_email( $a['email'] );
		if ( ! is_email( $email ) ) {
			continue;
		}
		$name  = trim( preg_replace( '/[\r\n<>",]/', '', $a['name'] ) );
		$out[] = '' !== $name ? $name . ' <' . $email . '>' : $email;
	}
	return $out;
}

/**
 * Sends an e-mail through the SMTP server of the user and stores it in "Sent".
 *
 * @param WP_REST_Request $req Request (multipart).
 * @return array|WP_Error
 */
function riict_mail_ep_send( $req ) {
	$acc = riict_mail_account();
	if ( ! $acc ) {
		return new WP_Error( 'riict_mail_no_account', __( 'No mailbox is set up yet.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$to  = riict_mail_addresses( $req->get_param( 'to' ) );
	$cc  = riict_mail_addresses( $req->get_param( 'cc' ) );
	$bcc = riict_mail_addresses( $req->get_param( 'bcc' ) );
	if ( ! $to && ! $cc && ! $bcc ) {
		return new WP_Error( 'riict_mail_to', __( 'Please enter at least one valid recipient.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$subject = sanitize_text_field( (string) $req->get_param( 'subject' ) );
	$html    = riict_mail_body_html( (string) $req->get_param( 'html' ) );

	$tmp_dir = trailingslashit( get_temp_dir() ) . 'riict-mail-' . wp_generate_password( 12, false );
	wp_mkdir_p( $tmp_dir );
	$attachments = array();
	$total       = 0;
	$cleanup     = function () use ( $tmp_dir ) {
		foreach ( (array) glob( $tmp_dir . '/*' ) as $f ) {
			riict_fs_delete( $f );
		}
		riict_fs_rmdir( $tmp_dir );
	};

	// 1) uploads from the computer
	$files = $req->get_file_params();
	if ( ! empty( $files['files']['name'] ) && is_array( $files['files']['name'] ) ) {
		foreach ( $files['files']['name'] as $i => $name ) {
			if ( ! empty( $files['files']['error'][ $i ] ) || ! is_uploaded_file( $files['files']['tmp_name'][ $i ] ) ) {
				continue;
			}
			$total += (int) $files['files']['size'][ $i ];
			$name   = sanitize_file_name( $name );
			$dest   = $tmp_dir . '/' . count( $attachments ) . '-' . $name;
			if ( ! riict_fs_move( $files['files']['tmp_name'][ $i ], $dest ) ) {
				continue;
			}
			riict_mail_add_attachment( $attachments, $name, $dest );
		}
	}
	// 2) files from the file store
	$store = $req->get_param( 'store' );
	foreach ( is_array( $store ) ? $store : array() as $rel ) {
		$rel = riict_sanitize_folder_path( (string) $rel );
		$dir = false !== strpos( $rel, '/' ) ? substr( $rel, 0, strrpos( $rel, '/' ) ) : $rel;
		$abs = riict_folder_abspath( $rel );
		if ( '' === $rel || ! riict_user_can_access_folder( $dir ) || ! $abs || ! is_file( $abs ) ) {
			$cleanup();
			/* translators: %s: file */
			return new WP_Error( 'riict_mail_store', sprintf( __( 'No access to %s.', 'riict-intranet' ), $rel ), array( 'status' => 403 ) );
		}
		$total += (int) filesize( $abs );
		riict_mail_add_attachment( $attachments, basename( $abs ), $abs );
	}
	// 3) attachments of the forwarded message
	$fwd_uid   = absint( $req->get_param( 'fwd_uid' ) );
	$fwd_parts = $req->get_param( 'fwd_parts' );
	if ( $fwd_uid && is_array( $fwd_parts ) && $fwd_parts ) {
		$fwd_folder = riict_mail_req_folder( $req, 'fwd_folder' );
		$res        = riict_mail_with(
			function ( $imap ) use ( $fwd_folder, $fwd_uid ) {
				$imap->select( $fwd_folder, true );
				return Riict_Mime::parse( $imap->source( $fwd_uid ), '*' );
			}
		);
		if ( ! is_wp_error( $res ) ) {
			$want = array_map( 'strval', $fwd_parts );
			foreach ( $res['attachments'] as $a ) {
				if ( in_array( $a['part'], $want, true ) && isset( $a['content'] ) ) {
					$name = sanitize_file_name( $a['name'] );
					$dest = $tmp_dir . '/' . count( $attachments ) . '-' . $name;
					riict_fs_put( $dest, $a['content'] );
					$total += strlen( $a['content'] );
					riict_mail_add_attachment( $attachments, $name, $dest );
				}
			}
		}
	}
	if ( $total > 25 * 1024 * 1024 ) {
		$cleanup();
		return new WP_Error( 'riict_mail_size', __( 'The attachments are larger than 25 MB.', 'riict-intranet' ), array( 'status' => 400 ) );
	}

	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	foreach ( $cc as $a ) {
		$headers[] = 'Cc: ' . $a;
	}
	foreach ( $bcc as $a ) {
		$headers[] = 'Bcc: ' . $a;
	}
	$in_reply = preg_replace( '/[^\x21-\x7e]/', '', (string) $req->get_param( 'in_reply_to' ) );
	$refs     = trim( preg_replace( '/[^\x21-\x7e ]/', '', (string) $req->get_param( 'references' ) ) );
	if ( $in_reply ) {
		$headers[] = 'In-Reply-To: ' . $in_reply;
		$headers[] = 'References: ' . trim( $refs . ' ' . $in_reply );
	}

	$m     = riict_mail_server( $acc );
	if ( ! $m ) {
		return new WP_Error( 'riict_mail_server', __( 'No mail server is set for this mailbox.', 'riict-intranet' ), array( 'status' => 400 ) );
	}
	$pass  = riict_mail_decrypt( $acc['pass'] );
	$error = '';
	$setup = function ( $pm ) use ( $m, $acc, $pass, $html ) {
		$pm->isSMTP();
		$pm->Host        = $m['smtp_host'];
		$pm->Port        = $m['smtp_port'];
		$pm->SMTPAuth    = true;
		$pm->Username    = $acc['user'];
		$pm->Password    = $pass;
		$pm->SMTPSecure  = 'ssl' === $m['smtp_sec'] ? 'ssl' : ( 'starttls' === $m['smtp_sec'] ? 'tls' : '' );
		$pm->SMTPAutoTLS = 'none' !== $m['smtp_sec'];
		$pm->Timeout     = 30;
		if ( ! $m['verify'] ) {
			$pm->SMTPOptions = array(
				'ssl' => array(
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'allow_self_signed' => true,
				),
			);
		}
		$pm->setFrom( $acc['email'], $acc['name'] ? $acc['name'] : '', false );
		$pm->Sender  = $acc['email'];
		$pm->AltBody = html_entity_decode( wp_strip_all_tags( preg_replace( '#<(br|/p|/div|/li|/tr|/h\d)[^>]*>#i', "\n", $html ) ), ENT_QUOTES, 'UTF-8' );
	};
	$fail  = function ( $err ) use ( &$error ) {
		$error = $err->get_error_message();
	};
	add_action( 'phpmailer_init', $setup, 999 );
	add_action( 'wp_mail_failed', $fail );
	$ok = wp_mail( array_merge( $to ), $subject, $html, $headers, $attachments );
	remove_action( 'phpmailer_init', $setup, 999 );
	remove_action( 'wp_mail_failed', $fail );

	$mime = '';
	if ( $ok ) {
		global $phpmailer;
		if ( $phpmailer && method_exists( $phpmailer, 'getSentMIMEMessage' ) ) {
			$mime = $phpmailer->getSentMIMEMessage();
		}
	}
	$cleanup();
	if ( ! $ok ) {
		/* translators: %s: error message of the mail server */
		return new WP_Error( 'riict_mail_send', sprintf( __( 'The e-mail could not be sent: %s', 'riict-intranet' ), $error ? $error : __( 'unknown error', 'riict-intranet' ) ), array( 'status' => 502 ) );
	}

	// store in "Sent", mark the original as answered
	$reply_folder = (string) $req->get_param( 'reply_folder' );
	$reply_uid    = absint( $req->get_param( 'reply_uid' ) );
	$draft_id     = trim( preg_replace( '/[^\x21-\x7e]/', '', (string) $req->get_param( 'draft_id' ) ) );
	$stored       = riict_mail_with(
		function ( $imap ) use ( $mime, $reply_folder, $reply_uid, $draft_id ) {
			$sent    = '';
			$drafts  = '';
			foreach ( $imap->folders() as $f ) {
				if ( 'sent' === $f['special'] ) {
					$sent = $f['name'];
				}
				if ( 'drafts' === $f['special'] ) {
					$drafts = $f['name'];
				}
			}
			if ( ! $sent ) {
				$sent = 'Sent';
				$imap->create( $sent );
			}
			if ( $mime ) {
				$imap->append( $sent, $mime, '\\Seen' );
			}
			// A sent draft is removed from the drafts folder.
			if ( $draft_id && $drafts ) {
				$imap->select( $drafts );
				$old = $imap->search_message_id( $draft_id );
				if ( $old ) {
					$imap->delete( $old );
				}
			}
			if ( $reply_uid && '' !== $reply_folder ) {
				$imap->select( $reply_folder );
				$imap->flag( array( $reply_uid ), '\\Answered', true );
			}
			return $sent;
		}
	);
	return array(
		'ok'   => true,
		'sent' => is_wp_error( $stored ) ? '' : $stored,
		'note' => is_wp_error( $stored ) ? $stored->get_error_message() : '',
	);
}

/**
 * Adds an attachment under a unique file name (wp_mail() takes the keys as names).
 *
 * @param array  $list List (by reference).
 * @param string $name File name.
 * @param string $path Path.
 */
function riict_mail_add_attachment( &$list, $name, $path ) {
	$base = $name;
	$n    = 1;
	while ( isset( $list[ $name ] ) || is_numeric( $name ) ) {
		$name = pathinfo( $base, PATHINFO_FILENAME ) . '-' . $n . ( pathinfo( $base, PATHINFO_EXTENSION ) ? '.' . pathinfo( $base, PATHINFO_EXTENSION ) : '' );
		++$n;
	}
	$list[ $name ] = $path;
}

/**
 * HTML for sending: content of the editor with the styles e-mail programs need inline.
 *
 * @param string $html Editor content.
 * @return string Complete HTML document.
 */
function riict_mail_body_html( $html ) {
	$html = riict_fpb_kses( $html );
	if ( function_exists( 'riict_fpb_strip_editor_markup' ) ) {
		$html = riict_fpb_strip_editor_markup( $html );
	}
	// widgets of the editor: neutral blocks; tables with lines; images limited to the width
	$html = preg_replace( '#\sdata-(id|type|tabs)="[^"]*"#', '', $html );
	$html = preg_replace( '#<table\b(?![^>]*style=)#i', '<table style="border-collapse:collapse;width:100%"', $html );
	$html = preg_replace( '#<(td|th)\b(?![^>]*style=)#i', '<$1 style="border:1px solid #d1d5db;padding:4px 8px;text-align:left"', $html );
	$html = preg_replace( '#<img\b(?![^>]*style=)#i', '<img style="max-width:100%;height:auto"', $html );
	$html = str_replace( '<span class="fpb-tab"', '<span style="display:inline-block" class="fpb-tab"', $html );
	return '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1c1d21">' . $html . '</body></html>';
}

/* ==================================================================
 * Save a mail as a post
 * ================================================================== */

/**
 * Creates a document from an e-mail (body, sender, date, optionally the attachments in the file store).
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function riict_mail_ep_save_post( $req ) {
	if ( ! function_exists( 'riict_form_url' ) ) {
		return new WP_Error( 'riict_mail_post', 'missing', array( 'status' => 500 ) );
	}
	$folder  = riict_mail_source_folder( $req );
	$uid     = absint( $req->get_param( 'uid' ) );
	$title   = sanitize_text_field( (string) $req->get_param( 'title' ) );
	$arten   = riict_get_arten();
	$abts    = riict_get_abteilungen();
	$art     = sanitize_key( (string) $req->get_param( 'art' ) );
	$abt     = sanitize_key( (string) $req->get_param( 'abteilung' ) );
	$zugriff = sanitize_key( (string) $req->get_param( 'zugriff' ) );
	$target  = (string) $req->get_param( 'att_folder' );
	if ( ! in_array( $zugriff, array( 'alle', 'abteilung', 'privat' ), true ) ) {
		$zugriff = 'alle';
	}
	$res = riict_mail_with(
		function ( $imap ) use ( $folder, $uid ) {
			$imap->select( $folder, true );
			return Riict_Mime::parse( $imap->source( $uid ), '*' );
		}
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$h = $res['headers'];
	if ( '' === $title ) {
		$title = '' !== ( $h['subject'] ?? '' ) ? $h['subject'] : __( '(no subject)', 'riict-intranet' );
	}
	$body = '' !== trim( $res['html'] ) ? riict_mail_clean_html( $res['html'], false )['html'] : '<p>' . nl2br( esc_html( $res['text'] ) ) . '</p>';
	$body = preg_replace( '#<style\b[^>]*>.*?</style>#is', '', $body );
	$meta = '<p style="color:#64748b;font-size:13px"><strong>' . esc_html__( 'From', 'riict-intranet' ) . ':</strong> ' . esc_html( $h['from'] ?? '' ) . '<br><strong>' . esc_html__( 'To', 'riict-intranet' ) . ':</strong> ' . esc_html( $h['to'] ?? '' ) . '<br><strong>' . esc_html__( 'Date', 'riict-intranet' ) . ':</strong> ' . esc_html( isset( $h['date'] ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $h['date'] ) ) : '' ) . '</p>';

	$links = array();
	if ( '' !== trim( $target ) && $res['attachments'] ) {
		foreach ( $res['attachments'] as $a ) {
			if ( ! isset( $a['content'] ) ) {
				continue;
			}
			$rel = riict_mail_store_put( $target, $a['name'], $a['content'] );
			if ( is_wp_error( $rel ) ) {
				return $rel;
			}
			$links[] = '<li><a href="' . esc_url( riict_folder_download_url( $rel ) ) . '">' . esc_html( basename( $rel ) ) . '</a></li>';
		}
	}
	$att_html = $links ? '<p><strong>' . esc_html__( 'Attachments', 'riict-intranet' ) . ':</strong></p><ul>' . implode( '', $links ) . '</ul>' : '';
	$content  = '<div class="fpb-widget" data-type="text"><div class="fpb-widget-content"><div class="fpb-w-text">' . $meta . $body . $att_html . '</div></div></div>';
	$content  = riict_sanitize_post_content( $content );

	kses_remove_filters(); // filtered above (keeps the layout of the editor)
	$post_id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'riict_document',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $content,
				'post_author'  => get_current_user_id(),
			)
		),
		true
	);
	kses_init();
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}
	update_post_meta( $post_id, '_riict_art', isset( $arten[ $art ] ) ? $art : '' );
	update_post_meta( $post_id, '_riict_abteilung', isset( $abts[ $abt ] ) ? $abt : '' );
	update_post_meta( $post_id, '_riict_zugriff', ( 'abteilung' === $zugriff && ! isset( $abts[ $abt ] ) ) ? 'alle' : $zugriff );
	return array(
		'ok'  => true,
		'id'  => $post_id,
		'url' => get_permalink( $post_id ),
	);
}

/* ==================================================================
 * Backend: settings section (tab "E-mail" in Settings & documentation)
 * ================================================================== */

/**
 * Prints the mail settings inside the settings form.
 */
function riict_mail_render_settings() {
	$m   = riict_mail_settings();
	$sec = function ( $name, $value ) {
		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( array( 'ssl' => 'SSL/TLS', 'starttls' => 'STARTTLS', 'none' => __( 'None (not recommended)', 'riict-intranet' ) ) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $value, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	};
	?>
	<h2 style="margin-top:30px;" data-riict-tab="mail"><?php esc_html_e( 'E-mail client', 'riict-intranet' ); ?></h2>
	<p><?php esc_html_e( 'Employees read and send the mail of their own mailboxes in the intranet. Every mailbox can use its own server (provider list or automatic detection) – a central server is optional: if all addresses are at the same provider, enter it below and employees only need address and password. Administrators can set up mailboxes for employees in the frontend admin panel (tab "E-mail").', 'riict-intranet' ); ?></p>
	<table class="form-table">
		<tr>
			<th><?php esc_html_e( 'E-mail client', 'riict-intranet' ); ?></th>
			<td><label><input type="checkbox" name="mail_enabled" value="1" <?php checked( $m['enabled'] ); ?>> <?php esc_html_e( 'Switch on the e-mail client', 'riict-intranet' ); ?></label></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Mail page', 'riict-intranet' ); ?></th>
			<td>
				<?php wp_dropdown_pages( array( 'name' => 'mail_page', 'selected' => (int) $m['page'], 'show_option_none' => esc_html__( '— create automatically —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
				<p class="description"><?php echo wp_kses_post( __( 'Page with <code>[riict_mail]</code>.', 'riict-intranet' ) ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Own servers', 'riict-intranet' ); ?></th>
			<td><label><input type="checkbox" name="mail_own" value="1" <?php checked( $m['own'] ); ?>> <?php esc_html_e( 'Employees may add mailboxes of any provider themselves (otherwise only administrators, or the central server)', 'riict-intranet' ); ?></label></td>
		</tr>
		<tr>
			<th colspan="2" style="padding-bottom:0"><?php esc_html_e( 'Central server (optional)', 'riict-intranet' ); ?></th>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Incoming mail (IMAP)', 'riict-intranet' ); ?></th>
			<td>
				<input type="text" name="mail_imap_host" value="<?php echo esc_attr( $m['imap_host'] ); ?>" placeholder="imap.example.com" class="regular-text">
				<?php esc_html_e( 'Port', 'riict-intranet' ); ?> <input type="number" name="mail_imap_port" value="<?php echo esc_attr( $m['imap_port'] ); ?>" style="width:80px">
				<?php $sec( 'mail_imap_sec', $m['imap_sec'] ); ?>
				<p class="description"><?php esc_html_e( 'Usually port 993 with SSL/TLS.', 'riict-intranet' ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Outgoing mail (SMTP)', 'riict-intranet' ); ?></th>
			<td>
				<input type="text" name="mail_smtp_host" value="<?php echo esc_attr( $m['smtp_host'] ); ?>" placeholder="smtp.example.com" class="regular-text">
				<?php esc_html_e( 'Port', 'riict-intranet' ); ?> <input type="number" name="mail_smtp_port" value="<?php echo esc_attr( $m['smtp_port'] ); ?>" style="width:80px">
				<?php $sec( 'mail_smtp_sec', $m['smtp_sec'] ); ?>
				<p class="description"><?php esc_html_e( 'Usually port 465 with SSL/TLS or 587 with STARTTLS. The same user name and password as for IMAP are used.', 'riict-intranet' ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'User name', 'riict-intranet' ); ?></th>
			<td>
				<label><input type="radio" name="mail_login" value="email" <?php checked( 'email', $m['login'] ); ?>> <?php esc_html_e( 'the complete e-mail address (most providers)', 'riict-intranet' ); ?></label><br>
				<label><input type="radio" name="mail_login" value="local" <?php checked( 'local', $m['login'] ); ?>> <?php esc_html_e( 'only the part before the @', 'riict-intranet' ); ?></label>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Domain', 'riict-intranet' ); ?></th>
			<td>
				<input type="text" name="mail_domain" value="<?php echo esc_attr( $m['domain'] ); ?>" placeholder="example.com" class="regular-text">
				<p class="description"><?php esc_html_e( 'Optional: domain of the company addresses, shown as an example when a user sets up the mailbox.', 'riict-intranet' ); ?></p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Certificates', 'riict-intranet' ); ?></th>
			<td><label><input type="checkbox" name="mail_verify" value="1" <?php checked( $m['verify'] ); ?>> <?php esc_html_e( 'Check the certificate of the mail server (recommended; switch off only for servers with a self-signed certificate)', 'riict-intranet' ); ?></label></td>
		</tr>
	</table>
	<?php
}

/* ==================================================================
 * Navigation
 * ================================================================== */

/**
 * Adds "E-mail" to the navigation of the user widget.
 *
 * @param array $items Items (label, url, icon).
 * @return array
 */
function riict_mail_nav_item( $items ) {
	$url = riict_mail_page_url();
	if ( $url ) {
		$items[] = array( 'icon' => '✉️', 'label' => __( 'E-mail', 'riict-intranet' ), 'url' => $url );
	}
	return $items;
}
add_filter( 'riict_user_nav_items', 'riict_mail_nav_item' );

/* ==================================================================
 * New mails in the RIICT Account Card
 * ================================================================== */

/**
 * Removes the cached "new mails" list of the current user.
 *
 * Called when a message is opened or its flags change, so the account card
 * does not keep showing a mail that was just marked as read.
 *
 * @return void
 */
function riict_mail_card_cache_clear() {
	delete_user_meta( get_current_user_id(), '_riict_mail_card_new' );
}

/**
 * Newest unseen messages of all mailboxes of the current user.
 *
 * A short user-meta cache avoids an IMAP login on every page view. The cache
 * is cleared as soon as the user reads or flags a message.
 *
 * @return array count and items (box, folder, uid, subject, from, date)
 */
function riict_mail_new_items() {
	if ( ! is_user_logged_in() || ! riict_mail_enabled() ) {
		return array( 'count' => 0, 'items' => array() );
	}

	$user = get_current_user_id();
	$key  = '_riict_mail_card_new';
	$cached = get_user_meta( $user, $key, true );
	if ( is_array( $cached ) && isset( $cached['time'] ) && time() - (int) $cached['time'] < 60 ) {
		return $cached;
	}

	$out = array(
		'time'  => time(),
		'count' => 0,
		'items' => array(),
	);

	foreach ( riict_mail_boxes( $user ) as $box ) {
		riict_mail_with(
			function ( $imap ) use ( &$out, $box ) {
				$folder = 'INBOX';
				if ( ! $imap->select( $folder, true ) ) {
					return;
				}
				$uids = $imap->search_unseen();
				if ( ! $uids ) {
					return;
				}
				$out['count'] += count( $uids );
				$rows = $imap->overview( array_slice( $uids, 0, 10 ) );
				foreach ( array_slice( $uids, 0, 5 ) as $uid ) {
					if ( ! isset( $rows[ $uid ] ) ) {
						continue;
					}
					$row     = $rows[ $uid ];
					$subject = wp_check_invalid_utf8( (string) ( $row['subject'] ?? '' ) );
					$subject = trim( preg_replace( '/[\x00-\x1f\x7f]/', '', $subject ) );
					if ( '' === $subject ) {
						$subject = __( '(no subject)', 'riict-intranet' );
					}
					if ( function_exists( 'mb_strlen' ) && mb_strlen( $subject, 'UTF-8' ) > 62 ) {
						$subject = mb_substr( $subject, 0, 59, 'UTF-8' ) . '…';
					}
					$from = '';
					if ( ! empty( $row['from'][0]['name'] ) ) {
						$from = wp_check_invalid_utf8( (string) $row['from'][0]['name'] );
					} elseif ( ! empty( $row['from'][0]['email'] ) ) {
						$from = (string) $row['from'][0]['email'];
					}
					$out['items'][] = array(
						'box'    => (string) ( $box['id'] ?? '' ),
						'folder' => $folder,
						'uid'    => (int) $uid,
						'subject' => $subject,
						'from'   => $from,
						'date'   => (int) ( $row['date'] ?? 0 ),
					);
				}
			},
			$box
		);
	}

	usort(
		$out['items'],
		function ( $a, $b ) {
			return (int) $b['date'] - (int) $a['date'];
		}
	);
	$out['items'] = array_slice( $out['items'], 0, 5 );
	update_user_meta( $user, $key, $out );
	return $out;
}

/**
 * Compares the path of two urls (relative account-card paths included).
 *
 * @param string $a Url A.
 * @param string $b Url B.
 * @return bool
 */
function riict_mail_card_same_path( $a, $b ) {
	$pa = (string) wp_parse_url( (string) $a, PHP_URL_PATH );
	$pb = (string) wp_parse_url( (string) $b, PHP_URL_PATH );
	return '' !== $pa && untrailingslashit( $pa ) === untrailingslashit( $pb );
}

/**
 * Adds "E-Mail (new Mails)" with count and clickable subjects to the account
 * card. Uses the documented rac_settings filter; no account-card file is
 * changed, and everything falls back silently if the card is not installed.
 *
 * @param array $settings Account card settings.
 * @return array
 */
function riict_mail_card_nav( $settings ) {
	if ( is_admin() || wp_doing_ajax() || ! is_user_logged_in() || ! riict_mail_enabled() ) {
		return $settings;
	}
	$url = riict_mail_page_url();
	if ( ! $url || ! isset( $settings['items'] ) || ! is_array( $settings['items'] ) ) {
		return $settings;
	}

	$data  = riict_mail_new_items();
	$group = __( 'E-Mail (new Mails)', 'riict-intranet' );
	$index = null;
	foreach ( $settings['items'] as $i => $item ) {
		if ( ! empty( $item['url'] ) && riict_mail_card_same_path( $item['url'], $url ) ) {
			$index = $i;
			break;
		}
	}

	if ( null === $index ) {
		$settings['items'][] = array(
			'label' => $group,
			'url'   => $url . '#riict-mail-new',
			'icon'  => 'mail',
			'cap'   => '',
		);
		$index = count( $settings['items'] ) - 1;
	} else {
		$settings['items'][ $index ]['label'] = $group;
		if ( empty( $settings['items'][ $index ]['icon'] ) ) {
			$settings['items'][ $index ]['icon'] = 'mail';
		}
	}

	$insert = array(
		array(
			'label' => sprintf( /* translators: %d: number of unread mails */ __( '%d new Mails', 'riict-intranet' ), (int) $data['count'] ),
			'url'   => $url . '#riict-mail-new',
			'icon'  => '',
			'cap'   => '',
		),
	);
	foreach ( (array) $data['items'] as $mail ) {
		$target = add_query_arg(
			array(
				'box'             => $mail['box'],
				'riict_mail_folder' => $mail['folder'],
				'riict_mail_uid'    => $mail['uid'],
			),
			$url
		);
		$label = $mail['subject'];
		if ( '' !== $mail['from'] ) {
			$label = $mail['from'] . ': ' . $label;
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $label, 'UTF-8' ) > 72 ) {
			$label = mb_substr( $label, 0, 69, 'UTF-8' ) . '…';
		}
		$insert[] = array(
			'label' => sprintf( /* translators: %s: subject of a new e-mail */ __( '↳ %s', 'riict-intranet' ), $label ),
			'url'   => $target,
			'icon'  => '',
			'cap'   => '',
		);
	}
	array_splice( $settings['items'], $index + 1, 0, $insert );
	return $settings;
}
add_filter( 'rac_settings', 'riict_mail_card_nav' );

/**
 * Styles for the extra account-card entries, only when the card is active.
 *
 * @return void
 */
function riict_mail_card_assets() {
	if ( ! riict_is_pro() ) {
		return;
	}
	if ( ! is_user_logged_in() || ! function_exists( 'riict_account_card_html' ) || ! riict_mail_enabled() ) {
		return;
	}
	riict_register_assets();
	wp_enqueue_style( 'riict-mail-card' );
}
add_action( 'wp_enqueue_scripts', 'riict_mail_card_assets' );
