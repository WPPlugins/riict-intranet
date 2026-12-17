<?php
/**
 * Read-only request parameters.
 *
 * These helpers read query-string parameters that only control what is
 * displayed (current tab, folder, filters, status messages after a
 * redirect). They never change data, so no nonce is involved; every
 * action that changes data verifies its own nonce.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Whether a query parameter is present.
 *
 * @param string $key Parameter name.
 * @return bool
 */
function riict_has_query( $key ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter.
    return isset( $_GET[ $key ] );
}

/**
 * Query parameter as a key (lowercase letters, digits, dashes, underscores).
 *
 * @param string $key     Parameter name.
 * @param string $default Default value.
 * @return string
 */
function riict_query_key( $key, $default = '' ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter.
    if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
        return $default;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter.
    return sanitize_key( wp_unslash( $_GET[ $key ] ) );
}

/**
 * Query parameter as plain text.
 *
 * @param string $key     Parameter name.
 * @param string $default Default value.
 * @return string
 */
function riict_query_text( $key, $default = '' ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter.
    if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
        return $default;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter.
    return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
}

/**
 * Query parameter as a non-negative integer.
 *
 * @param string $key     Parameter name.
 * @param int    $default Default value.
 * @return int
 */
function riict_query_int( $key, $default = 0 ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter.
    if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
        return $default;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter.
    return absint( wp_unslash( $_GET[ $key ] ) );
}

/**
 * Query parameter as a relative folder path of the file store.
 *
 * @param string $key Parameter name.
 * @return string
 */
function riict_query_path( $key ) {
    return riict_sanitize_folder_path( riict_query_text( $key ) );
}

/**
 * Query parameter holding a URL-encoded path of the file store (download links).
 *
 * @param string $key Parameter name.
 * @return string
 */
function riict_query_encoded_path( $key ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- download link; access is checked for every file.
    if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
        return '';
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- download link (access is checked for every file); decoded first, then sanitized.
    return riict_sanitize_folder_path( sanitize_text_field( rawurldecode( wp_unslash( $_GET[ $key ] ) ) ) );
}

/**
 * All scalar query parameters as plain text (used to pass them on to the
 * custom login page).
 *
 * @return array
 */
function riict_query_all() {
    $out = array();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- parameters are only passed on in a redirect URL.
    foreach ( array_keys( $_GET ) as $key ) {
        $key = sanitize_key( $key );
        if ( '' !== $key && riict_has_query( $key ) ) {
            $out[ $key ] = riict_query_text( $key );
        }
    }
    return $out;
}
