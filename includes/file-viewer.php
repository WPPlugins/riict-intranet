<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * DATEIVORSCHAU IM DATEIBROWSER
 *
 * Ein Klick auf eine Datei öffnet sie in einem Vorschaufenster statt
 * sie herunterzuladen:
 *
 *   Bilder (jpg, png, gif, webp, bmp)  → direkt, mit Blättern
 *   PDF, Text                          → Browser
 *   Word (docx)                        → docx-preview
 *   Excel / Tabellen (xlsx, xls, ods, csv) → office-lite.js
 *   PowerPoint (pptx)                  → office-lite.js
 *   LibreOffice-Text (odt)             → eigener Leser (JSZip)
 *   doc, ppt, odp, rtf                 → nur mit LibreOffice auf dem Server
 *
 * Ist LibreOffice auf dem Server installiert, werden ALLE Office-
 * Dokumente serverseitig in ein PDF umgewandelt (beste Darstellung)
 * und zwischengespeichert. Tabellen bleiben als Tabelle.
 *
 * Alle Programmbibliotheken liegen im Plugin (assets/vendor, eigener
 * Leser assets/js/office-lite.js). Die Dateien selbst verlassen das Intranet
 * nie – sie werden über den geschützten Download (mit Rechteprüfung)
 * gelesen und im Browser dargestellt.
 * ================================================================== */


/* ==================================================================
 * 1. TYPEN
 * ================================================================== */

function riict_viewer_enabled() {
    return ! empty( riict_get_settings()['viewer'] );
}

function riict_viewer_type( $name ) {
    $ext = strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );
    $map = array(
        'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image', 'webp' => 'image', 'bmp' => 'image',
        'pdf' => 'pdf',
        'txt' => 'text',
        'csv' => 'sheet', 'xls' => 'sheet', 'xlsx' => 'sheet', 'ods' => 'sheet',
        'docx' => 'docx',
        'pptx' => 'pptx',
        'odt'  => 'odt',
        'doc'  => 'office', 'ppt' => 'office', 'odp' => 'office', 'rtf' => 'office',
        'drawio' => 'drawio',
        'dxf'  => 'cad', 'dwg' => 'cad',
    );
    return $map[ $ext ] ?? '';
}

/**
 * Formate, die (falls vorhanden) mit LibreOffice in PDF gewandelt werden.
 */
function riict_viewer_lo_extensions() {
    return array( 'doc', 'docx', 'odt', 'rtf', 'ppt', 'pptx', 'odp' );
}


/* ==================================================================
 * 2. LIBREOFFICE (optional)
 * ================================================================== */

function riict_viewer_can_exec() {
    if ( ! function_exists( 'exec' ) ) return false;
    $disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
    return ! in_array( 'exec', $disabled, true );
}

/**
 * Pfad zu soffice oder '' wenn nicht verfügbar.
 */
function riict_viewer_soffice() {
    static $bin = null;
    if ( $bin !== null ) return $bin;
    $bin = '';
    if ( ! riict_viewer_can_exec() ) return $bin;

    $custom = trim( (string) ( riict_get_settings()['soffice_path'] ?? '' ) );
    if ( $custom !== '' ) {
        // Eigener Pfad: auch akzeptieren, wenn open_basedir die Prüfung verhindert
        $bin = $custom;
        return $bin;
    }

    $cands = array(
        '/usr/bin/soffice', '/usr/bin/libreoffice', '/usr/local/bin/soffice', '/usr/local/bin/libreoffice',
        '/usr/lib/libreoffice/program/soffice', '/opt/libreoffice/program/soffice', '/snap/bin/libreoffice',
    );
    foreach ( (array) @glob( '/opt/libreoffice*/program/soffice' ) as $g ) {
        if ( $g ) $cands[] = $g;
    }
    foreach ( $cands as $c ) {
        if ( @is_executable( $c ) ) {
            $bin = $c;
            break;
        }
    }
    return $bin;
}

/**
 * Statuszeile für die Einstellungen.
 */
function riict_viewer_status_text() {
    if ( ! riict_viewer_can_exec() ) {
        return __( 'LibreOffice: not usable (the PHP function exec is disabled on this server). doc, ppt, odp and rtf are only offered for download.', 'riict-intranet' );
    }
    $bin = riict_viewer_soffice();
    if ( $bin === '' ) {
        return __( 'LibreOffice: not found. doc, ppt, odp and rtf are only offered for download (install e.g. with “apt install libreoffice-core libreoffice-writer libreoffice-calc libreoffice-impress”).', 'riict-intranet' );
    }
    $err = get_option( 'riict_viewer_last_error' );
    $txt = ( __( 'LibreOffice:', 'riict-intranet' ) . ' ' ) . $bin . ( ' ' . __( '– office documents are converted to PDF for the preview.', 'riict-intranet' ) );
    if ( is_array( $err ) && ! empty( $err['time'] ) && $err['time'] > time() - DAY_IN_SECONDS ) {
        $txt .= ( ' ' . __( 'Last error (', 'riict-intranet' ) ) . wp_date( 'd.m. H:i', $err['time'] ) . '): ' . ( $err['out'] !== '' ? $err['out'] : ( __( 'Code', 'riict-intranet' ) . ' ' ) . $err['code'] );
    }
    return $txt;
}

function riict_viewer_cache_dir() {
    $up  = wp_upload_dir();
    $dir = $up['basedir'] . '/riict-vorschau';
    if ( ! is_dir( $dir ) ) {
        wp_mkdir_p( $dir );
    }
    if ( ! file_exists( $dir . '/.htaccess' ) ) {
        riict_fs_put( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n" );
        riict_fs_put( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
    }
    return $dir;
}

/**
 * Office-Datei in PDF umwandeln (zwischengespeichert).
 * @return string|false Pfad zum PDF
 */
function riict_viewer_convert_pdf( $src ) {
    $bin = riict_viewer_soffice();
    if ( ! $bin || ! is_file( $src ) ) return false;
    if ( filesize( $src ) > (int) apply_filters( 'riict_viewer_max_convert', 50 * 1024 * 1024 ) ) return false;

    $cache = riict_viewer_cache_dir();
    $key   = sha1( $src . '|' . filesize( $src ) . '|' . filemtime( $src ) );
    $pdf   = $cache . '/' . $key . '.pdf';
    $fail  = $cache . '/' . $key . '.fail';

    if ( is_file( $pdf ) ) {
        riict_fs_touch( $pdf );
        return $pdf;
    }
    if ( is_file( $fail ) && filemtime( $fail ) > time() - HOUR_IN_SECONDS ) return false;

    // LibreOffice darf nicht parallel mit demselben Profil laufen
    $lock = $cache . '/.lock-dir';
    if ( ! riict_fs_lock( $lock ) ) {
        return false;
    }

    if ( is_file( $pdf ) ) {
        riict_fs_unlock( $lock );
        return $pdf;
    }

    if ( function_exists( 'set_time_limit' ) ) set_time_limit( 180 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running background job.

    $work = $cache . '/tmp-' . wp_generate_password( 10, false );
    wp_mkdir_p( $work );
    $ext  = strtolower( pathinfo( $src, PATHINFO_EXTENSION ) );
    $in   = $work . '/dokument.' . preg_replace( '/[^a-z0-9]/', '', $ext );
    $ok   = false;

    if ( @copy( $src, $in ) ) {
        $profile = $cache . '/lo-profile';
        wp_mkdir_p( $profile );
        $timeout = @is_executable( '/usr/bin/timeout' ) ? '/usr/bin/timeout 120 ' : '';
        $cmd = 'HOME=' . escapeshellarg( $work ) . ' ' . $timeout . escapeshellarg( $bin )
             . ' --headless --norestore --nolockcheck --nodefault --nofirststartwizard'
             . ' ' . escapeshellarg( '-env:UserInstallation=file://' . str_replace( ' ', '%20', $profile ) )
             . ' --convert-to pdf --outdir ' . escapeshellarg( $work ) . ' ' . escapeshellarg( $in ) . ' 2>&1';
        $out  = array();
        $code = 0;
        @exec( $cmd, $out, $code );

        $res = $work . '/dokument.pdf';
        $ok  = is_file( $res ) && filesize( $res ) > 0 && riict_fs_move( $res, $pdf );
        if ( ! $ok ) {
            update_option( 'riict_viewer_last_error', array( 'time' => time(), 'code' => $code, 'out' => implode( "\n", array_slice( $out, -5 ) ) ), false );
        }
    }

    riict_delete_directory( $work );
    if ( ! $ok ) riict_fs_touch( $fail );
    riict_fs_unlock( $lock );

    return $ok ? $pdf : false;
}

/**
 * Wird vom Download-Handler aufgerufen (Rechte sind dort bereits geprüft).
 */
function riict_viewer_serve_pdf( $file ) {
    $ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
    // Papierkorb-Namen haben die Endung trotzdem am Schluss
    $pdf = in_array( $ext, riict_viewer_lo_extensions(), true ) ? riict_viewer_convert_pdf( $file ) : false;

    if ( ! $pdf ) {
        status_header( 415 );
        nocache_headers();
        header( 'Content-Type: text/plain; charset=utf-8' );
        echo esc_html__( 'Preview not possible.', 'riict-intranet' );
        exit;
    }

    while ( ob_get_level() ) {
        @ob_end_clean();
    }
    nocache_headers();
    header( 'Content-Type: application/pdf' );
    header( 'Content-Length: ' . filesize( $pdf ) );
    header( 'Content-Disposition: inline; filename="vorschau.pdf"' );
    header( 'X-Content-Type-Options: nosniff' );
    riict_fs_stream( $pdf );
    exit;
}

/**
 * Alte Vorschau-PDFs aufräumen (läuft mit der nächtlichen Sicherung).
 */
function riict_viewer_prune_cache() {
    $up  = wp_upload_dir();
    $dir = $up['basedir'] . '/riict-vorschau';
    if ( ! is_dir( $dir ) ) return;
    $limit = time() - 30 * DAY_IN_SECONDS;
    foreach ( (array) glob( $dir . '/*.{pdf,fail}', GLOB_BRACE ) as $f ) {
        if ( $f && filemtime( $f ) < $limit ) riict_fs_delete( $f );
    }
    foreach ( (array) glob( $dir . '/tmp-*', GLOB_ONLYDIR ) as $d ) {
        if ( $d && filemtime( $d ) < time() - HOUR_IN_SECONDS ) riict_delete_directory( $d );
    }
}
add_action( 'riict_daily_snapshot', 'riict_viewer_prune_cache', 20 );


/* ==================================================================
 * 3. LINK-ATTRIBUTE FÜR DEN DATEIBROWSER
 * ================================================================== */

/**
 * data-Attribute für einen Datei-Link. Leer = keine Vorschau, der
 * Link lädt wie bisher herunter.
 *
 * @param string $rel  relativer Pfad (Live-Ablage)
 * @param string $name angezeigter Dateiname (bestimmt den Typ)
 * @param string $ver  Version/Papierkorb (optional)
 */
function riict_viewer_attrs( $rel, $name, $ver = '' ) {
    $out = '';
    foreach ( riict_viewer_attr_list( $rel, $name, $ver ) as $k => $v ) {
        $out .= ' ' . $k . '="' . esc_attr( $v ) . '"';
    }
    return $out;
}

/**
 * Prints the attributes returned by riict_viewer_attr_list().
 *
 * @param array $attrs Attribute => value.
 */
function riict_viewer_attrs_e( $attrs ) {
    foreach ( (array) $attrs as $k => $v ) {
        echo ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
    }
}

/**
 * Viewer data attributes as an array (empty = no preview).
 */
function riict_viewer_attr_list( $rel, $name, $ver = '' ) {
    if ( ! riict_viewer_enabled() ) return array();
    $type = riict_viewer_type( $name );
    if ( $type === '' ) return array();

    $src = riict_folder_download_url( $rel );
    if ( $ver !== '' ) $src = add_query_arg( 'riict_ver', $ver, $src );

    $ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
    $pdf = ( in_array( $ext, riict_viewer_lo_extensions(), true ) && riict_viewer_soffice() !== '' )
        ? add_query_arg( 'riict_preview', 'pdf', $src )
        : '';
    $office = ( $ver === '' && function_exists( 'riict_office_open_url' ) ) ? riict_office_open_url( $rel ) : '';

    $out = array(
        'data-riict-view' => $type,
        'data-src'        => esc_url_raw( $src ),
        'data-name'       => $name,
    );
    if ( $pdf )    $out['data-pdf'] = esc_url_raw( $pdf );
    if ( $type === 'drawio' || $type === 'cad' ) {
        // Zielordner und Schreibrecht für Editor / Umwandlung
        $folder = dirname( riict_sanitize_folder_path( $rel ) );
        $folder = ( $folder === '.' ) ? '' : $folder;
        $out['data-folder'] = $folder;
        if ( $ver === '' && $folder !== '' && riict_user_can_access_folder( $folder ) ) {
            $out['data-write'] = '1';
        }
    }
    if ( $office ) $out['data-office'] = $office;
    return $out;
}


/* ==================================================================
 * 4. VORSCHAUFENSTER (JavaScript)
 * ================================================================== */

function riict_viewer_assets() {
    if ( ! riict_viewer_enabled() ) return;
    riict_enqueue_script( 'riict-viewer' );
    if ( function_exists( 'riict_drawio_assets' ) ) riict_drawio_assets();
}

/**
 * Library URLs for the preview. All libraries are bundled with the plugin
 * (see readme.txt, "Bundled libraries").
 *
 * @return array
 */
function riict_viewer_libs() {
    return array(
        'docx'   => RIICT_PLUGIN_URL . 'assets/vendor/office/docx-preview.js?ver=' . RIICT_VERSION,
        'jszip'  => RIICT_PLUGIN_URL . 'assets/vendor/office/jszip.js?ver=' . RIICT_VERSION,
        'office' => RIICT_PLUGIN_URL . 'assets/js/office-lite.js?ver=' . RIICT_VERSION,
    );
}
