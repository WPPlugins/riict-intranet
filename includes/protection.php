<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Prüft ob eine Seite öffentlich ist
 */
function riict_is_public_page() {
    $public_ids = get_option( 'riict_public_pages', '' );
    if ( empty( $public_ids ) ) {
        return false;
    }
    $ids = array_filter( array_map( 'absint', explode( ',', $public_ids ) ) );
    if ( empty( $ids ) ) {
        return false;
    }
    return is_page( $ids );
}

/**
 * Prüft ob wir uns auf der Login-Seite befinden
 */
function riict_is_login_page() {
    $settings = riict_get_settings();

    // wp-login.php
    if ( isset( $GLOBALS['pagenow'] ) && $GLOBALS['pagenow'] === 'wp-login.php' ) {
        return true;
    }

    // Eigene Login-Seite
    if ( ! empty( $settings['login_page'] ) && is_page( $settings['login_page'] ) ) {
        return true;
    }

    return false;
}

/**
 * Intranet-Schutz
 */
function riict_protect_site() {
    // Login-Seite nie schützen
    if ( riict_is_login_page() ) {
        return;
    }

    // Öffentliche Seiten nicht schützen
    if ( riict_is_public_page() ) {
        return;
    }

    // Öffentliche Beiträge nicht schützen
    if ( is_singular( array( 'riict_document', 'riict_news' ) ) ) {
        $zugriff = get_post_meta( get_queried_object_id(), '_riict_zugriff', true );
        if ( $zugriff === 'oeffentlich' ) {
            return;
        }
    }

    // Admin-Bereich nicht schützen
    if ( is_admin() ) {
        return;
    }

    // AJAX nicht schützen
    if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
        return;
    }

    // REST API und Cron nicht schützen
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
        return;
    }
    if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
        return;
    }

    // Nicht eingeloggte → Weiterleitung zur eigenen Login-Seite
    if ( ! is_user_logged_in() ) {
        $login_url = riict_login_page_url();

        // Aktuelle URL sicher aus WordPress ableiten (kein $_SERVER['HTTP_HOST'])
        $current = home_url( add_query_arg( array() ) );

        $login_url = add_query_arg( 'redirect_to', urlencode( $current ), $login_url );
        wp_safe_redirect( $login_url );
        exit;
    }
}
add_action( 'template_redirect', 'riict_protect_site' );

/**
 * Geschützte Inhalte: Einzelansicht prüfen
 */
function riict_protect_singular() {
    if ( ! is_singular( array( 'riict_document', 'riict_news' ) ) ) {
        return;
    }

    $post_id = get_queried_object_id();
    $zugriff = get_post_meta( $post_id, '_riict_zugriff', true );

    // Öffentliche Beiträge nie schützen
    if ( $zugriff === 'oeffentlich' ) {
        return;
    }

    if ( riict_user_can_view( $post_id ) ) {
        return;
    }

    wp_die( esc_html__( 'You do not have permission to view this content.', 'riict-intranet' ), esc_html__( 'No access', 'riict-intranet' ), array( 'response' => 403 ) );
}
add_action( 'template_redirect', 'riict_protect_singular', 20 );


/* ==================================================================
 * ARCHIVE / SUCHE FILTERN
 *
 * Ersetzt die frühere Kombination aus pre_get_posts (meta_query) und
 * posts_where. Die alte Lösung hatte drei Probleme:
 *   1. die meta_query wurde auch auf normale Seiten/Beiträge in der
 *      Suche angewendet und hat diese ausgeblendet
 *   2. es wurde nur EINE Abteilung des Benutzers berücksichtigt
 *   3. die OR-Bedingung für private Beiträge hat wegen der
 *      Operator-Rangfolge den post_status umgangen (Entwürfe/Papierkorb
 *      konnten auftauchen)
 * ================================================================== */

function riict_restrict_posts_where( $where, $query ) {
    global $wpdb;

    if ( is_admin() || ! $query->is_main_query() ) {
        return $where;
    }
    if ( current_user_can( 'manage_options' ) ) {
        return $where;
    }
    if ( ! $query->is_search()
        && ! $query->is_home()
        && ! $query->is_feed()
        && ! $query->is_post_type_archive( array( 'riict_document', 'riict_news' ) ) ) {
        return $where;
    }

    $meta_exists = function( $value ) use ( $wpdb ) {
        return $wpdb->prepare(
            "EXISTS ( SELECT 1 FROM {$wpdb->postmeta} rm WHERE rm.post_id = {$wpdb->posts}.ID AND rm.meta_key = '_riict_zugriff' AND rm.meta_value = %s )",
            $value
        );
    };

    $allowed   = array();
    $allowed[] = $meta_exists( 'oeffentlich' );

    if ( is_user_logged_in() ) {
        // Alle Mitarbeiter
        $allowed[] = $meta_exists( 'alle' );

        // Kein Wert gesetzt = alle Mitarbeiter (Legacy)
        $allowed[] = "NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} rm WHERE rm.post_id = {$wpdb->posts}.ID AND rm.meta_key = '_riict_zugriff' )";

        // Eigene Beiträge (inkl. privat)
        $allowed[] = $wpdb->prepare( "{$wpdb->posts}.post_author = %d", get_current_user_id() );

        // Alle Abteilungen des Benutzers
        foreach ( riict_get_user_abts( wp_get_current_user() ) as $abt_key => $abt_name ) {
            $allowed[] = $wpdb->prepare(
                "EXISTS (
                    SELECT 1 FROM {$wpdb->postmeta} rz
                    INNER JOIN {$wpdb->postmeta} ra ON ra.post_id = rz.post_id AND ra.meta_key = '_riict_abteilung'
                    WHERE rz.post_id = {$wpdb->posts}.ID AND rz.meta_key = '_riict_zugriff' AND rz.meta_value = 'abteilung'
                    AND ra.meta_value = %s
                )",
                $abt_key
            );
        }
    }

    // Nur die Intranet-Typen einschränken, alles andere unberührt lassen
    $where .= " AND ( {$wpdb->posts}.post_type NOT IN ( 'riict_document', 'riict_news' ) OR ( " . implode( ' OR ', $allowed ) . " ) )";

    return $where;
}
add_filter( 'posts_where', 'riict_restrict_posts_where', 10, 2 );


/* ==================================================================
 * ADMIN-BAR NUR FÜR ADMINISTRATOREN
 * ================================================================== */

function riict_hide_admin_bar( $show ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        return false;
    }
    return $show;
}
add_filter( 'show_admin_bar', 'riict_hide_admin_bar' );
