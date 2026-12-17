<?php
/**
 * Login protection with time based one time passwords (TOTP).
 *
 * Works with every authenticator app (Google Authenticator,
 * Microsoft Authenticator, FreeOTP …). No external library:
 * the TOTP code is calculated directly.
 *
 * Flow:
 *  1. The login page checks username and password. If the employee
 *     has activated the protection, no cookie is set; instead the
 *     page asks for the current code.
 *  2. The code is verified (± 30 seconds). Optionally the device
 *     is trusted for 30 days.
 *  3. Setup: dashboard page with ?riict_2fa=setup (link in the
 *     user widget). Administrators can reset the protection in the
 *     WordPress profile of the user.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==================================================================
 * TOTP code (RFC 6238)
 * ================================================================== */

/**
 * Base32 alphabet.
 */
const RIICT_B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

/**
 * Encodes bytes as base32 (without padding).
 *
 * @param string $bytes Raw bytes.
 * @return string
 */
function riict_2fa_b32_encode( $bytes ) {
	$out    = '';
	$buffer = 0;
	$bits   = 0;
	for ( $i = 0, $n = strlen( $bytes ); $i < $n; $i++ ) {
		$buffer = ( $buffer << 8 ) | ord( $bytes[ $i ] );
		$bits  += 8;
		while ( $bits >= 5 ) {
			$bits -= 5;
			$out  .= RIICT_B32[ ( $buffer >> $bits ) & 31 ];
		}
	}
	if ( $bits > 0 ) {
		$out .= RIICT_B32[ ( $buffer << ( 5 - $bits ) ) & 31 ];
	}
	return $out;
}

/**
 * Decodes a base32 string.
 *
 * @param string $b32 Base32.
 * @return string Raw bytes ('' if invalid).
 */
function riict_2fa_b32_decode( $b32 ) {
	$b32    = strtoupper( preg_replace( '/[^A-Za-z2-7]/', '', (string) $b32 ) );
	$out    = '';
	$buffer = 0;
	$bits   = 0;
	for ( $i = 0, $n = strlen( $b32 ); $i < $n; $i++ ) {
		$pos = strpos( RIICT_B32, $b32[ $i ] );
		if ( false === $pos ) {
			return '';
		}
		$buffer = ( $buffer << 5 ) | $pos;
		$bits  += 5;
		if ( $bits >= 8 ) {
			$bits -= 8;
			$out .= chr( ( $buffer >> $bits ) & 255 );
		}
	}
	return $out;
}

/**
 * New random secret (base32, 20 bytes entropy).
 *
 * @return string
 */
function riict_2fa_new_secret() {
	return riict_2fa_b32_encode( random_bytes( 20 ) );
}

/**
 * TOTP code for a counter.
 *
 * @param string $secret   Base32 secret.
 * @param int    $counter  Time step.
 * @return string 6 digits.
 */
function riict_2fa_code( $secret, $counter ) {
	$key = riict_2fa_b32_decode( $secret );
	if ( '' === $key ) {
		return '';
	}
	$mac  = hash_hmac( 'sha1', pack( 'J', (int) $counter ), $key, true );
	$off  = ord( substr( $mac, -1 ) ) & 0x0F;
	$part = substr( $mac, $off, 4 );
	$val  = unpack( 'N', $part )[1] & 0x7FFFFFFF;
	return str_pad( (string) ( $val % 1000000 ), 6, '0', STR_PAD_LEFT );
}

/**
 * Verifies a code (current time, ± 1 step).
 *
 * @param string $secret Base32 secret.
 * @param string $code   Entered code.
 * @return bool
 */
function riict_2fa_verify( $secret, $code ) {
	$code = preg_replace( '/\D/', '', (string) $code );
	if ( strlen( $code ) !== 6 ) {
		return false;
	}
	$step = (int) floor( time() / 30 );
	foreach ( array( $step - 1, $step, $step + 1 ) as $counter ) {
		if ( hash_equals( riict_2fa_code( $secret, $counter ), $code ) ) {
			return true;
		}
	}
	return false;
}

/* ==================================================================
 * Storage
 * ================================================================== */

/**
 * The 2FA data of a user.
 *
 * @param int $user_id User.
 * @return array {enabled: bool, secret: string}
 */
function riict_2fa_data( $user_id ) {
	$d = get_user_meta( (int) $user_id, '_riict_2fa', true );
	if ( ! is_array( $d ) ) {
		$d = array();
	}
	$secret = isset( $d['secret'] ) ? (string) $d['secret'] : '';
	if ( '' !== $secret && function_exists( 'riict_mail_decrypt' ) ) {
		$plain = riict_mail_decrypt( $secret );
		if ( is_string( $plain ) && '' !== $plain ) {
			$secret = $plain;
		}
	}
	return array(
		'enabled' => ! empty( $d['enabled'] ),
		'secret'  => $secret,
	);
}

/**
 * Saves the 2FA data of a user (secret encrypted).
 *
 * @param int    $user_id User.
 * @param string $secret  Base32 secret ('' = remove).
 * @param bool   $enabled Activated.
 */
function riict_2fa_save( $user_id, $secret, $enabled ) {
	if ( '' === $secret ) {
		delete_user_meta( (int) $user_id, '_riict_2fa' );
		return;
	}
	$store = $secret;
	if ( function_exists( 'riict_mail_encrypt' ) ) {
		$enc = riict_mail_encrypt( $secret );
		if ( is_string( $enc ) && '' !== $enc ) {
			$store = $enc;
		}
	}
	update_user_meta( (int) $user_id, '_riict_2fa', array( 'secret' => $store, 'enabled' => $enabled ? 1 : 0 ) );
}

/**
 * Whether the user has activated the login protection.
 *
 * @param int $user_id User.
 * @return bool
 */
function riict_2fa_user_enabled( $user_id ) {
	$d = riict_2fa_data( $user_id );
	return $d['enabled'] && '' !== $d['secret'];
}

/**
 * Removes the protection (for lockouts, e.g. from the WordPress profile).
 *
 * @param int $user_id User.
 */
function riict_2fa_reset( $user_id ) {
	delete_user_meta( (int) $user_id, '_riict_2fa' );
	delete_user_meta( (int) $user_id, '_riict_2fa_trust' );
}

/* ==================================================================
 * Trusted devices
 * ================================================================== */

/**
 * Cookie name for trusted devices.
 *
 * @param int $user_id User.
 * @return string
 */
function riict_2fa_cookie_name( $user_id ) {
	return 'riict_2fa_trust_' . (int) $user_id;
}

/**
 * Is this browser a trusted device of the user?
 *
 * @param int $user_id User.
 * @return bool
 */
function riict_2fa_trusted_device_active( $user_id ) {
	$name = riict_2fa_cookie_name( $user_id );
	if ( ! isset( $_COOKIE[ $name ] ) || ! is_scalar( $_COOKIE[ $name ] ) ) {
		return false;
	}
	$token = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );
	$hash  = hash( 'sha256', $token . wp_salt( 'auth' ) );
	$list  = get_user_meta( (int) $user_id, '_riict_2fa_trust', true );
	return is_array( $list ) && in_array( $hash, $list, true );
}

/**
 * Marks the current browser as a trusted device (30 days).
 *
 * @param int $user_id User.
 */
function riict_2fa_trust_device( $user_id ) {
	$token = wp_generate_password( 40, false );
	$hash  = hash( 'sha256', $token . wp_salt( 'auth' ) );
	$list  = get_user_meta( (int) $user_id, '_riict_2fa_trust', true );
	$list  = is_array( $list ) ? $list : array();
	$list[] = $hash;
	// max. 5 devices
	$list  = array_slice( $list, -5 );
	update_user_meta( (int) $user_id, '_riict_2fa_trust', $list );
	$name  = riict_2fa_cookie_name( $user_id );
	setcookie( $name, $token, time() + 30 * DAY_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
}

/**
 * Number of trusted devices of the user.
 *
 * @param int $user_id User.
 * @return int
 */
function riict_2fa_trusted_count( $user_id ) {
	$list = get_user_meta( (int) $user_id, '_riict_2fa_trust', true );
	return is_array( $list ) ? count( $list ) : 0;
}

/* ==================================================================
 * Login: second step (the code)
 * ================================================================== */

/**
 * Handles the code input of the second login step.
 */
function riict_2fa_process_login() {
	if ( ! isset( $_POST['riict_login_action'], $_POST['riict_2fa_user'] ) || is_user_logged_in() ) {
		return;
	}
	if ( 'login2fa' !== sanitize_key( wp_unslash( $_POST['riict_login_action'] ) ) ) {
		return;
	}
	$user_id = absint( wp_unslash( $_POST['riict_2fa_user'] ) );
	$nonce    = isset( $_POST['riict_2fa_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['riict_2fa_nonce'] ) ) : '';
	$back     = add_query_arg( 'riict_login', '2fa', riict_login_page_url() );

	if ( ! $user_id || ! wp_verify_nonce( $nonce, 'riict_2fa_' . $user_id ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	if ( ! riict_2fa_user_enabled( $user_id ) ) {
		wp_safe_redirect( $back );
		exit;
	}

	$code = isset( $_POST['riict_2fa_code'] ) ? sanitize_text_field( wp_unslash( $_POST['riict_2fa_code'] ) ) : '';
	$d    = riict_2fa_data( $user_id );
	if ( '' === $code || ! riict_2fa_verify( $d['secret'], $code ) ) {
		wp_safe_redirect( add_query_arg( 'riict_login', '2facode', $back ) );
		exit;
	}

	if ( ! empty( $_POST['riict_2fa_trust'] ) ) {
		riict_2fa_trust_device( $user_id );
	}

	$remember = ! empty( $_POST['riict_2fa_remember'] );
	wp_set_auth_cookie( $user_id, $remember );
	wp_set_current_user( $user_id );
	do_action( 'wp_login', get_userdata( $user_id )->user_login, get_userdata( $user_id ) );

	$redir = ! empty( $_POST['riict_2fa_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['riict_2fa_redirect'] ) ) : riict_dashboard_url();
	wp_safe_redirect( wp_validate_redirect( $redir, riict_dashboard_url() ) );
	exit;
}
add_action( 'template_redirect', 'riict_2fa_process_login', 0 );

/**
 * Form of the second login step (called by the login shortcode).
 *
 * @return string HTML.
 */
function riict_2fa_login_form_html() {
	$state = $GLOBALS['riict_login_2fa'] ?? null;
	if ( ! is_array( $state ) || empty( $state['user'] ) ) {
		return '';
	}
	$user_id = (int) $state['user'];
	$user    = get_userdata( $user_id );
	if ( ! $user ) {
		return '';
	}
	$error = '';
	if ( riict_has_query( 'riict_login' ) && '2facode' === riict_query_key( 'riict_login' ) ) {
		$error = __( 'The code is not valid. Please try again.', 'riict-intranet' );
	}
	ob_start();
	?>
	<div class="riict-login-container">
		<div class="riict-login-card">
			<div class="riict-login-icon">🔐</div>
			<h2><?php esc_html_e( 'Login protection', 'riict-intranet' ); ?></h2>
			<p><?php esc_html_e( 'Please enter the current code of your authenticator app.', 'riict-intranet' ); ?></p>
			<?php if ( $error ) : ?><div class="riict-login-error"><?php echo esc_html( $error ); ?></div><?php endif; ?>
			<form method="post">
				<input type="hidden" name="riict_login_action" value="login2fa">
				<input type="hidden" name="riict_2fa_user" value="<?php echo esc_attr( $user_id ); ?>">
				<input type="hidden" name="riict_2fa_nonce" value="<?php echo esc_attr( wp_create_nonce( 'riict_2fa_' . $user_id ) ); ?>">
				<input type="hidden" name="riict_2fa_remember" value="<?php echo esc_attr( ! empty( $state['remember'] ) ? '1' : '' ); ?>">
				<input type="hidden" name="riict_2fa_redirect" value="<?php echo esc_attr( (string) $state['redirect'] ); ?>">
				<label for="riict_2fa_code"><?php esc_html_e( 'Code', 'riict-intranet' ); ?></label>
				<input type="text" name="riict_2fa_code" id="riict_2fa_code" inputmode="numeric" autocomplete="one-time-code"
					placeholder="••••••" autofocus required>
				<label class="riict-login-check">
					<input type="checkbox" name="riict_2fa_trust" value="1">
					<?php esc_html_e( 'Trust this device for 30 days', 'riict-intranet' ); ?>
				</label>
				<button type="submit" class="riict-login-btn"><?php esc_html_e( 'Log in', 'riict-intranet' ); ?></button>
				<a href="<?php echo esc_url( wp_logout_url( riict_login_page_url() ) ); ?>" class="riict-login-btn riict-login-btn-secondary"><?php esc_html_e( 'Cancel', 'riict-intranet' ); ?></a>
			</form>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/* ==================================================================
 * Setup on the dashboard page (?riict_2fa=setup)
 * ================================================================== */

/**
 * Handles the setup actions (enable, disable, forget devices).
 */
function riict_2fa_process_setup() {
	if ( ! is_user_logged_in() || ! isset( $_POST['riict_2fa_setup'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_2fa_setup'] ) ), 'riict_2fa_setup' ) ) {
		return;
	}
	$action = sanitize_key( wp_unslash( $_POST['riict_2fa_setup'] ) );
	$user   = get_current_user_id();
	$back   = add_query_arg( 'riict_2fa', 'setup', riict_dashboard_url() );

	if ( 'enable' === $action ) {
		$d = riict_2fa_data( $user );
		if ( '' === $d['secret'] ) {
			wp_safe_redirect( add_query_arg( 'riict_2fa_msg', 'nosecret', $back ) );
			exit;
		}
		$c1 = isset( $_POST['riict_2fa_code1'] ) ? sanitize_text_field( wp_unslash( $_POST['riict_2fa_code1'] ) ) : '';
		$c2 = isset( $_POST['riict_2fa_code2'] ) ? sanitize_text_field( wp_unslash( $_POST['riict_2fa_code2'] ) ) : '';
		if ( riict_2fa_verify( $d['secret'], $c1 ) && riict_2fa_verify( $d['secret'], $c2 ) ) {
			riict_2fa_save( $user, $d['secret'], true );
			wp_safe_redirect( add_query_arg( 'riict_2fa_msg', 'on', $back ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'riict_2fa_msg', 'code', $back ) );
		exit;
	}

	if ( 'disable' === $action ) {
		riict_2fa_reset( $user );
		wp_safe_redirect( add_query_arg( 'riict_2fa_msg', 'off', $back ) );
		exit;
	}

	if ( 'forget' === $action ) {
		delete_user_meta( $user, '_riict_2fa_trust' );
		wp_safe_redirect( add_query_arg( 'riict_2fa_msg', 'forgot', $back ) );
		exit;
	}
}
add_action( 'template_redirect', 'riict_2fa_process_setup', 0 );

/**
 * Setup card for the current user (dashboard page, ?riict_2fa=setup).
 *
 * @return string HTML ('' if not asked for).
 */
function riict_2fa_setup_card() {
	if ( ! is_user_logged_in() || ! riict_has_query( 'riict_2fa' ) ) {
		return '';
	}
	$user = get_current_user_id();
	$d     = riict_2fa_data( $user );

	// No secret yet: generate one for the setup.
	if ( '' === $d['secret'] ) {
		$secret = riict_2fa_new_secret();
		riict_2fa_save( $user, $secret, false );
		$d['secret'] = $secret;
	}

	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$uri  = 'otpauth://totp/' . rawurlencode( get_bloginfo( 'name' ) . ':' . wp_get_current_user()->user_login ) .
		'?secret=' . $d['secret'] . '&issuer=' . rawurlencode( get_bloginfo( 'name' ) ) . '&period=30';
	if ( $host ) {
		$uri .= '&image=' . rawurlencode( home_url( '/favicon.ico' ) );
	}

	$msg = '';
	if ( riict_has_query( 'riict_2fa_msg' ) ) {
		$map = array(
			'on'     => __( 'The login protection is active now.', 'riict-intranet' ),
			'off'    => __( 'The login protection has been switched off.', 'riict-intranet' ),
			'code'   => __( 'At least one code was not valid. Please try again.', 'riict-intranet' ),
			'forgot' => __( 'All trusted devices have been forgotten.', 'riict-intranet' ),
		);
		$k    = riict_query_key( 'riict_2fa_msg' );
		$msg  = $map[ $k ] ?? '';
	}

	ob_start();
	?>
	<div class="riict-intranet-container riict-2fa-card">
		<h2><?php esc_html_e( '🔐 Login protection (2FA)', 'riict-intranet' ); ?></h2>
		<?php if ( $msg ) : ?><div class="riict-notice-success"><?php echo esc_html( $msg ); ?></div><?php endif; ?>

		<?php if ( $d['enabled'] ) : ?>
			<p><?php esc_html_e( 'The protection is active: besides your password, a code from your authenticator app is asked on every login (trusted devices: 30 days).', 'riict-intranet' ); ?></p>
			<form method="post">
				<?php wp_nonce_field( 'riict_2fa_setup', 'riict_2fa_setup' ); ?>
				<input type="hidden" name="riict_2fa_setup" value="disable">
				<button type="submit" class="riict-btn-secondary"><?php esc_html_e( 'Switch off the protection', 'riict-intranet' ); ?></button>
			</form>
			<form method="post" style="margin-top:10px;">
				<?php wp_nonce_field( 'riict_2fa_setup', 'riict_2fa_setup' ); ?>
				<input type="hidden" name="riict_2fa_setup" value="forget">
				<button type="submit" class="riict-btn-secondary"><?php esc_html_e( 'Forget all trusted devices', 'riict-intranet' ); ?></button>
			</form>
		<?php else : ?>
			<p><?php esc_html_e( 'Scan the following data with an authenticator app (e.g. Google Authenticator) or enter the code manually. Then enter two current codes to switch the protection on.', 'riict-intranet' ); ?></p>
			<p class="riict-2fa-secret"><?php echo esc_html( chunk_split( $d['secret'], 4, ' ' ) ); ?></p>
			<p class="riict-2fa-link"><a href="<?php echo esc_url( $uri ); ?>"><?php esc_html_e( 'Open on this device', 'riict-intranet' ); ?></a></p>
			<form method="post">
				<?php wp_nonce_field( 'riict_2fa_setup', 'riict_2fa_setup' ); ?>
				<input type="hidden" name="riict_2fa_setup" value="enable">
				<label for="riict_2fa_code1"><?php esc_html_e( 'Code 1', 'riict-intranet' ); ?></label>
				<input type="text" name="riict_2fa_code1" id="riict_2fa_code1" inputmode="numeric" autocomplete="one-time-code" placeholder="••••••" required>
				<label for="riict_2fa_code2"><?php esc_html_e( 'Code 2 (a little later)', 'riict-intranet' ); ?></label>
				<input type="text" name="riict_2fa_code2" id="riict_2fa_code2" inputmode="numeric" autocomplete="one-time-code" placeholder="••••••" required>
				<button type="submit" class="riict-new-post-btn"><?php esc_html_e( 'Switch on the protection', 'riict-intranet' ); ?></button>
			</form>
		<?php endif; ?>

		<p class="description"><?php esc_html_e( 'If you lose your device, an administrator can switch the protection off in your WordPress profile.', 'riict-intranet' ); ?></p>
		<?php if ( $d['enabled'] && riict_2fa_trusted_count( $user ) ) : ?>
			<p class="description"><?php echo esc_html( sprintf( /* translators: %d: number of devices */ _n( 'Trusted devices: %d.', 'Trusted devices: %d.', riict_2fa_trusted_count( $user ), 'riict-intranet' ), riict_2fa_trusted_count( $user ) ) ); ?></p>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/* ==================================================================
 * WordPress profile: reset for lockouts
 * ================================================================== */

/**
 * Shows the reset checkbox in the profile of a user.
 *
 * @param WP_User $user User.
 */
function riict_2fa_profile_field( $user ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$on = riict_2fa_user_enabled( $user->ID );
	?>
	<table class="form-table">
		<tr>
			<th><?php esc_html_e( 'RIICT login protection', 'riict-intranet' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="riict_2fa_reset" value="1" <?php disabled( ! $on ); ?>>
					<?php esc_html_e( 'Switch off (reset for lockout)', 'riict-intranet' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'The employee has to set up the authenticator app again.', 'riict-intranet' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', 'riict_2fa_profile_field' );
add_action( 'edit_user_profile', 'riict_2fa_profile_field' );

/**
 * Saves the profile reset.
 *
 * @param int $user_id User.
 */
function riict_2fa_profile_save( $user_id ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( empty( $_POST['riict_2fa_reset'] ) ) {
		return;
	}
	// The nonce of the profile form has already been checked by WordPress.
	riict_2fa_reset( (int) $user_id );
}
add_action( 'personal_options_update', 'riict_2fa_profile_save' );
add_action( 'edit_user_profile_update', 'riict_2fa_profile_save' );
