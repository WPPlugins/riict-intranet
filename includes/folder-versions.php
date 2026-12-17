<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * VORHERIGE VERSIONEN (Schattenkopien) & PAPIERKORB
 *
 * 1. Tägliche Sicherung ("Schattenkopie")
 *    Jede Nacht (Uhrzeit einstellbar) wird der Stand der gesamten
 *    Dateiablage unter uploads/riict/_versionen/JJJJ-MM-TT_HHMM/
 *    festgehalten. Die Sicherung besteht aus Hardlinks: unveränderte
 *    Dateien belegen keinen zusätzlichen Speicher. Ist das auf dem
 *    Server nicht möglich, wird kopiert (bzw. mit der Vortages-
 *    sicherung verknüpft, wenn die Datei unverändert ist).
 *
 *    Voraussetzung für Hardlinks: Dateien werden nie "an Ort und
 *    Stelle" überschrieben. Das ist im Plugin überall so (neue Uploads
 *    erhalten einen neuen Namen, Formulare werden atomar gespeichert).
 *
 * 2. Papierkorb
 *    Gelöschte Dateien und Ordner werden nicht sofort entfernt,
 *    sondern nach _versionen/_papierkorb/{ordner}/{zeit}__{name}
 *    verschoben. So lässt sich auch eine Datei zurückholen, die am
 *    selben Tag hochgeladen und gelöscht wurde.
 *
 * Beides wird nach der eingestellten Anzahl Tage (1–14) automatisch
 * entfernt. 0 = ausgeschaltet (Löschen ist dann endgültig).
 *
 * Wer eine Version sehen und wiederherstellen darf, richtet sich
 * nach den Rechten auf den aktuellen Ordner – persönliche Ablagen
 * bleiben also auch in den Versionen privat.
 * ================================================================== */

define( 'RIICT_VERSIONS_DIR', '_versionen' );
define( 'RIICT_TRASH_DIR', '_papierkorb' );


/* ==================================================================
 * 1. GRUNDLAGEN
 * ================================================================== */

function riict_versions_days() {
    return max( 0, min( 14, (int) ( riict_get_settings()['snapshot_days'] ?? 7 ) ) );
}

function riict_versions_enabled() {
    return riict_versions_days() > 0;
}

function riict_versions_dir() {
    $dir = riict_folders_base() . '/' . RIICT_VERSIONS_DIR;
    if ( ! is_dir( $dir ) ) {
        wp_mkdir_p( $dir );
    }
    return $dir;
}

function riict_versions_trash_dir() {
    $dir = riict_versions_dir() . '/' . RIICT_TRASH_DIR;
    if ( ! is_dir( $dir ) ) {
        wp_mkdir_p( $dir );
    }
    return $dir;
}

function riict_versions_is_snapshot_name( $name ) {
    return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}_\d{4}$/', (string) $name );
}

/**
 * Alle vorhandenen Sicherungen, neueste zuerst.
 */
function riict_versions_list() {
    $out = array();
    $dir = riict_folders_base() . '/' . RIICT_VERSIONS_DIR;
    if ( ! is_dir( $dir ) ) return $out;
    foreach ( (array) scandir( $dir ) as $e ) {
        if ( riict_versions_is_snapshot_name( $e ) && is_dir( $dir . '/' . $e ) ) {
            $out[] = $e;
        }
    }
    rsort( $out );
    return $out;
}

function riict_versions_snapshot_ts( $name ) {
    $dt = DateTime::createFromFormat( 'Y-m-d_Hi', $name, wp_timezone() );
    return $dt ? $dt->getTimestamp() : 0;
}

function riict_versions_label( $source ) {
    if ( $source === 'papierkorb' ) return __( 'Recycle bin', 'riict-intranet' );
    $ts = riict_versions_snapshot_ts( $source );
    return $ts ? ( __( 'As of', 'riict-intranet' ) . ' ' ) . wp_date( 'D, d.m.Y H:i', $ts ) : $source;
}

/**
 * Quelle aus der URL prüfen: "papierkorb" oder eine vorhandene Sicherung.
 */
function riict_versions_sanitize_source( $s ) {
    $s = (string) $s;
    if ( $s === 'papierkorb' ) return $s;
    if ( riict_versions_is_snapshot_name( $s ) && is_dir( riict_folders_base() . '/' . RIICT_VERSIONS_DIR . '/' . $s ) ) {
        return $s;
    }
    return '';
}

/**
 * Absoluter Pfad innerhalb einer Version. Gibt false zurück, wenn
 * der Pfad die Versionsablage verlassen würde.
 */
function riict_versions_abspath( $source, $rel ) {
    $source = riict_versions_sanitize_source( $source );
    if ( $source === '' ) return false;

    $vdir = riict_versions_dir();
    $base = $vdir . '/' . ( $source === 'papierkorb' ? RIICT_TRASH_DIR : $source );
    $rel  = riict_sanitize_folder_path( $rel );
    $full = ( $rel === '' ) ? $base : $base . '/' . $rel;

    $real_v    = realpath( $vdir );
    $real_full = realpath( $full );
    if ( $real_full === false ) return $full; // existiert nicht – Pfad ist trotzdem sauber
    if ( $real_v === false || ! riict_path_is_within( $real_full, $real_v ) ) return false;
    return $real_full;
}

/**
 * Papierkorb-Eintrag: "20261009-102800__bericht.pdf" (bei Konflikt "20261009-102800-2__bericht.pdf")
 * Liefert array( timestamp, ursprünglicher Name ) oder null.
 */
function riict_versions_parse_trash_name( $name ) {
    if ( ! preg_match( '/^(\d{8})-(\d{6})(?:-\d+)?__(.+)$/', (string) $name, $m ) ) return null;
    $dt = DateTime::createFromFormat( 'YmdHis', $m[1] . $m[2], wp_timezone() );
    return array( $dt ? $dt->getTimestamp() : 0, $m[3] );
}


/* ==================================================================
 * 2. PAPIERKORB
 * ================================================================== */

/**
 * Datei oder Ordner (relativer Live-Pfad) in den Papierkorb verschieben.
 */
function riict_versions_trash( $rel ) {
    $rel = riict_sanitize_folder_path( $rel );
    $src = riict_folder_abspath( $rel );
    if ( $rel === '' || ! $src || ! file_exists( $src ) ) return false;

    $parent = dirname( $rel );
    $parent = ( $parent === '.' ) ? '' : $parent;

    $dir = riict_versions_trash_dir() . ( $parent !== '' ? '/' . $parent : '' );
    if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) return false;

    $stamp = wp_date( 'Ymd-His' );
    $name  = basename( $rel );
    $dst   = $dir . '/' . $stamp . '__' . $name;
    $i = 2;
    while ( file_exists( $dst ) ) {
        $dst = $dir . '/' . $stamp . '-' . $i . '__' . $name;
        $i++;
    }

    if ( riict_fs_move( $src, $dst ) ) {
        return true;
    }

    // Fallback: kopieren und danach löschen
    if ( riict_versions_copy_tree( $src, $dst ) ) {
        is_dir( $src ) ? riict_delete_directory( $src ) : riict_fs_delete( $src );
        return true;
    }
    return false;
}


/* ==================================================================
 * 3. TÄGLICHE SICHERUNG
 * ================================================================== */

/**
 * Datei in die Sicherung übernehmen:
 *   1. Hardlink auf die aktuelle Datei
 *   2. Hardlink auf die gleiche, unveränderte Datei der Vortagessicherung
 *   3. Kopie
 */
function riict_snap_place( $src, $dst, $prev, &$stats ) {
    if ( @link( $src, $dst ) ) {
        $stats['links']++;
        return;
    }
    if ( $prev && is_file( $prev )
        && filesize( $prev ) === filesize( $src )
        && filemtime( $prev ) === filemtime( $src )
        && @link( $prev, $dst ) ) {
        $stats['links']++;
        return;
    }
    if ( @copy( $src, $dst ) ) {
        riict_fs_touch( $dst, filemtime( $src ) );
        $stats['copies']++;
        return;
    }
    $stats['errors']++;
}

function riict_snap_walk( $src_dir, $dst_dir, $prev_dir, $is_root, &$stats ) {
    if ( ! is_dir( $dst_dir ) && ! wp_mkdir_p( $dst_dir ) ) {
        $stats['errors']++;
        return;
    }
    $entries = @scandir( $src_dir );
    if ( ! $entries ) return;

    foreach ( $entries as $e ) {
        if ( $e === '.' || $e === '..' ) continue;
        if ( $is_root && ( $e === RIICT_VERSIONS_DIR || $e === '_sync' || $e === '.htaccess' || $e === 'index.php' ) ) continue;

        $src = $src_dir . '/' . $e;
        if ( is_link( $src ) ) continue;

        $dst  = $dst_dir . '/' . $e;
        $prev = $prev_dir ? $prev_dir . '/' . $e : '';

        if ( is_dir( $src ) ) {
            riict_snap_walk( $src, $dst, ( $prev && is_dir( $prev ) ) ? $prev : '', false, $stats );
        } elseif ( is_file( $src ) ) {
            $stats['files']++;
            riict_snap_place( $src, $dst, $prev, $stats );
        }
    }
}

/**
 * Sicherung erstellen.
 * @param bool $force true = auch wenn heute schon eine existiert
 * @return string|false Name der Sicherung, 'busy' oder false
 */
function riict_versions_create_snapshot( $force = false ) {
    if ( ! $force ) {
        $today = wp_date( 'Y-m-d' );
        foreach ( riict_versions_list() as $s ) {
            if ( strpos( $s, $today ) === 0 ) return $s;
        }
    }

    if ( get_transient( 'riict_snapshot_lock' ) ) return 'busy';
    set_transient( 'riict_snapshot_lock', 1, HOUR_IN_SECONDS );

    if ( function_exists( 'set_time_limit' ) ) set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running background job.
    @ignore_user_abort( true );

    $vdir = riict_versions_dir();
    $name = wp_date( 'Y-m-d_Hi' );

    // Reste abgebrochener Läufe entfernen
    foreach ( (array) glob( $vdir . '/.tmp-*', GLOB_ONLYDIR ) as $old ) {
        if ( $old ) riict_delete_directory( $old );
    }

    if ( is_dir( $vdir . '/' . $name ) ) {
        delete_transient( 'riict_snapshot_lock' );
        return $name;
    }

    $list  = riict_versions_list();
    $prev  = ! empty( $list ) ? $vdir . '/' . $list[0] : '';
    $tmp   = $vdir . '/.tmp-' . $name;
    $stats = array( 'files' => 0, 'links' => 0, 'copies' => 0, 'errors' => 0 );
    $start = microtime( true );

    riict_snap_walk( riict_folders_base(), $tmp, $prev, true, $stats );

    // Erst nach Abschluss sichtbar machen – nie eine halbe Sicherung anbieten
    $ok = riict_fs_move( $tmp, $vdir . '/' . $name );
    if ( ! $ok ) {
        riict_delete_directory( $tmp );
    }

    update_option( 'riict_snapshot_last', array(
        'name'    => $ok ? $name : '',
        'time'    => time(),
        'files'   => $stats['files'],
        'links'   => $stats['links'],
        'copies'  => $stats['copies'],
        'errors'  => $stats['errors'],
        'seconds' => round( microtime( true ) - $start, 1 ),
    ), false );

    delete_transient( 'riict_snapshot_lock' );
    return $ok ? $name : false;
}


/* ==================================================================
 * 4. AUFRÄUMEN
 * ================================================================== */

function riict_versions_prune() {
    $days   = riict_versions_days();
    $cutoff = ( new DateTime( 'today', wp_timezone() ) )->getTimestamp() - $days * DAY_IN_SECONDS;
    $vdir   = riict_folders_base() . '/' . RIICT_VERSIONS_DIR;
    if ( ! is_dir( $vdir ) ) return;

    // Sicherungen
    foreach ( riict_versions_list() as $s ) {
        $ts = riict_versions_snapshot_ts( $s );
        if ( $days === 0 || ( $ts && $ts < $cutoff ) ) {
            riict_delete_directory( $vdir . '/' . $s );
        }
    }

    // Papierkorb (Einträge älter als X Tage)
    $trash = $vdir . '/' . RIICT_TRASH_DIR;
    if ( is_dir( $trash ) ) {
        $limit = ( $days === 0 ) ? PHP_INT_MAX : time() - $days * DAY_IN_SECONDS;
        riict_versions_prune_trash( $trash, $limit, true );
    }
}

/**
 * Rekursiv: abgelaufene Einträge löschen, leere Hilfsordner entfernen.
 */
function riict_versions_prune_trash( $dir, $limit, $is_root = false ) {
    foreach ( (array) @scandir( $dir ) as $e ) {
        if ( $e === '.' || $e === '..' || $e === '' ) continue;
        $p      = $dir . '/' . $e;
        $parsed = riict_versions_parse_trash_name( $e );

        if ( $parsed ) {
            if ( $parsed[0] < $limit ) {
                is_dir( $p ) ? riict_delete_directory( $p ) : riict_fs_delete( $p );
            }
        } elseif ( is_dir( $p ) ) {
            riict_versions_prune_trash( $p, $limit );
        }
    }
    if ( ! $is_root && count( (array) @scandir( $dir ) ) <= 2 ) {
        riict_fs_rmdir( $dir );
    }
}


/* ==================================================================
 * 5. ZEITPLAN (WP-Cron)
 * ================================================================== */

function riict_versions_next_run() {
    $hour = max( 0, min( 23, (int) ( riict_get_settings()['snapshot_hour'] ?? 2 ) ) );
    $tz   = wp_timezone();
    $dt   = new DateTime( 'now', $tz );
    $dt->setTime( $hour, 5 );
    if ( $dt->getTimestamp() <= time() ) {
        $dt->modify( '+1 day' );
    }
    return $dt->getTimestamp();
}

function riict_versions_schedule() {
    if ( ! wp_next_scheduled( 'riict_daily_snapshot' ) ) {
        wp_schedule_event( riict_versions_next_run(), 'daily', 'riict_daily_snapshot' );
    }
}
add_action( 'init', 'riict_versions_schedule' );

function riict_versions_cron() {
    if ( riict_versions_enabled() ) {
        riict_versions_create_snapshot( false );
    }
    riict_versions_prune();
}
add_action( 'riict_daily_snapshot', 'riict_versions_cron' );

/**
 * Uhrzeit geändert → neu planen (beim nächsten init).
 */
function riict_versions_settings_changed( $old, $new ) {
    if ( (int) ( $old['snapshot_hour'] ?? 2 ) !== (int) ( $new['snapshot_hour'] ?? 2 ) ) {
        wp_clear_scheduled_hook( 'riict_daily_snapshot' );
    }
}
add_action( 'update_option_riict_settings', 'riict_versions_settings_changed', 10, 2 );


/* ==================================================================
 * 6. WIEDERHERSTELLEN
 * ================================================================== */

/**
 * Freien Namen finden: "bericht-wiederhergestellt.pdf", "…-2.pdf" …
 */
function riict_versions_free_name( $path ) {
    if ( ! file_exists( $path ) ) return $path;
    $dir  = dirname( $path );
    $base = basename( $path );
    $ext  = is_dir( $path ) ? '' : pathinfo( $base, PATHINFO_EXTENSION );
    $stem = $ext !== '' ? substr( $base, 0, -( strlen( $ext ) + 1 ) ) : $base;
    $sfx  = $ext !== '' ? '.' . $ext : '';

    $cand = $dir . '/' . $stem . '-wiederhergestellt' . $sfx;
    $i = 2;
    while ( file_exists( $cand ) ) {
        $cand = $dir . '/' . $stem . '-wiederhergestellt-' . $i . $sfx;
        $i++;
    }
    return $cand;
}

/**
 * Schneller Vergleich für die Anzeige (Grösse + Änderungsdatum).
 */
function riict_versions_same_file( $a, $b ) {
    return is_file( $a ) && is_file( $b ) && filesize( $a ) === filesize( $b )
        && filemtime( $a ) === filemtime( $b );
}

/**
 * Genauer Vergleich vor dem Wiederherstellen (Inhalt).
 */
function riict_versions_identical_file( $a, $b ) {
    if ( ! is_file( $a ) || ! is_file( $b ) || filesize( $a ) !== filesize( $b ) ) return false;
    if ( fileinode( $a ) === fileinode( $b ) ) return true;
    return md5_file( $a ) === md5_file( $b );
}

/**
 * Kopiert (oder verschiebt) eine Datei / einen Ordner und führt
 * Ordner zusammen: fehlende Dateien werden ergänzt, identische
 * übersprungen, abweichende unter neuem Namen abgelegt.
 * Es wird nie etwas überschrieben.
 */
function riict_versions_copy_tree( $src, $dst, $move = false, &$count = 0 ) {
    if ( is_link( $src ) ) return true;

    if ( is_file( $src ) ) {
        if ( file_exists( $dst ) ) {
            if ( riict_versions_identical_file( $src, $dst ) ) {
                if ( $move ) riict_fs_delete( $src );
                return true;
            }
            $dst = riict_versions_free_name( $dst );
        }
        $mtime = filemtime( $src );
        $ok    = $move ? riict_fs_move( $src, $dst ) : @copy( $src, $dst );
        if ( $ok ) {
            if ( $mtime ) riict_fs_touch( $dst, $mtime ); // ursprüngliches Änderungsdatum behalten
            $count++;
        }
        return $ok;
    }

    if ( ! is_dir( $src ) ) return false;

    if ( file_exists( $dst ) && ! is_dir( $dst ) ) {
        $dst = riict_versions_free_name( $dst );
    }

    // Ziel existiert nicht und es soll verschoben werden: ein Schritt
    if ( $move && ! file_exists( $dst ) && riict_fs_move( $src, $dst ) ) {
        $count++;
        return true;
    }

    if ( ! is_dir( $dst ) && ! wp_mkdir_p( $dst ) ) return false;

    $ok = true;
    foreach ( (array) @scandir( $src ) as $e ) {
        if ( $e === '.' || $e === '..' || $e === '' ) continue;
        $ok = riict_versions_copy_tree( $src . '/' . $e, $dst . '/' . $e, $move, $count ) && $ok;
    }
    if ( $move && $ok ) {
        riict_delete_directory( $src );
    }
    return $ok;
}

/**
 * Element aus einer Version in den aktuellen Ordner zurückholen.
 * Rückgabe: Meldungs-Schlüssel für riict_folders_show_notice().
 */
function riict_versions_restore( $source, $folder, $item ) {
    $source = riict_versions_sanitize_source( $source );
    $folder = riict_sanitize_folder_path( $folder );
    $item   = riict_sanitize_folder_name( $item );

    if ( $source === '' || $folder === '' || $item === '' ) return 'restore_error';
    if ( ! riict_user_can_access_folder( $folder . '/' . $item ) ) return 'no_access';

    $src = riict_versions_abspath( $source, $folder . '/' . $item );
    if ( ! $src || ! file_exists( $src ) ) return 'file_not_found';

    // Ursprünglicher Name (Papierkorb: Zeitstempel entfernen)
    $name = $item;
    if ( $source === 'papierkorb' ) {
        $parsed = riict_versions_parse_trash_name( $item );
        if ( ! $parsed ) return 'restore_error';
        $name = $parsed[1];
    }

    $live_dir = riict_folder_abspath( $folder );
    if ( ! $live_dir ) return 'restore_error';
    if ( ! is_dir( $live_dir ) && ! wp_mkdir_p( $live_dir ) ) return 'restore_error';

    $dst   = $live_dir . '/' . $name;
    $count = 0;
    // Sicherungen bleiben unverändert (kopieren), Papierkorb wird geleert (verschieben)
    $ok = riict_versions_copy_tree( $src, $dst, $source === 'papierkorb', $count );

    return $ok ? 'restored' : 'restore_error';
}


/* ==================================================================
 * 7. ANZEIGE IM DATEIBROWSER
 * ================================================================== */

/**
 * Umschalter "Aktuell / Papierkorb / Früherer Stand" über der Dateiliste.
 */
function riict_versions_render_switcher( $current, $anchor, $active = '' ) {
    if ( ! riict_versions_enabled() ) return;

    $frag  = $anchor ? '#' . $anchor : '';
    $base  = remove_query_arg( array( 'fver', 'fmsg', 'fok', 'fskip' ) );
    $live  = add_query_arg( 'folder', $current, $base ) . $frag;
    $trash = add_query_arg( array( 'folder' => $current, 'fver' => 'papierkorb' ), $base ) . $frag;
    $snaps = riict_versions_list();

    // Anzahl Einträge im Papierkorb für diesen Ordner
    $tcount = 0;
    $tpath  = riict_versions_abspath( 'papierkorb', $current );
    if ( $tpath && is_dir( $tpath ) ) {
        foreach ( (array) scandir( $tpath ) as $e ) {
            if ( riict_versions_parse_trash_name( $e ) ) $tcount++;
        }
    }
    ?>
    <div class="riict-versions-bar">
        <a href="<?php echo esc_url( $live ); ?>" class="riict-versions-chip<?php echo $active === '' ? ' is-active' : ''; ?>"><?php esc_html_e( '📂 Current', 'riict-intranet' ); ?></a>
        <a href="<?php echo esc_url( $trash ); ?>" class="riict-versions-chip<?php echo $active === 'papierkorb' ? ' is-active' : ''; ?>">
            <?php esc_html_e( '🗑️ Recycle bin', 'riict-intranet' ); ?><?php echo $tcount ? ' <span class="riict-versions-count">' . intval( $tcount ) . '</span>' : ''; ?>
        </a>
        <?php if ( ! empty( $snaps ) ) : ?>
            <label class="riict-versions-select-wrap">
                🕘
                <select class="riict-versions-select" onchange="if(this.value){window.location.href=this.value;}">
                    <option value=""><?php esc_html_e( 'Previous state …', 'riict-intranet' ); ?></option>
                    <?php foreach ( $snaps as $s ) :
                        $url = add_query_arg( array( 'folder' => $current, 'fver' => $s ), $base ) . $frag; ?>
                        <option value="<?php echo esc_url( $url ); ?>" <?php selected( $active, $s ); ?>><?php echo esc_html( riict_versions_label( $s ) ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php else : ?>
            <span class="riict-versions-none"><?php esc_html_e( 'No snapshot yet – the first one will be created tonight.', 'riict-intranet' ); ?></span>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Inhalt einer Version (Sicherung oder Papierkorb) für einen Ordner anzeigen.
 */
function riict_versions_render_browser( $root, $current, $args, $source ) {
    $anchor    = $args['anchor'] ? sanitize_key( $args['anchor'] ) : '';
    $frag      = $anchor ? '#' . $anchor : '';
    $can_write = (bool) $args['can_write'] && riict_user_can_access_folder( $current );
    $is_trash  = ( $source === 'papierkorb' );
    $path      = riict_versions_abspath( $source, $current );
    $live_path = riict_folder_abspath( $current );

    $items = array();
    if ( $path && is_dir( $path ) ) {
        foreach ( (array) scandir( $path ) as $e ) {
            if ( $e === '.' || $e === '..' || $e === '.htaccess' || $e === 'index.php' || $e === '' ) continue;
            $full   = $path . '/' . $e;
            $is_dir = is_dir( $full );
            $parsed = $is_trash ? riict_versions_parse_trash_name( $e ) : null;

            // Im Papierkorb: Hilfsordner ohne Zeitstempel sind nur Pfad-Container
            $container = $is_trash && ! $parsed;
            if ( $container && ! $is_dir ) continue;

            $display = $parsed ? $parsed[1] : $e;
            $live    = $live_path ? $live_path . '/' . $display : '';
            $status  = '';
            if ( ! $is_trash && ! $is_dir ) {
                if ( ! $live || ! file_exists( $live ) ) {
                    $status = 'missing';
                } elseif ( ! riict_versions_same_file( $full, $live ) ) {
                    $status = 'changed';
                }
            } elseif ( ! $is_trash && $is_dir && ( ! $live || ! is_dir( $live ) ) ) {
                $status = 'missing';
            }

            $items[] = array(
                'name'      => $e,
                'display'   => $display,
                'is_dir'    => $is_dir,
                'container' => $container,
                'size'      => $is_dir ? 0 : (int) filesize( $full ),
                'time'      => $parsed ? $parsed[0] : (int) filemtime( $full ),
                'full'      => $full,
                'status'    => $status,
            );
        }
    }

    usort( $items, function( $a, $b ) {
        if ( $a['is_dir'] !== $b['is_dir'] ) return $a['is_dir'] ? -1 : 1;
        return strnatcasecmp( $a['display'], $b['display'] );
    } );

    $crumbs = riict_folders_breadcrumb( $current, $root );
    $base   = remove_query_arg( array( 'fmsg', 'fok', 'fskip' ) );
    ?>
    <div class="riict-folders-browser riict-versions-view"<?php echo $anchor ? ' id="' . esc_attr( $anchor ) . '"' : ''; ?>>

        <?php if ( $args['title'] ) : ?>
            <h3 class="riict-folders-heading">📂 <?php echo esc_html( $args['title'] ); ?></h3>
        <?php endif; ?>

        <div class="riict-folders-breadcrumb">
            <?php if ( $args['back_url'] ) : ?>
                <a href="<?php echo esc_url( $args['back_url'] ); ?>"><?php esc_html_e( '📂 File store', 'riict-intranet' ); ?></a>
                <span class="riict-folders-crumb-sep">/</span>
            <?php endif; ?>
            <?php foreach ( $crumbs as $i => $crumb ) : ?>
                <?php if ( $i > 0 ) : ?><span class="riict-folders-crumb-sep">/</span><?php endif; ?>
                <?php if ( $crumb['current'] ) : ?>
                    <span class="riict-folders-crumb-active"><?php echo esc_html( $crumb['name'] ); ?></span>
                <?php else : ?>
                    <a href="<?php echo esc_url( add_query_arg( array( 'folder' => $crumb['path'], 'fver' => $source ), $base ) . $frag ); ?>"><?php echo esc_html( $crumb['name'] ); ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <?php riict_versions_render_switcher( $current, $anchor, $source ); ?>

        <div class="riict-versions-info">
            <?php if ( $is_trash ) : ?>
                <?php echo wp_kses_post( sprintf( /* translators: %d: number of days */ _n( '<strong>🗑️ Recycle bin</strong> – deleted items from this folder. They are removed permanently after %d day.', '<strong>🗑️ Recycle bin</strong> – deleted items from this folder. They are removed permanently after %d days.', riict_versions_days(), 'riict-intranet' ), intval( riict_versions_days() ) ) ); ?>
            <?php else : ?>
                <strong>🕘 <?php echo esc_html( riict_versions_label( $source ) ); ?></strong> <?php esc_html_e( '– this is how the folder looked at that time. Restored files never overwrite anything: if the file already exists, it is saved as “…-wiederhergestellt”.', 'riict-intranet' ); ?>
            <?php endif; ?>
        </div>

        <?php if ( empty( $items ) ) : ?>
            <div class="riict-folders-empty">
                <?php echo $is_trash ? esc_html__( 'The recycle bin is empty for this folder.', 'riict-intranet' ) : ( ( $path && is_dir( $path ) ) ? esc_html__( 'This folder was empty at that time.', 'riict-intranet' ) : esc_html__( 'This folder did not exist at that time.', 'riict-intranet' ) ); ?>
            </div>
        <?php else : ?>
            <div class="riict-folders-list">
                <?php foreach ( $items as $item ) :
                    $sub_rel = $current . '/' . $item['name']; ?>
                    <div class="riict-folders-item">
                        <div class="riict-folders-item-icon">
                            <?php echo esc_html( $item['is_dir'] ? '📁' : riict_file_icon( $item['display'] ) ); ?>
                        </div>

                        <?php if ( $item['is_dir'] && ( ! $is_trash || $item['container'] ) ) : ?>
                            <a href="<?php echo esc_url( add_query_arg( array( 'folder' => $sub_rel, 'fver' => $source ), $base ) . $frag ); ?>" class="riict-folders-item-link">
                                <span class="riict-folders-item-name"><?php echo esc_html( $item['display'] ); ?></span>
                            </a>
                        <?php elseif ( $item['is_dir'] ) : ?>
                            <span class="riict-folders-item-link">
                                <span class="riict-folders-item-name"><?php echo esc_html( $item['display'] ); ?></span>
                            </span>
                        <?php else : ?>
                            <a href="<?php echo esc_url( add_query_arg( 'riict_ver', $source, riict_folder_download_url( $sub_rel ) ) ); ?>" class="riict-folders-item-link"<?php if ( function_exists( 'riict_viewer_attrs_e' ) ) { riict_viewer_attrs_e( riict_viewer_attr_list( $sub_rel, $item['display'], $source ) ); } ?>>
                                <span class="riict-folders-item-name"><?php echo esc_html( $item['display'] ); ?></span>
                            </a>
                        <?php endif; ?>

                        <?php if ( $item['status'] === 'missing' ) : ?>
                            <span class="riict-versions-badge riict-versions-badge-missing"><?php esc_html_e( 'deleted', 'riict-intranet' ); ?></span>
                        <?php elseif ( $item['status'] === 'changed' ) : ?>
                            <span class="riict-versions-badge riict-versions-badge-changed">abweichend</span>
                        <?php endif; ?>

                        <div class="riict-folders-item-meta">
                            <?php if ( $item['is_dir'] ) : ?>
                                <span><?php echo intval( riict_count_items( $item['full'] ) ); ?> <?php esc_html_e( 'Elements', 'riict-intranet' ); ?></span>
                            <?php else : ?>
                                <span><?php echo esc_html( riict_format_size( $item['size'] ) ); ?></span>
                            <?php endif; ?>
                            <span><?php echo $is_trash ? esc_html( __( 'deleted', 'riict-intranet' ) . ' ' ) : ''; ?><?php echo esc_html( date_i18n( 'd.m.Y H:i', $item['time'] ) ); ?></span>
                        </div>

                        <?php if ( $can_write && ! $item['container'] ) : ?>
                            <form method="post" class="riict-versions-restore">
                                <input type="hidden" name="riict_folder_action" value="restore_version">
                                <input type="hidden" name="source" value="<?php echo esc_attr( $source ); ?>">
                                <input type="hidden" name="folder" value="<?php echo esc_attr( $current ); ?>">
                                <input type="hidden" name="item" value="<?php echo esc_attr( $item['name'] ); ?>">
                                <input type="hidden" name="riict_folder_anchor" value="<?php echo esc_attr( $anchor ); ?>">
                                <?php wp_nonce_field( 'riict_folders', 'riict_folder_nonce' ); ?>
                                <button type="submit" class="riict-versions-restore-btn" title="<?php esc_attr_e( 'Restore to the current folder', 'riict-intranet' ); ?>"><?php esc_html_e( '↩️ Restore', 'riict-intranet' ); ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
    if ( function_exists( 'riict_viewer_assets' ) ) riict_viewer_assets();
}


/* ==================================================================
 * 8. ADMIN-TAB (Ordner)
 * ================================================================== */

function riict_versions_admin_ui() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $days  = riict_versions_days();
    $hour  = (int) ( riict_get_settings()['snapshot_hour'] ?? 2 );
    $snaps = riict_versions_list();
    $last  = get_option( 'riict_snapshot_last', array() );
    $next  = wp_next_scheduled( 'riict_daily_snapshot' );
    ?>
    <h2 class="riict-admin-heading" style="margin-top:30px;"><?php esc_html_e( '🕘 Previous versions & recycle bin', 'riict-intranet' ); ?></h2>

    <?php if ( ! $days ) : ?>
        <div class="riict-admin-notice riict-admin-warn">
            <?php esc_html_e( 'Disabled – deleted files are gone immediately. Enable it in the “Settings” tab under “Previous versions”.', 'riict-intranet' ); ?>
        </div>
        <?php return; ?>
    <?php endif; ?>

    <p class="riict-admin-desc">
        <?php esc_html_e( 'Every night at approx.', 'riict-intranet' ); ?> <?php echo esc_html( sprintf( '%02d:05', $hour ) ); ?> <?php esc_html_e( 'the state of the whole file store is saved. Snapshots and recycle bin are kept for', 'riict-intranet' ); ?> <?php echo intval( $days ); ?> <?php esc_html_e( 'days. Users restore files themselves – in the file browser under “Recycle bin” or “Previous state”.', 'riict-intranet' ); ?>
        <?php if ( $next ) : ?><br><?php esc_html_e( 'Next run:', 'riict-intranet' ); ?> <strong><?php echo esc_html( wp_date( 'd.m.Y H:i', $next ) ); ?></strong><?php endif; ?>
    </p>

    <?php if ( ! empty( $last ) ) : ?>
        <?php if ( ! empty( $last['copies'] ) && empty( $last['links'] ) && ! empty( $last['files'] ) ) : ?>
            <div class="riict-admin-notice riict-admin-warn">
                <?php esc_html_e( 'The server does not support hard links, so every snapshot uses additional disk space (unchanged files are still copied only once per day). Please keep an eye on disk space or shorten the retention period.', 'riict-intranet' ); ?>
            </div>
        <?php endif; ?>
        <?php if ( ! empty( $last['errors'] ) ) : ?>
            <div class="riict-admin-notice riict-admin-error">
                <?php esc_html_e( 'During the last snapshot,', 'riict-intranet' ); ?> <?php echo intval( $last['errors'] ); ?> <?php esc_html_e( 'element(s) could not be saved (check write permissions/disk space).', 'riict-intranet' ); ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <form method="post" class="riict-admin-inline-form">
        <input type="hidden" name="riict_admin_action" value="snapshot_now">
        <?php riict_admin_nonce_field(); ?>
        <button type="submit" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '📸 Create snapshot now', 'riict-intranet' ); ?></button>
    </form>

    <?php if ( empty( $snaps ) ) : ?>
        <div class="riict-admin-empty"><?php esc_html_e( 'No snapshot yet.', 'riict-intranet' ); ?></div>
    <?php else : ?>
        <table class="riict-admin-table">
            <thead><tr><th><?php esc_html_e( 'Snapshot', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Removed on', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
            <?php foreach ( $snaps as $s ) :
                $ts = riict_versions_snapshot_ts( $s ); ?>
                <tr>
                    <td><strong><?php echo esc_html( riict_versions_label( $s ) ); ?></strong></td>
                    <td><?php echo $ts ? esc_html( wp_date( 'd.m.Y', $ts + ( $days + 1 ) * DAY_IN_SECONDS ) ) : '—'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ( ! empty( $last['time'] ) ) : ?>
        <p class="riict-admin-hint" style="margin-top:10px;">
            <?php esc_html_e( 'Last run:', 'riict-intranet' ); ?> <?php echo esc_html( wp_date( 'd.m.Y H:i', $last['time'] ) ); ?> ·
            <?php echo intval( $last['files'] ); ?> <?php esc_html_e( 'files ·', 'riict-intranet' ); ?>
            <?php echo intval( $last['links'] ); ?> <?php esc_html_e( 'linked,', 'riict-intranet' ); ?> <?php echo intval( $last['copies'] ); ?> <?php esc_html_e( 'copied ·', 'riict-intranet' ); ?>
            <?php echo esc_html( $last['seconds'] ); ?> s
        </p>
    <?php endif; ?>

    <p class="riict-admin-hint">
        <?php esc_html_e( 'WordPress only runs scheduled tasks when the website is visited. For reliable nightly snapshots, a server cron job is recommended (e.g. in Plesk under “Scheduled Tasks”) that every 15 minutes calls', 'riict-intranet' ); ?>
        <code><?php echo esc_html( site_url( 'wp-cron.php' ) ); ?></code> <?php esc_html_e( '. Personal folders are included in the snapshots but stay just as private as in the current state.', 'riict-intranet' ); ?>
    </p>
    <?php
}
