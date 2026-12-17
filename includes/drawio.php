<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * ZEICHNUNGEN (draw.io) & DWG/DXF
 *
 *  - .drawio-Dateien öffnen sich per Klick im draw.io-Editor und
 *    werden direkt in der Dateiablage gespeichert.
 *  - "Neue Zeichnung" im Dateibrowser legt eine leere Zeichnung an.
 *  - DWG/DXF-Dateien zeigen eine Vorschau; mit "In draw.io bearbeiten"
 *    bzw. "Als .drawio ablegen" werden sie umgewandelt
 *    (Konverter: assets/js/dxf2drawio.js, DWG über LibreDWG/WebAssembly).
 *
 * Der Editor läuft im Einbettungsmodus von draw.io (embed.diagrams.net
 * oder eine eigene draw.io-Installation). Die Zeichnung wird per
 * postMessage im Browser übergeben und nicht auf den draw.io-Servern
 * gespeichert.
 * ================================================================== */

function riict_drawio_url() {
    $u = trim( (string) ( riict_get_settings()['drawio_url'] ?? '' ) );
    return $u !== '' ? $u : 'https://embed.diagrams.net/';
}

/**
 * Speichern einer Zeichnung (aus riict_folders_handle_actions aufgerufen).
 * @return array( msg, gespeicherter Dateiname )
 */
function riict_drawio_save_request() {
    // Called from riict_folders_handle_actions() after its nonce check; checked again here.
    if ( ! isset( $_POST['riict_folder_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_folder_nonce'] ) ), 'riict_folders' ) ) {
        return array( 'upload_error', '' );
    }
    $folder = riict_sanitize_folder_path( sanitize_text_field( wp_unslash( $_POST['folder'] ?? '' ) ) );
    $name   = riict_sanitize_folder_name( sanitize_text_field( wp_unslash( $_POST['drawio_name'] ?? '' ) ) );
    $mode   = ( sanitize_key( $_POST['mode'] ?? '' ) === 'overwrite' ) ? 'overwrite' : 'new';
    // Raw diagram XML: checked below to be a draw.io document and only stored as a file.
    $xml    = isset( $_POST['xml'] ) ? (string) wp_unslash( $_POST['xml'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

    if ( $folder === '' || ! riict_user_can_access_folder( $folder ) ) return array( 'no_access', '' );
    if ( $name === '' ) return array( 'empty_name', '' );
    if ( strlen( $xml ) > 25 * 1024 * 1024 ) return array( 'file_too_large', '' );
    if ( ! preg_match( '/^\s*(<\?xml[^>]*>\s*)?<(mxfile|mxGraphModel)\b/i', $xml ) ) return array( 'invalid_type', '' );

    // Immer .drawio
    $stem = preg_replace( '/\.drawio$/i', '', $name );
    $stem = preg_replace( '/\.(dwg|dxf|xml)$/i', '', $stem );
    if ( $stem === '' ) return array( 'empty_name', '' );
    $name = $stem . '.drawio';

    $dir = riict_folder_abspath( $folder );
    if ( ! $dir ) return array( 'no_access', '' );
    if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) return array( 'folder_not_found', '' );

    $dest = $dir . '/' . $name;
    if ( $mode === 'new' ) {
        $i = 1;
        while ( file_exists( $dest ) ) {
            $dest = $dir . '/' . $stem . '-' . $i . '.drawio';
            $i++;
        }
    } elseif ( is_dir( $dest ) ) {
        return array( 'upload_error', '' );
    }

    // Atomar schreiben: Sicherungen (Hardlinks) behalten die alte Fassung
    $tmp = $dest . '.tmp-' . wp_generate_password( 8, false );
    if ( ! riict_fs_put( $tmp, $xml ) ) {
        riict_fs_delete( $tmp );
        return array( 'upload_error', '' );
    }
    if ( ! riict_fs_move( $tmp, $dest ) ) {
        riict_fs_delete( $tmp );
        return array( 'upload_error', '' );
    }
    riict_fs_chmod( $dest, 0644 );
    return array( 'drawio_saved', basename( $dest ) );
}

/**
 * JavaScript für Editor und DWG/DXF-Vorschau (einmal pro Seite).
 */
function riict_drawio_assets() {
    riict_enqueue_script( 'riict-drawio' );
}

/**
 * Settings for the drawing script.
 *
 * @return array
 */
function riict_drawio_config() {
    return array(
        'url'      => riict_drawio_url(),
        'nonce'    => wp_create_nonce( 'riict_folders' ),
        'conv'     => RIICT_PLUGIN_URL . 'assets/js/dxf2drawio.js?ver=' . RIICT_VERSION,
        'ver'      => RIICT_VERSION,
        'lang'     => substr( determine_locale(), 0, 2 ),
        'libredwg' => RIICT_PLUGIN_URL . 'assets/vendor/libredwg',
    );
}
