<?php
/**
 * Editions of RIICT Intranet: Community (free) and Pro (licensed).
 *
 * A signed license key unlocks the Pro features. The key is verified
 * offline (OpenSSL/ECDSA) – no call home, no tracking. Format (same as
 * riict-license-issue.php):
 *
 *   RII2.<kid>.<base64url payload>.<base64url signature>
 *
 * Payload (JSON): { v, id, plan, seats, site, nbf, exp }
 * site = sha256 of the normalized host of the intranet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Public key of the RIICT license issuer (key id 2026-1). */
const RIICT_LICENSE_PUBLIC = "-----BEGIN PUBLIC KEY-----\nMFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAESvXOKFBccSADrVLjGZx+hIakR5sN\nDsvhqxVIT4/9gGpuj1WSTBPJyWyiR9fyKydz/zlpIp2esUcpbcXMQfAugA==\n-----END PUBLIC KEY-----";
const RIICT_LICENSE_PREFIX = 'RII2';
const RIICT_LICENSE_KID    = '2026-1';

/**
 * The public key of the issuer – shipped as file in the layout the
 * RIICT License Center expects (includes/keys/license-<kid>.pem).
 * The constant above is only the fallback.
 *
 * @return string PEM public key.
 */
function riict_license_public_key() {
	$file = RIICT_PLUGIN_DIR . 'includes/keys/' . RIICT_LICENSE_KID . '.pem';
	if ( is_readable( $file ) ) {
		$pem = file_get_contents( $file );
		if ( is_string( $pem ) && '' !== trim( $pem ) ) {
			return $pem;
		}
	}
	return RIICT_LICENSE_PUBLIC;
}

/**
 * Normalized host of a site (lowercase, no www).
 *
 * @param string $host Host.
 * @return string
 */
function riict_license_normalize_host( $host ) {
	$host = strtolower( trim( (string) $host ) );
	return preg_replace( '/^www\./', '', $host );
}

/**
 * Site hash of this installation (as issued in the key).
 *
 * @return string
 */
function riict_license_site_hash() {
	$host = function_exists( 'wp_parse_url' ) ? wp_parse_url( home_url(), PHP_URL_HOST ) : parse_url( home_url(), PHP_URL_HOST );
	return hash( 'sha256', riict_license_normalize_host( (string) $host ) );
}

/**
 * base64url decode (without padding).
 *
 * @param string $s Encoded data.
 * @return string|false
 */
function riict_license_b64d( $s ) {
	$s = strtr( (string) $s, '-_', '+/' );
	$pad = strlen( $s ) % 4;
	if ( $pad ) {
		$s .= str_repeat( '=', 4 - $pad );
	}
	return base64_decode( $s, true );
}

/**
 * Verifies a license key completely.
 *
 * @param string $key License key.
 * @return array { ok: bool, reason: string, data: array }
 */
function riict_license_check( $key ) {
	$out = array( 'ok' => false, 'reason' => '', 'data' => array() );
	$key = trim( (string) $key );
	if ( '' === $key ) {
		$out['reason'] = 'empty';
		return $out;
	}
	$parts = explode( '.', $key, 4 );
	if ( count( $parts ) !== 4 ) {
		$out['reason'] = 'invalid';
		return $out;
	}
	list( $prefix, $kid, $b64payload, $b64sig ) = $parts;
	if ( RIICT_LICENSE_PREFIX !== $prefix || RIICT_LICENSE_KID !== $kid ) {
		$out['reason'] = 'unknown_key';
		return $out;
	}
	$payload = riict_license_b64d( $b64payload );
	$sig     = riict_license_b64d( $b64sig );
	if ( false === $payload || false === $sig ) {
		$out['reason'] = 'invalid';
		return $out;
	}
	if ( 1 !== openssl_verify( $payload, $sig, riict_license_public_key(), OPENSSL_ALGO_SHA256 ) ) {
		$out['reason'] = 'invalid';
		return $out;
	}
	$data = json_decode( $payload, true );
	if ( ! is_array( $data ) || 1 !== (int) ( $data['v'] ?? 0 ) ) {
		$out['reason'] = 'invalid';
		return $out;
	}
	// 'full' is accepted as an alias for 'pro': the License Center generic
	// workflow issues Intranet keys with plan 'full' by default.
	$plan = (string) ( $data['plan'] ?? '' );
	if ( 'pro' !== $plan && 'full' !== $plan ) {
		$out['reason'] = 'wrong_plan';
		return $out;
	}
	if ( (string) ( $data['site'] ?? '' ) !== riict_license_site_hash() ) {
		$out['reason'] = 'wrong_site';
		return $out;
	}
	$now = function_exists( 'current_time' ) ? current_time( 'timestamp' ) : time();
	$nbf = ! empty( $data['nbf'] ) ? strtotime( $data['nbf'] . ' 00:00:00' ) : 0;
	if ( $nbf && $now < $nbf ) {
		$out['reason'] = 'not_yet';
		$out['data']   = $data;
		return $out;
	}
	$exp = ! empty( $data['exp'] ) ? strtotime( $data['exp'] . ' 23:59:59' ) : 0;
	if ( $exp && $now > $exp ) {
		$out['reason'] = 'expired';
		$out['data']   = $data;
		return $out;
	}
	$out['ok']   = true;
	$out['data'] = $data;
	return $out;
}

/**
 * The license status of this installation (cached per request).
 *
 * @return array
 */
function riict_license_status() {
	global $riict_license_status_cache;
	if ( null === $riict_license_status_cache ) {
		$riict_license_status_cache = riict_license_check( (string) get_option( 'riict_license_key', '' ) );
	}
	return $riict_license_status_cache;
}

/**
 * Resets the per-request cache (after a key has been changed).
 */
function riict_license_flush() {
	global $riict_license_status_cache;
	$riict_license_status_cache = null;
}

/* ==================================================================
 * REST: license status (for the RIICT License Center)
 * ================================================================== */

/**
 * Registers the status route of the license.
 */
function riict_license_rest_routes() {
	register_rest_route(
		'riict/v1',
		'/license/status',
		array(
			'methods'             => 'GET',
			'callback'            => 'riict_license_ep_status',
			'permission_callback' => '__return_true', // public: contains only activation state, no secrets
		)
	);
}
add_action( 'rest_api_init', 'riict_license_rest_routes' );

/**
 * Returns the activation state for the RIICT License Center
 * (online activation / duplicate-usage detection).
 *
 * Contains no credentials: only whether Pro is active, the seats,
 * the expiry date and the site hash of this installation.
 *
 * @return array
 */
function riict_license_ep_status() {
	$status = riict_license_status();
	return array(
		'active' => ! empty( $status['ok'] ),
		'plan'   => 'pro',
		'seats'  => isset( $status['data']['seats'] ) ? (int) $status['data']['seats'] : 0,
		'exp'    => isset( $status['data']['exp'] ) ? (string) $status['data']['exp'] : '',
		'reason' => (string) $status['reason'],
		'site'   => riict_license_site_hash(),
	);
}

/**
 * Are the Pro features unlocked on this installation?
 *
 * After the expiry date the Pro features are locked again (hard lock).
 *
 * @return bool
 */
function riict_is_pro() {
	$status = riict_license_status();
	return ! empty( $status['ok'] );
}

/**
 * Friendly upsell notice for a Pro-only feature (shortcode output).
 *
 * @param string $feature Feature name (translated).
 * @return string HTML.
 */
function riict_pro_notice( $feature ) {
	$url = apply_filters( 'riict_pro_url', 'https://rineichen.ch/produkte' );
	$text = sprintf(
		/* translators: %s: name of the feature */
		__( '%s is part of the Pro license of RIICT Intranet.', 'riict-intranet' ),
		$feature
	);
	return '<div class="riict-intranet-container riict-pro-notice">' .
		'<div class="riict-pro-notice-card">🔑 <strong>' . esc_html( $text ) . '</strong>' .
		'<p>' . esc_html__( 'With a Pro license you unlock the e-mail client, chat, batch actions and share links in the file store, and notification mails for new posts.', 'riict-intranet' ) . '</p>' .
		'<a class="riict-new-post-btn" href="' . esc_url( $url ) . '">' . esc_html__( 'Get the Pro license', 'riict-intranet' ) . '</a>' .
		'</div></div>';
}

/**
 * Status text for the license tab / the admin banner.
 *
 * @return array {text, level} level: ok, warn, error, info
 */
function riict_license_banner() {
	$status = riict_license_status();
	if ( ! empty( $status['ok'] ) ) {
		$exp = strtotime( $status['data']['exp'] . ' 23:59:59' );
		$now = function_exists( 'current_time' ) ? current_time( 'timestamp' ) : time();
		if ( $exp - $now < 14 * DAY_IN_SECONDS ) {
			return array(
				'text'  => sprintf(
					/* translators: %s: expiry date */
					__( 'The Pro license expires on %s. Please renew in time, otherwise the Pro features will be locked.', 'riict-intranet' ),
					date_i18n( get_option( 'date_format' ), $exp )
				),
				'level' => 'warn',
			);
		}
		return array(
			'text'  => sprintf(
				/* translators: 1: number of seats, 2: expiry date */
				__( 'Pro license active: %1$d seats, valid until %2$s.', 'riict-intranet' ),
				(int) $status['data']['seats'],
				date_i18n( get_option( 'date_format' ), $exp )
			),
			'level' => 'ok',
		);
	}
	if ( 'expired' === $status['reason'] ) {
		return array(
			'text'  => __( 'The Pro license has expired. The Pro features are locked – please renew the license.', 'riict-intranet' ),
			'level' => 'error',
		);
	}
	if ( 'wrong_site' === $status['reason'] ) {
		return array(
			'text'  => __( 'This license was issued for another website. The Pro features are locked.', 'riict-intranet' ),
			'level' => 'error',
		);
	}
	if ( 'unknown_key' === $status['reason'] ) {
		return array(
			'text'  => __( 'This key does not belong to RIICT Intranet (prefix or key ID mismatch). The Pro features remain locked.', 'riict-intranet' ),
			'level' => 'error',
		);
	}
	if ( 'invalid' === $status['reason'] ) {
		return array(
			'text'  => __( 'The license key is invalid (signature check failed). The Pro features remain locked.', 'riict-intranet' ),
			'level' => 'error',
		);
	}
	if ( 'wrong_plan' === $status['reason'] ) {
		return array(
			'text'  => __( 'This key was issued for a different product or plan. The Pro features remain locked.', 'riict-intranet' ),
			'level' => 'error',
		);
	}
	if ( 'not_yet' === $status['reason'] ) {
		return array(
			'text'  => sprintf(
				/* translators: %s: first valid date */
				__( 'This license key is not valid until %s.', 'riict-intranet' ),
				isset( $status['data']['nbf'] ) ? date_i18n( get_option( 'date_format' ), strtotime( $status['data']['nbf'] ) ) : ''
			),
			'level' => 'warn',
		);
	}
	return array(
		'text'  => __( 'No valid Pro license. Community edition: posts, templates, forms, file store incl. versions and preview, drawings, synchronisation and login protection (2FA).', 'riict-intranet' ),
		'level' => 'info',
	);
}

