<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * SYNCHRONISATION ZWISCHEN ZWEI INTRANET-SEITEN (Zwei-Wege)
 *
 * Zwei WordPress-Installationen auf verschiedenen Servern halten
 * dasselbe Intranet aktuell:
 *
 *   - Dokumente, News, Formular-Antworten (inkl. Kategorien, Art,
 *     Abteilung, Sichtbarkeit, angehängter Datei und Beitragsbild)
 *   - Abteilungen und Arten
 *   - Abteilungs-Zuordnung der Benutzer (optional, Zuordnung über
 *     die E-Mail-Adresse – Benutzerkonten selbst werden NICHT
 *     angelegt, die kommen aus LDAP)
 *   - die komplette Dateiablage (gemeinsam, Abteilungen,
 *     persönliche Ablagen, Formulare)
 *
 * Prinzip: Jede Seite HOLT die Änderungen der anderen ab ("Pull").
 * Die Schnittstelle ist nur lesend; keine Seite kann bei der anderen
 * direkt etwas schreiben. Alle Anfragen sind mit einem gemeinsamen
 * Schlüssel signiert (HMAC-SHA256, Zeitstempel, Einmal-Nonce).
 *
 * Konflikte:
 *   - Beiträge: die zuletzt geänderte Fassung gewinnt.
 *   - Dateien: wurde dieselbe Datei auf beiden Seiten geändert,
 *     gewinnt die neuere; die andere bleibt als
 *     "name-konflikt-{seite}-{datum}.ext" erhalten.
 *   - Geändert schlägt gelöscht.
 *   - Gelöschte Dateien landen auch auf der Partnerseite im
 *     Papierkorb (sofern "Vorherige Versionen" aktiv ist).
 * ================================================================== */

define( 'RIICT_SYNC_NS', 'riict-sync/v1' );


/* ==================================================================
 * 1. EINSTELLUNGEN & HELPER
 * ================================================================== */

function riict_sync_opts() {
    $o = get_option( 'riict_sync', array() );
    return wp_parse_args( is_array( $o ) ? $o : array(), array(
        'enabled'  => 0,
        'url'      => '',
        'key'      => '',
        'label'    => '',
        'posts'    => 1,   // Dokumente, News, Antworten
        'files'    => 1,   // Dateiablage
        'abt'      => 1,   // Arten (Abteilungen/Rollen werden nicht synchronisiert)
        'interval' => 15,  // Minuten
    ) );
}

function riict_sync_update_opts( $new ) {
    $o = array_merge( riict_sync_opts(), (array) $new );
    update_option( 'riict_sync', $o, false );
    return $o;
}

function riict_sync_active() {
    $o = riict_sync_opts();
    return ! empty( $o['enabled'] ) && $o['url'] !== '' && strlen( $o['key'] ) >= 32;
}

function riict_sync_label() {
    $o = riict_sync_opts();
    if ( $o['label'] !== '' ) return $o['label'];
    return (string) wp_parse_url( home_url(), PHP_URL_HOST );
}

/**
 * Läuft gerade ein Abgleich? Dann dürfen die eigenen Hooks keine
 * neuen Änderungen protokollieren (sonst Ping-Pong).
 */
function riict_sync_applying( $set = null ) {
    static $a = false;
    if ( $set !== null ) $a = (bool) $set;
    return $a;
}

function riict_sync_post_types() {
    return array( 'riict_document', 'riict_news', 'riict_response', 'riict_template' );
}

function riict_sync_meta_keys( $type ) {
    if ( $type === 'riict_response' ) {
        return array( '_riict_form_path', '_riict_form_title', '_riict_answers' );
    }
    return array( '_riict_art', '_riict_abteilung', '_riict_zugriff', '_riict_doc_file_url', '_riict_header', '_riict_footer' );
}

function riict_sync_log( $entry ) {
    $log = get_option( 'riict_sync_log', array() );
    if ( ! is_array( $log ) ) $log = array();
    array_unshift( $log, $entry );
    update_option( 'riict_sync_log', array_slice( $log, 0, 30 ), false );
}


/* ==================================================================
 * 2. SIGNIERTE ANFRAGEN
 * ================================================================== */

function riict_sync_canonical( $method, $route, $params ) {
    $params = (array) $params;
    unset( $params['rest_route'] );
    ksort( $params );
    return strtoupper( $method ) . "\n" . $route . "\n" . http_build_query( $params );
}

function riict_sync_sign( $key, $ts, $nonce, $canon ) {
    return hash_hmac( 'sha256', $ts . "\n" . $nonce . "\n" . $canon, $key );
}

/**
 * Anfrage an die Partnerseite.
 * $args['stream'] + $args['filename'] = Datei herunterladen.
 * $args['blocking'] = false          = nicht auf Antwort warten.
 */
function riict_sync_request( $route, $params = array(), $method = 'GET', $args = array(), $opts = null ) {
    $o      = $opts ? $opts : riict_sync_opts();
    $full   = '/' . RIICT_SYNC_NS . $route;
    $params = array_map( 'strval', (array) $params );
    $ts     = (string) time();
    $nonce  = wp_generate_password( 24, false );
    $sig    = riict_sync_sign( $o['key'], $ts, $nonce, riict_sync_canonical( $method, $full, $params ) );

    // ?rest_route= funktioniert mit und ohne "schöne" Permalinks
    $url = untrailingslashit( $o['url'] ) . '/?' . http_build_query( array_merge( array( 'rest_route' => $full ), $params ) );

    $req = array_merge( array(
        'method'  => $method,
        'timeout' => 30,
    ), $args );
    $req['headers'] = array(
        'X-RIICT-Time'  => $ts,
        'X-RIICT-Nonce' => $nonce,
        'X-RIICT-Sig'   => $sig,
        'Accept'        => 'application/json',
    );

    $r = wp_remote_request( $url, $req );
    if ( is_wp_error( $r ) ) return $r;
    if ( isset( $args['blocking'] ) && ! $args['blocking'] ) return true;

    $code = (int) wp_remote_retrieve_response_code( $r );
    if ( ! empty( $args['stream'] ) ) {
        if ( $code !== 200 ) {
            if ( ! empty( $args['filename'] ) ) riict_fs_delete( $args['filename'] );
            return new WP_Error( 'riict_sync_http', 'HTTP ' . $code );
        }
        return true;
    }

    $raw  = wp_remote_retrieve_body( $r );
    $body = json_decode( $raw, true );
    if ( $code !== 200 || ! is_array( $body ) ) {
        $msg = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : substr( wp_strip_all_tags( $raw ), 0, 200 );
        return new WP_Error( 'riict_sync_http', 'HTTP ' . $code . ( $msg ? ': ' . $msg : '' ) );
    }
    return $body;
}

/**
 * Prüft die Signatur eingehender Anfragen.
 */
function riict_sync_permission( WP_REST_Request $req ) {
    if ( ! riict_sync_active() ) {
        return new WP_Error( 'riict_sync_off', __( 'Synchronisation is not active on this site.', 'riict-intranet' ), array( 'status' => 403 ) );
    }
    $ts    = (string) $req->get_header( 'x_riict_time' );
    $nonce = (string) $req->get_header( 'x_riict_nonce' );
    $sig   = (string) $req->get_header( 'x_riict_sig' );

    if ( $ts === '' || $nonce === '' || $sig === '' || abs( time() - (int) $ts ) > 300 ) {
        return new WP_Error( 'riict_sync_auth', __( 'Signature missing or expired (check the server clocks).', 'riict-intranet' ), array( 'status' => 401 ) );
    }

    $canon  = riict_sync_canonical( $req->get_method(), $req->get_route(), $req->get_query_params() );
    $expect = riict_sync_sign( riict_sync_opts()['key'], $ts, $nonce, $canon );
    if ( ! hash_equals( $expect, $sig ) ) {
        return new WP_Error( 'riict_sync_auth', __( 'Invalid signature – is the key the same on both sites?', 'riict-intranet' ), array( 'status' => 401 ) );
    }

    $nk = 'riict_sn_' . md5( $nonce );
    if ( get_transient( $nk ) ) {
        return new WP_Error( 'riict_sync_auth', __( 'Request has already been used.', 'riict-intranet' ), array( 'status' => 401 ) );
    }
    set_transient( $nk, 1, 10 * MINUTE_IN_SECONDS );
    return true;
}


/* ==================================================================
 * 3. SCHNITTSTELLE (nur lesend + Ping)
 * ================================================================== */

function riict_sync_register_routes() {
    $p = 'riict_sync_permission';
    register_rest_route( RIICT_SYNC_NS, '/hello',   array( 'methods' => 'GET',  'callback' => 'riict_sync_ep_hello',   'permission_callback' => $p ) );
    register_rest_route( RIICT_SYNC_NS, '/changes', array( 'methods' => 'GET',  'callback' => 'riict_sync_ep_changes', 'permission_callback' => $p ) );
    register_rest_route( RIICT_SYNC_NS, '/files',   array( 'methods' => 'GET',  'callback' => 'riict_sync_ep_files',   'permission_callback' => $p ) );
    register_rest_route( RIICT_SYNC_NS, '/file',    array( 'methods' => 'GET',  'callback' => 'riict_sync_ep_file',    'permission_callback' => $p ) );
    register_rest_route( RIICT_SYNC_NS, '/media',   array( 'methods' => 'GET',  'callback' => 'riict_sync_ep_media',   'permission_callback' => $p ) );
    register_rest_route( RIICT_SYNC_NS, '/ping',    array( 'methods' => 'POST', 'callback' => 'riict_sync_ep_ping',    'permission_callback' => $p ) );
}
add_action( 'rest_api_init', 'riict_sync_register_routes' );

function riict_sync_ep_hello() {
    $counts = array();
    foreach ( riict_sync_post_types() as $t ) {
        $c = wp_count_posts( $t );
        $counts[ $t ] = $c ? (int) ( $c->publish ?? 0 ) : 0;
    }
    return array(
        'site'    => riict_sync_label(),
        'url'     => home_url(),
        'version' => RIICT_VERSION,
        'time'    => time(),
        'posts'   => $counts,
    );
}

function riict_sync_ep_changes( WP_REST_Request $req ) {
    global $wpdb;

    $pm = (string) $req->get_param( 'pm' );
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $pm ) ) $pm = '0000-00-00 00:00:00';
    $pid   = absint( $req->get_param( 'pid' ) );
    $since = absint( $req->get_param( 'ts' ) );
    $limit = 40;

    $types = riict_sync_post_types();
    // Live data for the partner site: caching would return stale change lists.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT ID, post_modified_gmt FROM {$wpdb->posts}
         WHERE post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND post_status NOT IN ('auto-draft','inherit')
           AND ( post_modified_gmt > %s OR ( post_modified_gmt = %s AND ID > %d ) )
         ORDER BY post_modified_gmt ASC, ID ASC LIMIT %d",
        array_merge( $types, array( $pm, $pm, $pid, $limit + 1 ) )
    ) );

    $more  = count( $rows ) > $limit;
    $rows  = array_slice( (array) $rows, 0, $limit );
    $posts = array();
    $next  = array( 'pm' => $pm, 'pid' => $pid );

    foreach ( $rows as $r ) {
        $item = riict_sync_export_post( (int) $r->ID );
        if ( $item ) $posts[] = $item;
        $next = array( 'pm' => $r->post_modified_gmt, 'pid' => (int) $r->ID );
    }

    $tombs = array();
    foreach ( riict_sync_tombstones() as $uid => $t ) {
        if ( (int) $t >= $since ) $tombs[ $uid ] = (int) $t;
    }

    return array(
        'site'       => riict_sync_label(),
        'version'    => RIICT_VERSION,
        'now'        => time(),
        'posts'      => $posts,
        'more'       => $more,
        'next'       => $next,
        'tombstones' => $tombs,
        'optlog'     => riict_sync_export_optlog(),
    );
}

function riict_sync_ep_files() {
    return array(
        'site'  => riict_sync_label(),
        'files' => riict_sync_scan(),
    );
}

function riict_sync_ep_file( WP_REST_Request $req ) {
    $local = riict_sync_to_local( (string) $req->get_param( 'path' ) );
    $abs   = $local ? riict_sync_local_abs( $local ) : false;
    if ( ! $abs || ! is_file( $abs ) ) {
        return new WP_Error( 'riict_sync_404', __( 'File not found.', 'riict-intranet' ), array( 'status' => 404 ) );
    }
    riict_sync_stream( $abs );
}

function riict_sync_ep_media( WP_REST_Request $req ) {
    $rel = riict_sync_safe_rel( (string) $req->get_param( 'path' ) );
    if ( $rel === '' || strpos( $rel . '/', 'riict/' ) === 0 ) {
        return new WP_Error( 'riict_sync_404', __( 'File not found.', 'riict-intranet' ), array( 'status' => 404 ) );
    }
    $up   = wp_upload_dir();
    $abs  = $up['basedir'] . '/' . $rel;
    $real = realpath( $abs );
    $base = realpath( $up['basedir'] );
    if ( ! $real || ! $base || ! riict_path_is_within( $real, $base ) || ! is_file( $real ) ) {
        return new WP_Error( 'riict_sync_404', __( 'File not found.', 'riict-intranet' ), array( 'status' => 404 ) );
    }
    riict_sync_stream( $real );
}

/**
 * Die Partnerseite meldet: "bei mir hat sich etwas geändert" → abholen.
 */
function riict_sync_ep_ping() {
    // Sofort einplanen und WP-Cron anstossen – die Anfrage selbst bleibt kurz
    if ( ! wp_next_scheduled( 'riict_sync_soon' ) ) {
        wp_schedule_single_event( time(), 'riict_sync_soon' );
    }
    if ( function_exists( 'spawn_cron' ) ) {
        spawn_cron();
    }
    return array( 'ok' => true );
}

function riict_sync_stream( $file ) {
    while ( ob_get_level() ) {
        @ob_end_clean();
    }
    nocache_headers();
    header( 'Content-Type: application/octet-stream' );
    header( 'Content-Length: ' . filesize( $file ) );
    header( 'X-Content-Type-Options: nosniff' );
    riict_fs_stream( $file );
    exit;
}


/* ==================================================================
 * 4. BEITRÄGE: EXPORT
 * ================================================================== */

function riict_sync_post_uid( $post_id ) {
    $uid = get_post_meta( $post_id, '_riict_uid', true );
    if ( ! $uid ) {
        $uid = wp_generate_uuid4();
        add_post_meta( $post_id, '_riict_uid', $uid, true );
        $uid = get_post_meta( $post_id, '_riict_uid', true );
    }
    return $uid;
}

/**
 * Jeder synchronisierte Beitrag bekommt eine seitenübergreifende ID.
 */
function riict_sync_on_save_post( $post_id, $post ) {
    if ( wp_is_post_revision( $post_id ) || ! in_array( $post->post_type, riict_sync_post_types(), true ) ) return;
    if ( $post->post_status === 'auto-draft' ) return;
    riict_sync_post_uid( $post_id );
    if ( ! riict_sync_applying() ) riict_sync_notify();
}
add_action( 'save_post', 'riict_sync_on_save_post', 20, 2 );

function riict_sync_normalize_url( $url ) {
    return preg_replace( '#^https?://#i', '', (string) $url );
}

function riict_sync_media_ref_path( $file ) {
    $up   = wp_upload_dir();
    $base = wp_normalize_path( $up['basedir'] );
    $f    = wp_normalize_path( (string) $file );
    if ( strpos( $f, $base . '/' ) !== 0 || ! is_file( $f ) ) return null;
    return array( 'rel' => substr( $f, strlen( $base ) + 1 ), 'size' => filesize( $f ), 'm' => filemtime( $f ) );
}

function riict_sync_media_ref_url( $url ) {
    $up   = wp_upload_dir();
    $base = riict_sync_normalize_url( $up['baseurl'] ) . '/';
    $u    = riict_sync_normalize_url( strtok( (string) $url, '?' ) );
    if ( strpos( $u, $base ) !== 0 ) return null; // externe URL – bleibt wie sie ist
    return riict_sync_media_ref_path( $up['basedir'] . '/' . rawurldecode( substr( $u, strlen( $base ) ) ) );
}

function riict_sync_export_post( $id ) {
    $p = get_post( $id );
    if ( ! $p ) return null;

    $author = $p->post_author ? get_userdata( $p->post_author ) : null;

    $meta = array();
    foreach ( riict_sync_meta_keys( $p->post_type ) as $k ) {
        if ( metadata_exists( 'post', $id, $k ) ) {
            $meta[ $k ] = get_post_meta( $id, $k, true );
        }
    }

    $terms = array();
    foreach ( get_object_taxonomies( $p->post_type ) as $tax ) {
        $ts = wp_get_object_terms( $id, $tax );
        if ( is_wp_error( $ts ) ) continue;
        $terms[ $tax ] = array();
        foreach ( $ts as $t ) {
            $terms[ $tax ][] = array( 'slug' => $t->slug, 'name' => $t->name );
        }
    }

    $item = array(
        'uid'          => riict_sync_post_uid( $id ),
        'type'         => $p->post_type,
        'status'       => $p->post_status,
        'title'        => $p->post_title,
        'content'      => $p->post_content,
        'excerpt'      => $p->post_excerpt,
        'date_gmt'     => $p->post_date_gmt,
        'modified_gmt' => $p->post_modified_gmt,
        'author_email' => $author ? $author->user_email : '',
        'author_login' => $author ? $author->user_login : '',
        'meta'         => $meta,
        'terms'        => $terms,
    );

    if ( ! empty( $meta['_riict_doc_file_url'] ) ) {
        $item['file'] = riict_sync_media_ref_url( $meta['_riict_doc_file_url'] );
    }
    $thumb = get_post_thumbnail_id( $id );
    if ( $thumb ) {
        $item['thumb'] = riict_sync_media_ref_path( get_attached_file( $thumb ) );
    }
    return $item;
}


/* ==================================================================
 * 5. BEITRÄGE: IMPORT
 * ================================================================== */

function riict_sync_find_post( $uid ) {
    $q = get_posts( array(
        'post_type'        => riict_sync_post_types(),
        'post_status'      => 'any',
        'meta_key'         => '_riict_uid', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
        'meta_value'       => $uid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
        'numberposts'      => 1,
        'no_found_rows'    => true,
    ) );
    if ( ! empty( $q ) ) return $q[0];

    // auch im Papierkorb suchen ('any' schliesst trash aus)
    $q = get_posts( array(
        'post_type'        => riict_sync_post_types(),
        'post_status'      => 'trash',
        'meta_key'         => '_riict_uid', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
        'meta_value'       => $uid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
        'numberposts'      => 1,
    ) );
    return ! empty( $q ) ? $q[0] : null;
}

function riict_sync_map_user( $email, $login ) {
    $u = $email ? get_user_by( 'email', $email ) : false;
    if ( ! $u && $login ) $u = get_user_by( 'login', $login );
    if ( $u ) return (int) $u->ID;

    // Unbekannt (noch nicht per LDAP angelegt): erster Administrator
    $admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ) );
    return ! empty( $admins ) ? (int) $admins[0] : 0;
}

function riict_sync_safe_rel( $rel ) {
    $rel = str_replace( '\\', '/', (string) $rel );
    if ( strpos( $rel, "\0" ) !== false ) return '';
    $parts = array();
    foreach ( explode( '/', $rel ) as $p ) {
        if ( $p === '' || $p === '.' ) continue;
        if ( $p === '..' ) return '';
        $parts[] = $p;
    }
    return implode( '/', $parts );
}

/**
 * Datei aus der Mediathek der Partnerseite übernehmen.
 * @return array|null ( 'url' => …, 'id' => Attachment-ID )
 */
function riict_sync_import_media( $ref, &$stats ) {
    if ( empty( $ref['rel'] ) ) return null;
    $rel = riict_sync_safe_rel( $ref['rel'] );
    if ( $rel === '' || strpos( $rel . '/', 'riict/' ) === 0 ) return null;

    $up  = wp_upload_dir();
    $dst = $up['basedir'] . '/' . $rel;

    if ( ! is_file( $dst ) || filesize( $dst ) !== (int) $ref['size'] ) {
        wp_mkdir_p( dirname( $dst ) );
        $tmp = $dst . '.riict-sync-tmp';
        $r   = riict_sync_request( '/media', array( 'path' => $rel ), 'GET', array( 'stream' => true, 'filename' => $tmp, 'timeout' => 300 ) );
        if ( is_wp_error( $r ) || ! is_file( $tmp ) || filesize( $tmp ) !== (int) $ref['size'] ) {
            riict_fs_delete( $tmp );
            $stats['errors'][] = ( __( 'Media file', 'riict-intranet' ) . ' ' ) . $rel . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : __( 'incomplete', 'riict-intranet' ) );
            return null;
        }
        riict_fs_move( $tmp, $dst );
        riict_fs_touch( $dst, (int) $ref['m'] );
        $stats['bytes'] += (int) $ref['size'];
    }

    $url = $up['baseurl'] . '/' . $rel;
    $aid = attachment_url_to_postid( $url );
    if ( ! $aid ) {
        $ft  = wp_check_filetype( basename( $dst ) );
        $aid = wp_insert_attachment( array(
            'post_mime_type' => $ft['type'] ? $ft['type'] : 'application/octet-stream',
            'post_title'     => pathinfo( $dst, PATHINFO_FILENAME ),
            'post_status'    => 'inherit',
        ), $dst );
        if ( $aid && ! is_wp_error( $aid ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            wp_update_attachment_metadata( $aid, wp_generate_attachment_metadata( $aid, $dst ) );
        } else {
            $aid = 0;
        }
    }
    return array( 'url' => $url, 'id' => (int) $aid );
}

function riict_sync_import_post( $item, &$stats ) {
    if ( empty( $item['uid'] ) || ! in_array( $item['type'] ?? '', riict_sync_post_types(), true ) ) return;

    $local = riict_sync_find_post( $item['uid'] );

    // Neuere oder gleiche Fassung liegt schon hier
    if ( $local && strcmp( $local->post_modified_gmt, (string) $item['modified_gmt'] ) >= 0 ) return;
    // Gelöschtes nicht neu anlegen
    if ( ! $local && $item['status'] === 'trash' ) return;

    // Medien zuerst holen (dauert u.U.)
    $file  = ! empty( $item['file'] ) ? riict_sync_import_media( $item['file'], $stats ) : null;
    $thumb = ! empty( $item['thumb'] ) ? riict_sync_import_media( $item['thumb'], $stats ) : null;

    riict_sync_applying( true );
    kses_remove_filters();

    $content = function_exists( 'riict_sanitize_post_content' )
        ? riict_sanitize_post_content( (string) $item['content'] )
        : wp_kses_post( (string) $item['content'] );

    $postarr = array(
        'post_type'     => $item['type'],
        'post_status'   => in_array( $item['status'], array( 'publish', 'draft', 'pending', 'private', 'trash', 'future' ), true ) ? $item['status'] : 'draft',
        'post_title'    => sanitize_text_field( (string) $item['title'] ),
        'post_content'  => $content,
        'post_excerpt'  => sanitize_textarea_field( (string) $item['excerpt'] ),
        'post_date_gmt' => (string) $item['date_gmt'],
        'post_date'     => get_date_from_gmt( (string) $item['date_gmt'] ),
        'post_author'   => riict_sync_map_user( $item['author_email'] ?? '', $item['author_login'] ?? '' ),
    );
    if ( $local ) $postarr['ID'] = $local->ID;

    $id = $local ? wp_update_post( wp_slash( $postarr ), true ) : wp_insert_post( wp_slash( $postarr ), true );

    kses_init();

    if ( is_wp_error( $id ) || ! $id ) {
        riict_sync_applying( false );
        $stats['errors'][] = 'Beitrag "' . $item['title'] . '": ' . ( is_wp_error( $id ) ? $id->get_error_message() : __( 'not saved', 'riict-intranet' ) );
        return;
    }

    if ( ! $local ) {
        update_post_meta( $id, '_riict_uid', $item['uid'] );
    }

    // Metadaten (nur bekannte Schlüssel)
    $keys = riict_sync_meta_keys( $item['type'] );
    foreach ( $keys as $k ) {
        if ( array_key_exists( $k, (array) $item['meta'] ) ) {
            $val = $item['meta'][ $k ];
            if ( in_array( $k, array( '_riict_header', '_riict_footer' ), true ) && function_exists( 'riict_sanitize_post_content' ) ) {
                $val = riict_sanitize_post_content( (string) $val );
            }
            update_post_meta( $id, $k, wp_slash( $val ) );
        } else {
            delete_post_meta( $id, $k );
        }
    }
    if ( $file && ! empty( $file['url'] ) ) {
        update_post_meta( $id, '_riict_doc_file_url', esc_url_raw( $file['url'] ) );
    }
    if ( $thumb && ! empty( $thumb['id'] ) ) {
        set_post_thumbnail( $id, $thumb['id'] );
    } elseif ( array_key_exists( 'thumb', $item ) && empty( $item['thumb'] ) ) {
        delete_post_thumbnail( $id );
    }

    // Kategorien
    foreach ( (array) $item['terms'] as $tax => $terms ) {
        if ( ! taxonomy_exists( $tax ) ) continue;
        $ids = array();
        foreach ( (array) $terms as $t ) {
            $ex = term_exists( $t['slug'], $tax );
            if ( ! $ex ) $ex = wp_insert_term( $t['name'], $tax, array( 'slug' => $t['slug'] ) );
            if ( ! is_wp_error( $ex ) ) $ids[] = (int) ( is_array( $ex ) ? $ex['term_id'] : $ex );
        }
        wp_set_object_terms( $id, $ids, $tax );
    }

    // Änderungszeit der Quelle übernehmen (verhindert Ping-Pong)
    global $wpdb;
    // wp_update_post() would set the modification time to now.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->update( $wpdb->posts, array(
        'post_modified_gmt' => (string) $item['modified_gmt'],
        'post_modified'     => get_date_from_gmt( (string) $item['modified_gmt'] ),
    ), array( 'ID' => $id ) );
    clean_post_cache( $id );

    riict_sync_applying( false );
    $stats['posts']++;
}


/* ==================================================================
 * 6. ENDGÜLTIG GELÖSCHTE BEITRÄGE ("Grabsteine")
 * ================================================================== */

function riict_sync_tombstones() {
    $t = get_option( 'riict_sync_tombstones', array() );
    return is_array( $t ) ? $t : array();
}

function riict_sync_on_delete_post( $post_id ) {
    $p = get_post( $post_id );
    if ( ! $p || ! in_array( $p->post_type, riict_sync_post_types(), true ) ) return;
    $uid = get_post_meta( $post_id, '_riict_uid', true );
    if ( ! $uid ) return;

    $t = riict_sync_tombstones();
    $t[ $uid ] = time();
    // 60 Tage aufbewahren
    $limit = time() - 60 * DAY_IN_SECONDS;
    foreach ( $t as $k => $v ) {
        if ( $v < $limit ) unset( $t[ $k ] );
    }
    update_option( 'riict_sync_tombstones', $t, false );
    if ( ! riict_sync_applying() ) riict_sync_notify();
}
add_action( 'before_delete_post', 'riict_sync_on_delete_post' );

function riict_sync_import_tombstones( $tombs, &$stats ) {
    foreach ( (array) $tombs as $uid => $t ) {
        $local = riict_sync_find_post( $uid );
        if ( ! $local ) continue;
        $lt = strtotime( $local->post_modified_gmt . ' UTC' );
        if ( $lt > (int) $t ) continue; // hier danach noch geändert → behalten
        riict_sync_applying( true );
        wp_delete_post( $local->ID, true );
        riict_sync_applying( false );
        $stats['deleted_posts']++;
    }
}


/* ==================================================================
 * 7. ARTEN (Beitragsarten)
 *
 * Abteilungen (= Benutzerrollen) und die Abteilungs-Zuordnung der
 * Benutzer werden bewusst NICHT synchronisiert: die Partnerseite darf
 * keine Rollen anlegen, löschen oder Benutzern zuweisen. Abteilungen
 * werden auf jeder Seite selbst gepflegt (gleiche Namen verwenden).
 * ================================================================== */

function riict_sync_log_option_change( $which, $old, $new ) {
    if ( riict_sync_applying() ) return;
    $log = get_option( 'riict_sync_optlog', array() );
    if ( ! is_array( $log ) ) $log = array();
    $old = is_array( $old ) ? $old : array();
    $new = is_array( $new ) ? $new : array();
    $t   = time();

    foreach ( $new as $k => $n ) {
        if ( ! isset( $old[ $k ] ) || $old[ $k ] !== $n ) {
            $log[ $which ][ $k ] = array( 'name' => $n, 't' => $t, 'del' => 0 );
        }
    }
    foreach ( $old as $k => $n ) {
        if ( ! isset( $new[ $k ] ) ) {
            $log[ $which ][ $k ] = array( 'name' => $n, 't' => $t, 'del' => 1 );
        }
    }
    update_option( 'riict_sync_optlog', $log, false );
    riict_sync_notify();
}
add_action( 'update_option_riict_arten', function( $o, $n ) { riict_sync_log_option_change( 'arten', $o, $n ); }, 10, 2 );
add_action( 'add_option_riict_arten',    function( $k, $v ) { riict_sync_log_option_change( 'arten', array(), $v ); }, 10, 2 );

function riict_sync_export_optlog() {
    $log = get_option( 'riict_sync_optlog', array() );
    $out = array( 'arten' => ( is_array( $log ) && ! empty( $log['arten'] ) && is_array( $log['arten'] ) ) ? $log['arten'] : array() );
    // Bestand ohne Protokoll (vor der Einrichtung) mit t=0 ergänzen
    foreach ( riict_get_arten() as $k => $n ) {
        if ( ! isset( $out['arten'][ $k ] ) ) {
            $out['arten'][ $k ] = array( 'name' => $n, 't' => 0, 'del' => 0 );
        }
    }
    return $out;
}

function riict_sync_import_optlog( $remote, &$stats ) {
    if ( ! is_array( $remote ) || empty( $remote['arten'] ) || ! is_array( $remote['arten'] ) ) return;
    $log = get_option( 'riict_sync_optlog', array() );
    if ( ! is_array( $log ) ) $log = array();

    $cur     = riict_get_arten();
    $changed = false;

    foreach ( $remote['arten'] as $k => $e ) {
        $k = sanitize_key( $k );
        if ( $k === '' || ! is_array( $e ) ) continue;
        $rt  = (int) ( $e['t'] ?? 0 );
        $loc = $log['arten'][ $k ] ?? null;
        $lt  = $loc ? (int) $loc['t'] : -1;

        $apply = ( $rt > $lt )
            || ( $rt === 0 && $lt <= 0 && empty( $e['del'] ) && ! isset( $cur[ $k ] ) ); // Erstabgleich: Vereinigung
        if ( ! $apply ) continue;

        $name = sanitize_text_field( (string) ( $e['name'] ?? $k ) );
        if ( ! empty( $e['del'] ) ) {
            if ( isset( $cur[ $k ] ) ) {
                unset( $cur[ $k ] );
                $changed = true;
            }
        } elseif ( ( $cur[ $k ] ?? null ) !== $name ) {
            $cur[ $k ] = $name;
            $changed   = true;
        }
        $log['arten'][ $k ] = array( 'name' => $name, 't' => $rt, 'del' => empty( $e['del'] ) ? 0 : 1 );
    }

    if ( $changed ) {
        riict_sync_applying( true );
        update_option( 'riict_arten', $cur );
        riict_sync_applying( false );
        $stats['options']++;
    }
    update_option( 'riict_sync_optlog', $log, false );
}


/* ==================================================================
 * 9. DATEIABLAGE
 * ================================================================== */

function riict_sync_state_dir() {
    $d = riict_folders_base() . '/_sync';
    if ( ! is_dir( $d ) ) wp_mkdir_p( $d );
    return $d;
}

function riict_sync_json_read( $name ) {
    $f = riict_sync_state_dir() . '/' . $name . '.json';
    if ( ! is_file( $f ) ) return array();
    $d = json_decode( (string) file_get_contents( $f ), true );
    return is_array( $d ) ? $d : array();
}

function riict_sync_json_write( $name, $data ) {
    $f   = riict_sync_state_dir() . '/' . $name . '.json';
    $tmp = $f . '.tmp';
    if ( riict_fs_put( $tmp, wp_json_encode( $data ) ) ) {
        riict_fs_move( $tmp, $f );
    }
}

/**
 * Persönliche Ordner heissen auf beiden Seiten evtl. anders
 * (user_nicename). Im Abgleich werden sie deshalb über die
 * E-Mail-Adresse adressiert: benutzer/@max@firma.ch/…
 */
function riict_sync_to_logical( $rel ) {
    static $cache = array();
    $parts = explode( '/', $rel );
    if ( $parts[0] === riict_folders_user_root() && isset( $parts[1] ) && $parts[1] !== '' ) {
        $slug = $parts[1];
        if ( ! array_key_exists( $slug, $cache ) ) {
            $u = riict_folder_user_by_slug( $slug );
            $cache[ $slug ] = ( $u && $u->user_email ) ? '@' . strtolower( $u->user_email ) : $slug;
        }
        $parts[1] = $cache[ $slug ];
    }
    return implode( '/', $parts );
}

function riict_sync_to_local( $logical ) {
    static $cache = array();
    $logical = riict_sync_safe_rel( $logical );
    if ( $logical === '' ) return null;
    $parts = explode( '/', $logical );
    if ( $parts[0] === riict_folders_user_root() && isset( $parts[1] ) && strpos( $parts[1], '@' ) === 0 ) {
        $email = substr( $parts[1], 1 );
        if ( ! array_key_exists( $email, $cache ) ) {
            $u = get_user_by( 'email', $email );
            $cache[ $email ] = $u ? riict_user_folder_slug( $u->ID ) : null;
        }
        if ( ! $cache[ $email ] ) return null; // Benutzer gibt es hier (noch) nicht
        $parts[1] = $cache[ $email ];
    }
    return implode( '/', $parts );
}

function riict_sync_local_abs( $rel ) {
    $rel = riict_sync_safe_rel( $rel );
    if ( $rel === '' ) return false;
    $first = explode( '/', $rel )[0];
    if ( in_array( $first, array( '_versionen', '_sync' ), true ) ) return false;

    $base = riict_folders_base();
    $full = $base . '/' . $rel;
    $rb   = realpath( $base );
    $chk  = file_exists( $full ) ? realpath( $full ) : realpath( dirname( $full ) );
    if ( $chk !== false && $rb !== false && ! riict_path_is_within( $chk, $rb ) ) return false;
    return $full;
}

/**
 * Aktueller Stand der Dateiablage: logischer Pfad => [t, s, m]
 */
function riict_sync_scan() {
    $out = array();
    riict_sync_scan_dir( riict_folders_base(), '', $out );
    return $out;
}

function riict_sync_scan_dir( $abs, $rel, &$out ) {
    $entries = @scandir( $abs );
    if ( ! $entries ) return;
    foreach ( $entries as $e ) {
        if ( $e === '.' || $e === '..' ) continue;
        if ( $rel === '' && in_array( $e, array( '_versionen', '_sync', '.htaccess', 'index.php' ), true ) ) continue;
        if ( strpos( $e, '.riict-sync-tmp' ) !== false || strpos( $e, '.tmp-' ) !== false ) continue;

        $p = $abs . '/' . $e;
        if ( is_link( $p ) ) continue;
        $r = ( $rel === '' ) ? $e : $rel . '/' . $e;
        $l = riict_sync_to_logical( $r );

        if ( is_dir( $p ) ) {
            $out[ $l ] = array( 't' => 'd' );
            riict_sync_scan_dir( $p, $r, $out );
        } elseif ( is_file( $p ) ) {
            $out[ $l ] = array( 't' => 'f', 's' => (int) filesize( $p ), 'm' => (int) filemtime( $p ) );
        }
    }
}

function riict_sync_same( $a, $b ) {
    if ( $a === null || $b === null ) return $a === $b;
    if ( ( $a['t'] ?? '' ) !== ( $b['t'] ?? '' ) ) return false;
    if ( $a['t'] === 'd' ) return true;
    return (int) $a['s'] === (int) $b['s'] && (int) $a['m'] === (int) $b['m'];
}

function riict_sync_stat( $abs ) {
    clearstatcache( true, $abs );
    if ( is_dir( $abs ) ) return array( 't' => 'd' );
    if ( is_file( $abs ) ) return array( 't' => 'f', 's' => (int) filesize( $abs ), 'm' => (int) filemtime( $abs ) );
    return null;
}

function riict_sync_download( $logical, $r, $dst, &$stats ) {
    wp_mkdir_p( dirname( $dst ) );
    $res = riict_sync_request( '/file', array( 'path' => $logical ), 'GET', array( 'stream' => true, 'filename' => $dst, 'timeout' => 600 ) );
    clearstatcache( true, $dst );
    if ( is_wp_error( $res ) || ! is_file( $dst ) || filesize( $dst ) !== (int) $r['s'] ) {
        riict_fs_delete( $dst );
        $stats['errors'][] = $logical . ': ' . ( is_wp_error( $res ) ? $res->get_error_message() : __( 'Download incomplete', 'riict-intranet' ) );
        return false;
    }
    $stats['bytes'] += (int) $r['s'];
    return true;
}

/**
 * Name für die unterlegene Fassung bei einem Konflikt.
 * Wird auf beiden Seiten identisch berechnet (UTC, Seitenname der
 * unterlegenen Fassung, deren Änderungszeit).
 */
function riict_sync_conflict_name( $abs, $label, $mtime ) {
    $dir  = dirname( $abs );
    $base = basename( $abs );
    $ext  = pathinfo( $base, PATHINFO_EXTENSION );
    $stem = $ext !== '' ? substr( $base, 0, -( strlen( $ext ) + 1 ) ) : $base;
    $slug = sanitize_title( $label );
    return $dir . '/' . $stem . '-konflikt-' . ( $slug ? $slug : 'partner' ) . '-' . gmdate( 'Ymd-His', (int) $mtime ) . ( $ext !== '' ? '.' . $ext : '' );
}

/**
 * Remote-Fassung übernehmen (nur remote geändert).
 */
function riict_sync_apply_remote( $logical, $r, &$stats ) {
    $local = riict_sync_to_local( $logical );
    $abs   = $local !== null ? riict_sync_local_abs( $local ) : false;
    if ( ! $abs ) return false;

    if ( $r['t'] === 'd' ) {
        if ( is_file( $abs ) ) return false; // Typkonflikt, wird beim nächsten Lauf aufgelöst
        return is_dir( $abs ) || wp_mkdir_p( $abs );
    }

    if ( is_dir( $abs ) ) return false;
    $tmp = $abs . '.riict-sync-tmp';
    if ( ! riict_sync_download( $logical, $r, $tmp, $stats ) ) return false;
    // atomar ersetzen (neue Datei → Sicherungen per Hardlink bleiben unberührt)
    if ( ! riict_fs_move( $tmp, $abs ) ) {
        riict_fs_delete( $tmp );
        return false;
    }
    riict_fs_touch( $abs, (int) $r['m'] );
    $stats['pulled']++;
    return true;
}

/**
 * Beide Seiten haben dieselbe Datei unterschiedlich geändert.
 */
function riict_sync_resolve_conflict( $logical, $l, $r, $remote_label, &$stats ) {
    $local = riict_sync_to_local( $logical );
    $abs   = $local !== null ? riict_sync_local_abs( $local ) : false;
    if ( ! $abs || ! is_file( $abs ) ) return false;

    $tmp = $abs . '.riict-sync-tmp';
    if ( ! riict_sync_download( $logical, $r, $tmp, $stats ) ) return false;

    $h_local  = sha1_file( $abs );
    $h_remote = sha1_file( $tmp );

    // Gleicher Inhalt, nur andere Zeit: auf die spätere Zeit einigen
    if ( $h_local === $h_remote ) {
        riict_fs_delete( $tmp );
        riict_fs_touch( $abs, max( (int) $l['m'], (int) $r['m'] ) );
        return true;
    }

    $remote_wins = ( (int) $r['m'] > (int) $l['m'] )
        || ( (int) $r['m'] === (int) $l['m'] && strcmp( $h_remote, $h_local ) > 0 );

    if ( $remote_wins ) {
        $loser = riict_sync_conflict_name( $abs, riict_sync_label(), $l['m'] );
        if ( ! file_exists( $loser ) ) riict_fs_move( $abs, $loser );
        riict_fs_move( $tmp, $abs );
        riict_fs_touch( $abs, (int) $r['m'] );
    } else {
        $loser = riict_sync_conflict_name( $abs, $remote_label, $r['m'] );
        if ( file_exists( $loser ) ) {
            riict_fs_delete( $tmp );
        } else {
            riict_fs_move( $tmp, $loser );
            riict_fs_touch( $loser, (int) $r['m'] );
        }
    }
    $stats['conflicts']++;
    return true;
}

/**
 * Auf der Partnerseite gelöscht → hier in den Papierkorb.
 */
function riict_sync_delete_local( $logical, &$stats ) {
    $local = riict_sync_to_local( $logical );
    $abs   = $local !== null ? riict_sync_local_abs( $local ) : false;
    if ( ! $abs ) return false;
    if ( ! file_exists( $abs ) ) return true;

    if ( is_dir( $abs ) ) {
        // Nur leere Ordner – Inhalte wurden vorher einzeln behandelt.
        // Enthält er noch lokal Neues, bleibt er stehen.
        if ( count( (array) @scandir( $abs ) ) > 2 ) return false;
        $ok = riict_fs_rmdir( $abs );
        if ( $ok ) $stats['deleted']++;
        return $ok;
    }

    if ( function_exists( 'riict_versions_enabled' ) && riict_versions_enabled() ) {
        $parent = dirname( $local );
        $dir    = riict_versions_trash_dir() . ( $parent !== '.' ? '/' . $parent : '' );
        if ( is_dir( $dir ) || wp_mkdir_p( $dir ) ) {
            $dst = $dir . '/' . wp_date( 'Ymd-His' ) . '__' . basename( $local );
            $i = 2;
            while ( file_exists( $dst ) ) {
                $dst = $dir . '/' . wp_date( 'Ymd-His' ) . '-' . $i . '__' . basename( $local );
                $i++;
            }
            if ( riict_fs_move( $abs, $dst ) ) {
                $stats['deleted']++;
                return true;
            }
        }
    }
    $ok = riict_fs_delete( $abs );
    if ( $ok ) $stats['deleted']++;
    return $ok;
}

/**
 * Drei-Wege-Abgleich: lokaler Stand, Stand der Partnerseite und der
 * zuletzt gemeinsame Stand ("base").
 */
function riict_sync_run_files( &$stats, $deadline ) {
    $remote = riict_sync_request( '/files', array(), 'GET', array( 'timeout' => 120 ) );
    if ( is_wp_error( $remote ) ) {
        $stats['errors'][] = ( __( 'File list:', 'riict-intranet' ) . ' ' ) . $remote->get_error_message();
        return;
    }
    $rlabel = (string) ( $remote['site'] ?? 'partner' );
    $R      = (array) ( $remote['files'] ?? array() );
    $L      = riict_sync_scan();
    $B      = riict_sync_json_read( 'base' );

    $paths = array_unique( array_merge( array_keys( $L ), array_keys( $R ), array_keys( $B ) ) );
    sort( $paths, SORT_STRING ); // Eltern vor Kindern

    $deletes = array();
    foreach ( $paths as $p ) {
        if ( time() > $deadline ) {
            $stats['incomplete'] = 1;
            break;
        }
        $p = (string) $p;
        $l = $L[ $p ] ?? null;
        $r = isset( $R[ $p ] ) && is_array( $R[ $p ] ) ? $R[ $p ] : null;
        $b = $B[ $p ] ?? null;

        if ( riict_sync_same( $l, $r ) ) {
            if ( $l ) $B[ $p ] = $l; else unset( $B[ $p ] );
            continue;
        }

        $lchg = ! riict_sync_same( $l, $b );
        $rchg = ! riict_sync_same( $r, $b );

        if ( ! $rchg ) continue; // nur hier geändert → die Partnerseite holt es ab

        $local = riict_sync_to_local( $p );
        $abs   = $local !== null ? riict_sync_local_abs( $local ) : false;
        if ( ! $abs ) continue; // z.B. Benutzer gibt es hier nicht

        if ( ! $lchg ) {
            if ( $r === null ) {
                $deletes[] = $p;
            } elseif ( riict_sync_apply_remote( $p, $r, $stats ) ) {
                $st = riict_sync_stat( $abs );
                if ( $st ) $B[ $p ] = $st;
            }
            continue;
        }

        // ---- Konflikt: beide Seiten haben geändert ----
        if ( $r === null ) continue;            // hier geändert, dort gelöscht → Änderung gewinnt
        if ( $l === null ) {                    // hier gelöscht, dort geändert → Änderung gewinnt
            if ( riict_sync_apply_remote( $p, $r, $stats ) ) {
                $st = riict_sync_stat( $abs );
                if ( $st ) $B[ $p ] = $st;
            }
            continue;
        }
        if ( $l['t'] === 'd' && $r['t'] === 'd' ) {
            $B[ $p ] = $l;
            continue;
        }
        if ( $l['t'] !== $r['t'] ) {
            // Ordner gewinnt gegen Datei, die Datei bleibt als Konfliktkopie
            if ( $l['t'] === 'f' ) {
                riict_fs_move( $abs, riict_sync_conflict_name( $abs, riict_sync_label(), $l['m'] ) );
                wp_mkdir_p( $abs );
            } else {
                $dst = riict_sync_conflict_name( $abs, $rlabel, $r['m'] );
                if ( ! file_exists( $dst ) && riict_sync_download( $p, $r, $dst, $stats ) ) {
                    riict_fs_touch( $dst, (int) $r['m'] );
                }
            }
            $stats['conflicts']++;
            continue;
        }
        if ( riict_sync_resolve_conflict( $p, $l, $r, $rlabel, $stats ) ) {
            $st = riict_sync_stat( $abs );
            if ( $st ) $B[ $p ] = $st;
        }
    }

    // Löschungen: tiefste Pfade zuerst (Dateien vor ihren Ordnern)
    rsort( $deletes, SORT_STRING );
    foreach ( $deletes as $p ) {
        if ( riict_sync_delete_local( $p, $stats ) ) unset( $B[ $p ] );
    }

    riict_sync_json_write( 'base', $B );
}


/* ==================================================================
 * 10. ABLAUF
 * ================================================================== */

function riict_sync_run_changes( &$stats, $deadline ) {
    $o     = riict_sync_opts();
    $state = get_option( 'riict_sync_state', array() );
    if ( ! is_array( $state ) ) $state = array();
    $cur   = $state['posts'] ?? array( 'pm' => '0000-00-00 00:00:00', 'pid' => 0 );
    $since = (int) ( $state['tomb'] ?? 0 );

    $first = true;
    $now   = 0;
    do {
        $res = riict_sync_request( '/changes', array( 'pm' => $cur['pm'], 'pid' => (int) $cur['pid'], 'ts' => $since ), 'GET', array( 'timeout' => 60 ) );
        if ( is_wp_error( $res ) ) {
            $stats['errors'][] = ( __( 'Changes:', 'riict-intranet' ) . ' ' ) . $res->get_error_message();
            return false;
        }

        if ( $first ) {
            $first = false;
            $now   = (int) ( $res['now'] ?? time() );
            $stats['partner'] = (string) ( $res['site'] ?? '' );
            if ( ( $res['version'] ?? '' ) !== RIICT_VERSION ) {
                $stats['errors'][] = ( __( 'Different versions: here', 'riict-intranet' ) . ' ' ) . RIICT_VERSION . ( __( ', partner', 'riict-intranet' ) . ' ' ) . ( $res['version'] ?? '?' ) . __( '. Please bring both sites to the same version.', 'riict-intranet' );
            }
            if ( ! empty( $o['abt'] ) )   riict_sync_import_optlog( $res['optlog'] ?? array(), $stats );
            if ( ! empty( $o['posts'] ) ) riict_sync_import_tombstones( $res['tombstones'] ?? array(), $stats );
        }

        if ( empty( $o['posts'] ) ) break; // Cursor nicht weiterschieben

        foreach ( (array) ( $res['posts'] ?? array() ) as $item ) {
            riict_sync_import_post( $item, $stats );
            if ( time() > $deadline ) break;
        }
        if ( time() > $deadline && ! empty( $res['more'] ) ) {
            $stats['incomplete'] = 1;
        }

        if ( ! empty( $res['next']['pm'] ) ) {
            $cur = array( 'pm' => (string) $res['next']['pm'], 'pid' => (int) $res['next']['pid'] );
            $state['posts'] = $cur;
            update_option( 'riict_sync_state', $state, false );
        }
    } while ( ! empty( $res['more'] ) && time() < $deadline );

    if ( $now ) {
        $state['tomb'] = max( 0, $now - 600 ); // Überlappung gegen Zeitversatz
        update_option( 'riict_sync_state', $state, false );
    }
    return true;
}

/**
 * Ein kompletter Abgleich (holt die Änderungen der Partnerseite).
 */
function riict_sync_run( $trigger = 'cron' ) {
    if ( ! riict_sync_active() ) return 'inactive';
    if ( get_transient( 'riict_sync_lock' ) ) return 'busy';
    set_transient( 'riict_sync_lock', 1, 15 * MINUTE_IN_SECONDS );

    if ( function_exists( 'set_time_limit' ) ) set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running background job.
    @ignore_user_abort( true );

    $start    = microtime( true );
    $deadline = time() + (int) apply_filters( 'riict_sync_time_budget', 60 );
    $stats    = array(
        'partner' => '', 'posts' => 0, 'deleted_posts' => 0, 'options' => 0, 'users' => 0,
        'pulled' => 0, 'bytes' => 0, 'deleted' => 0, 'conflicts' => 0, 'incomplete' => 0, 'errors' => array(),
    );

    try {
        $ok = riict_sync_run_changes( $stats, $deadline );
        if ( $ok && ! empty( riict_sync_opts()['files'] ) ) {
            riict_sync_run_files( $stats, $deadline );
        }
    } catch ( Throwable $e ) {
        $stats['errors'][] = ( __( 'Aborted:', 'riict-intranet' ) . ' ' ) . $e->getMessage();
    }

    $stats['seconds'] = round( microtime( true ) - $start, 1 );
    riict_sync_log( array( 'time' => time(), 'trigger' => $trigger, 'stats' => $stats ) );
    delete_transient( 'riict_sync_lock' );

    // Nicht fertig geworden → bald weitermachen
    if ( ! empty( $stats['incomplete'] ) && ! wp_next_scheduled( 'riict_sync_continue' ) ) {
        wp_schedule_single_event( time() + 60, 'riict_sync_continue' );
    }
    return $stats;
}
add_action( 'riict_sync_cron', function() { riict_sync_run( 'cron' ); } );
add_action( 'riict_sync_continue', function() { riict_sync_run( 'fortsetzung' ); } );
add_action( 'riict_sync_soon', function() { riict_sync_run( 'partner' ); } );

/**
 * Partnerseite benachrichtigen, dass es hier Neues gibt
 * (höchstens einmal pro 30 Sekunden, ohne auf Antwort zu warten).
 */
function riict_sync_notify() {
    if ( riict_sync_applying() || ! riict_sync_active() ) return;
    if ( get_transient( 'riict_sync_pinged' ) ) return;
    set_transient( 'riict_sync_pinged', 1, 30 );
    add_action( 'shutdown', 'riict_sync_send_ping' );
}

function riict_sync_send_ping() {
    static $sent = false;
    if ( $sent ) return;
    $sent = true;
    // Antwort an den Benutzer zuerst abschliessen (PHP-FPM), dann melden.
    // Kein "nicht-blockierender" Aufruf: der käme über HTTPS zu einem
    // anderen Server oft gar nicht an.
    if ( function_exists( 'fastcgi_finish_request' ) ) {
        @fastcgi_finish_request();
    }
    riict_sync_request( '/ping', array(), 'POST', array( 'timeout' => 5 ) );
}
add_action( 'riict_files_changed', 'riict_sync_notify' );


/* ==================================================================
 * 11. ZEITPLAN
 * ================================================================== */

add_filter( 'cron_schedules', function( $s ) {
    $min = max( 5, (int) riict_sync_opts()['interval'] );
    $s['riict_sync'] = array( 'interval' => $min * MINUTE_IN_SECONDS, 'display' => __( 'RIICT Sync (', 'riict-intranet' ) . $min . ( ' ' . __( 'min.)', 'riict-intranet' ) ) );
    return $s;
} );

function riict_sync_schedule() {
    $next = wp_next_scheduled( 'riict_sync_cron' );
    if ( riict_sync_active() ) {
        if ( ! $next ) wp_schedule_event( time() + 60, 'riict_sync', 'riict_sync_cron' );
    } elseif ( $next ) {
        wp_clear_scheduled_hook( 'riict_sync_cron' );
    }
}
add_action( 'init', 'riict_sync_schedule' );

add_action( 'update_option_riict_sync', function( $old, $new ) {
    if ( (int) ( $old['interval'] ?? 0 ) !== (int) ( $new['interval'] ?? 0 ) || empty( $new['enabled'] ) ) {
        wp_clear_scheduled_hook( 'riict_sync_cron' );
    }
}, 10, 2 );


/* ==================================================================
 * 12. VERWALTUNG (Frontend-Admin → Tab "Sync")
 * ================================================================== */

function riict_sync_handle_admin_action( $action ) {
    // Called from the admin panel after its nonce check; checked again here.
    if ( ! isset( $_POST['riict_admin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_admin_nonce'] ) ), 'riict_admin' ) ) {
        return 'error';
    }
    if ( $action === 'sync_save' ) {
        $url = trim( esc_url_raw( wp_unslash( $_POST['sync_url'] ?? '' ) ) );
        if ( $url && untrailingslashit( riict_sync_normalize_url( $url ) ) === untrailingslashit( riict_sync_normalize_url( home_url() ) ) ) {
            return 'sync_self';
        }
        $key = preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['sync_key'] ?? '' ) ) );
        riict_sync_update_opts( array(
            'enabled'  => empty( $_POST['sync_enabled'] ) ? 0 : 1,
            'url'      => untrailingslashit( $url ),
            'key'      => $key,
            'label'    => sanitize_text_field( wp_unslash( $_POST['sync_label'] ?? '' ) ),
            'posts'    => empty( $_POST['sync_posts'] ) ? 0 : 1,
            'files'    => empty( $_POST['sync_files'] ) ? 0 : 1,
            'abt'      => empty( $_POST['sync_abt'] ) ? 0 : 1,
            'interval' => in_array( absint( $_POST['sync_interval'] ?? 15 ), array( 5, 15, 30, 60 ), true ) ? absint( $_POST['sync_interval'] ) : 15,
        ) );
        if ( ! empty( $_POST['sync_enabled'] ) && strlen( $key ) < 32 ) return 'sync_shortkey';
        return 'sync_saved';
    }

    if ( $action === 'sync_test' ) {
        $o = riict_sync_opts();
        if ( ! $o['url'] || strlen( $o['key'] ) < 32 ) return 'sync_incomplete';
        $r = riict_sync_request( '/hello', array(), 'GET', array( 'timeout' => 15 ), $o );
        if ( is_wp_error( $r ) ) {
            set_transient( 'riict_sync_test_msg', '❌ ' . $r->get_error_message(), 300 );
        } else {
            $msg = __( '✅ Connected to “', 'riict-intranet' ) . ( $r['site'] ?? '?' ) . '“ (' . ( $r['url'] ?? '' ) . ( __( '), version', 'riict-intranet' ) . ' ' ) . ( $r['version'] ?? '?' );
            if ( abs( time() - (int) ( $r['time'] ?? 0 ) ) > 120 ) {
                $msg .= ( ' ' . __( '– ⚠️ the server clocks differ by', 'riict-intranet' ) . ' ' ) . abs( time() - (int) $r['time'] ) . ( ' ' . __( 's.', 'riict-intranet' ) );
            }
            if ( ( $r['version'] ?? '' ) !== RIICT_VERSION ) {
                $msg .= ( ' ' . __( '– ⚠️ different plugin version than here (', 'riict-intranet' ) ) . RIICT_VERSION . ').';
            }
            set_transient( 'riict_sync_test_msg', $msg, 300 );
        }
        return 'sync_tested';
    }

    if ( $action === 'sync_now' ) {
        $res = riict_sync_run( 'manuell' );
        if ( $res === 'busy' ) return 'sync_busy';
        if ( $res === 'inactive' ) return 'sync_incomplete';
        return 'sync_ran';
    }

    if ( $action === 'sync_reset_files' ) {
        // Gemeinsamen Stand vergessen → nächster Lauf gleicht alles neu ab (ohne zu löschen)
        riict_sync_json_write( 'base', array() );
        return 'sync_reset';
    }
    return '';
}

function riict_sync_admin_messages() {
    return array(
        'sync_saved'      => array( 'success', __( 'Synchronisation settings saved.', 'riict-intranet' ) ),
        'sync_tested'     => array( 'success', __( 'Connection test done – see the result below.', 'riict-intranet' ) ),
        'sync_ran'        => array( 'success', __( 'Sync completed – see the log for the result.', 'riict-intranet' ) ),
        'sync_reset'      => array( 'success', __( 'File sync reset. The next run compares all files again (nothing is deleted).', 'riict-intranet' ) ),
        'sync_busy'       => array( 'error',   __( 'A sync is already running.', 'riict-intranet' ) ),
        'sync_incomplete' => array( 'error',   __( 'Please enter the partner address and key and activate first.', 'riict-intranet' ) ),
        'sync_shortkey'   => array( 'error',   __( 'The key must be at least 32 characters long (letters and digits).', 'riict-intranet' ) ),
        'sync_self'       => array( 'error',   __( 'This site cannot be its own partner.', 'riict-intranet' ) ),
    );
}

function riict_sync_admin_tab() {
    $o    = riict_sync_opts();
    $log  = get_option( 'riict_sync_log', array() );
    $test = get_transient( 'riict_sync_test_msg' );
    $next = wp_next_scheduled( 'riict_sync_cron' );
    if ( $test ) delete_transient( 'riict_sync_test_msg' );
    ?>
    <h2 class="riict-admin-heading"><?php esc_html_e( '🔄 Synchronisation with a second site', 'riict-intranet' ); ?></h2>
    <p class="riict-admin-desc">
        <?php esc_html_e( 'Keeps two intranet sites on different servers up to date in both directions: documents, news, form answers, departments, types, department memberships and the complete file store. User accounts are not transferred – they are matched by e-mail address (LDAP).', 'riict-intranet' ); ?>
    </p>

    <div class="riict-admin-card">
        <h3 class="riict-admin-card-title"><?php esc_html_e( 'Setup', 'riict-intranet' ); ?></h3>
        <ol class="riict-admin-hint" style="font-size:13px; line-height:1.7; margin:0 0 15px 18px;">
            <li><?php echo wp_kses_post( __( 'Install the same plugin version on <strong>both</strong> sites.', 'riict-intranet' ) ); ?></li>
            <li><?php esc_html_e( 'On site A, generate a key and save it.', 'riict-intranet' ); ?></li>
            <li><?php echo wp_kses_post( __( 'On site B, enter the address of A and the <strong>same</strong> key; on A, enter the address of B.', 'riict-intranet' ) ); ?></li>
            <li><?php esc_html_e( 'On both sites click “Test connection”, then activate.', 'riict-intranet' ); ?></li>
        </ol>

        <form method="post" class="riict-admin-form">
            <input type="hidden" name="riict_admin_action" value="sync_save">
            <?php riict_admin_nonce_field(); ?>

            <div class="riict-admin-field">
                <label class="riict-admin-check">
                    <input type="checkbox" name="sync_enabled" value="1" <?php checked( ! empty( $o['enabled'] ) ); ?>>
                    <?php esc_html_e( 'Synchronisation active', 'riict-intranet' ); ?>
                </label>
            </div>

            <div class="riict-admin-grid">
                <div class="riict-admin-field">
                    <label for="sync_label"><?php esc_html_e( 'Name of this site', 'riict-intranet' ); ?></label>
                    <input type="text" name="sync_label" id="sync_label" class="riict-admin-input" value="<?php echo esc_attr( $o['label'] ); ?>" placeholder="<?php echo esc_attr( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?>">
                    <small class="riict-admin-hint"><?php esc_html_e( 'Appears in conflict copies, e.g. “report-konflikt-bern-….pdf”.', 'riict-intranet' ); ?></small>
                </div>
                <div class="riict-admin-field">
                    <label for="sync_url"><?php esc_html_e( 'Address of the partner site', 'riict-intranet' ); ?></label>
                    <input type="url" name="sync_url" id="sync_url" class="riict-admin-input" value="<?php echo esc_attr( $o['url'] ); ?>" placeholder="https://intranet2.example.ch">
                    <small class="riict-admin-hint"><?php esc_html_e( 'This site:', 'riict-intranet' ); ?> <code><?php echo esc_html( home_url() ); ?></code></small>
                </div>
            </div>

            <div class="riict-admin-field">
                <label for="sync_key"><?php esc_html_e( 'Shared key', 'riict-intranet' ); ?></label>
                <div style="display:flex; gap:8px;">
                    <input type="text" name="sync_key" id="sync_key" class="riict-admin-input" value="<?php echo esc_attr( $o['key'] ); ?>" autocomplete="off" spellcheck="false" style="font-family:monospace;">
                    <button type="button" class="riict-admin-btn riict-admin-btn-secondary" onclick="riictSyncKey()"><?php esc_html_e( '🔑 Generate', 'riict-intranet' ); ?></button>
                </div>
                <small class="riict-admin-hint"><?php esc_html_e( 'Identical on both sites. Keep it confidential – anyone who knows it can read all intranet data.', 'riict-intranet' ); ?></small>
            </div>

            <div class="riict-admin-field">
                <label><?php esc_html_e( 'What is synchronised?', 'riict-intranet' ); ?></label>
                <div class="riict-admin-checkboxes">
                    <label class="riict-admin-checkbox-label"><input type="checkbox" name="sync_posts" value="1" <?php checked( ! empty( $o['posts'] ) ); ?>> <?php esc_html_e( 'Documents, news, form answers', 'riict-intranet' ); ?></label>
                    <label class="riict-admin-checkbox-label"><input type="checkbox" name="sync_files" value="1" <?php checked( ! empty( $o['files'] ) ); ?>> <?php esc_html_e( 'File store', 'riict-intranet' ); ?></label>
                    <label class="riict-admin-checkbox-label"><input type="checkbox" name="sync_abt" value="1" <?php checked( ! empty( $o['abt'] ) ); ?>> <?php esc_html_e( 'Types', 'riict-intranet' ); ?></label>
                </div>
                <small class="riict-admin-hint"><?php esc_html_e( 'Departments and department membership are not synchronised – the partner site cannot create roles or assign them to users. Create departments with the same names on both sites.', 'riict-intranet' ); ?></small>
            </div>

            <div class="riict-admin-field">
                <label for="sync_interval"><?php esc_html_e( 'Regular sync', 'riict-intranet' ); ?></label>
                <select name="sync_interval" id="sync_interval" class="riict-admin-input" style="max-width:220px;">
                    <?php foreach ( array( 5, 15, 30, 60 ) as $m ) : ?>
                        <option value="<?php echo esc_attr( $m ); ?>" <?php selected( (int) $o['interval'], $m ); ?>><?php /* translators: %d: number of minutes */ echo esc_html( sprintf( _n( 'every %d minute', 'every %d minutes', $m, 'riict-intranet' ), $m ) ); ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="riict-admin-hint"><?php esc_html_e( 'In addition, each site reports changes to the other immediately.', 'riict-intranet' ); ?></small>
            </div>

            <button type="submit" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '💾 Save', 'riict-intranet' ); ?></button>
        </form>
    </div>

    <div class="riict-admin-btn-group" style="margin:20px 0;">
        <form method="post">
            <input type="hidden" name="riict_admin_action" value="sync_test">
            <?php riict_admin_nonce_field(); ?>
            <button type="submit" class="riict-admin-btn riict-admin-btn-secondary"><?php esc_html_e( '🔌 Test connection', 'riict-intranet' ); ?></button>
        </form>
        <form method="post">
            <input type="hidden" name="riict_admin_action" value="sync_now">
            <?php riict_admin_nonce_field(); ?>
            <button type="submit" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '🔄 Sync now', 'riict-intranet' ); ?></button>
        </form>
        <form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Reset the file sync? The next run compares all files again. Nothing is deleted; different versions are kept as conflict copies.', 'riict-intranet' ) ) ); ?>);">
            <input type="hidden" name="riict_admin_action" value="sync_reset_files">
            <?php riict_admin_nonce_field(); ?>
            <button type="submit" class="riict-admin-btn riict-admin-btn-secondary"><?php esc_html_e( '♻️ Reset file sync', 'riict-intranet' ); ?></button>
        </form>
    </div>

    <?php if ( $test ) : ?>
        <div class="riict-admin-notice <?php echo strpos( $test, '❌' ) === 0 ? 'riict-admin-error' : 'riict-admin-success'; ?>"><?php echo esc_html( $test ); ?></div>
    <?php endif; ?>

    <?php if ( riict_sync_active() && $next ) : ?>
        <p class="riict-admin-hint"><?php esc_html_e( 'Next regular sync:', 'riict-intranet' ); ?> <?php echo esc_html( wp_date( 'd.m.Y H:i', $next ) ); ?></p>
    <?php endif; ?>

    <h3 class="riict-admin-heading" style="margin-top:25px;"><?php esc_html_e( 'Log', 'riict-intranet' ); ?></h3>
    <?php if ( empty( $log ) ) : ?>
        <div class="riict-admin-empty"><?php esc_html_e( 'No sync has run yet.', 'riict-intranet' ); ?></div>
    <?php else : ?>
        <table class="riict-admin-table">
            <thead><tr><th><?php esc_html_e( 'Time', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Trigger', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Taken over', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Conflicts', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Notes', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
            <?php foreach ( array_slice( $log, 0, 15 ) as $e ) :
                $s = $e['stats'] ?? array();
                $parts = array();
                if ( ! empty( $s['posts'] ) )         $parts[] = intval( $s['posts'] ) . ( ' ' . __( 'Posts', 'riict-intranet' ) );
                if ( ! empty( $s['deleted_posts'] ) ) $parts[] = intval( $s['deleted_posts'] ) . ( ' ' . __( 'posts deleted', 'riict-intranet' ) );
                if ( ! empty( $s['pulled'] ) )        $parts[] = intval( $s['pulled'] ) . ( ' ' . __( 'files (', 'riict-intranet' ) ) . riict_format_size( $s['bytes'] ) . ')';
                if ( ! empty( $s['deleted'] ) )       $parts[] = intval( $s['deleted'] ) . ( ' ' . __( 'files removed', 'riict-intranet' ) );
                if ( ! empty( $s['options'] ) )       $parts[] = __( 'Departments/types', 'riict-intranet' );
                if ( ! empty( $s['users'] ) )         $parts[] = intval( $s['users'] ) . ( ' ' . __( 'User', 'riict-intranet' ) );
            ?>
                <tr>
                    <td><?php echo esc_html( wp_date( 'd.m. H:i:s', $e['time'] ) ); ?><br><small><?php echo esc_html( ( $s['seconds'] ?? 0 ) . ' s' ); ?></small></td>
                    <td><?php echo esc_html( $e['trigger'] ?? '' ); ?></td>
                    <td><?php echo $parts ? esc_html( implode( ', ', $parts ) ) : '—'; ?><?php if ( ! empty( $s['incomplete'] ) ) : ?><br><small><?php esc_html_e( 'continuing …', 'riict-intranet' ); ?></small><?php endif; ?></td>
                    <td><?php echo intval( $s['conflicts'] ?? 0 ); ?></td>
                    <td>
                        <?php if ( ! empty( $s['errors'] ) ) : ?>
                            <span class="riict-admin-badge-warn"><?php echo count( $s['errors'] ); ?> <?php esc_html_e( 'errors', 'riict-intranet' ); ?></span>
                            <small><?php echo esc_html( implode( ' · ', array_slice( $s['errors'], 0, 3 ) ) ); ?></small>
                        <?php else : ?>✅<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <p class="riict-admin-hint" style="margin-top:15px;">
        <?php echo wp_kses_post( __( '<strong>How syncing works:</strong> each site pulls the changes of the other. For posts the most recently changed version wins. If the same file was changed on both sites, the newer one wins – the other is kept as “…-konflikt-{site}-{date}”. A change wins over a deletion. Files deleted on the other site end up in the recycle bin here. For reliable syncing, set up a cron job on both servers for', 'riict-intranet' ) ); ?> <code><?php echo esc_html( site_url( 'wp-cron.php' ) ); ?></code> <?php esc_html_e( '. The interface uses the WordPress REST API (', 'riict-intranet' ); ?><code>?rest_route=/<?php echo esc_html( RIICT_SYNC_NS ); ?></code><?php esc_html_e( ') – security plugins must not block it.', 'riict-intranet' ); ?>
    </p>

    <?php riict_enqueue_script( 'riict-sync-admin' ); ?>
    <?php
}
