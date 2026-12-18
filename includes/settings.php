<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * 1. EINSTELLUNGEN LESEN
 * ================================================================== */

function riict_get_settings() {
    return wp_parse_args( get_option( 'riict_settings', array() ), array(
        'dashboard_page'       => 0,
        'form_page'            => 0,
        'login_page'           => 0,
        'admin_page'           => 0,
        'survey_page'          => 0,
        'folders_page'         => 0,
        'user_pages'           => 1,       // Benutzerseiten automatisch erstellen
        'user_page_visibility' => 'self',  // 'self' oder 'all'
        'abt_pages'            => 1,       // Abteilungsseiten automatisch erstellen
        'art_pages'            => 1,       // Seiten für die Arten automatisch erstellen
        'art_menu'             => 1,       // Seiten der Arten ins Menü aufnehmen
        'btn_colors'           => array(), // eigene Button-Farben (leer = Standard)
        'survey_roles'         => 'editor', // wer darf Formulare erstellen: admin|editor|all
        'takeover_minutes'     => 60,      // Dauer einer Ordner-Übernahme
        'takeover_notify'      => 1,       // Benutzer per E-Mail informieren
        'office_links'         => 0,       // "In Office öffnen"-Links anzeigen
        'viewer'               => 1,       // Dateivorschau im Dateibrowser
        'soffice_path'         => '',      // eigener Pfad zu LibreOffice (leer = automatisch)
        'drawio_url'           => '',      // eigene draw.io-Installation (leer = embed.diagrams.net)
        'admin_all_abt'        => 0,       // Admins sehen ALLE Abteilungsablagen (sonst nur eigene)
        'use_fpb'              => 1,       // Drag-&-Drop-Editor (Frontend Page Builder) verwenden
        'snapshot_days'        => 7,       // Vorherige Versionen + Papierkorb: Aufbewahrung in Tagen (0 = aus, max. 14)
        'post_mails'           => '',      // Info-Mail bei neuen Beiträgen: '' | 'instant' | 'daily'
        'snapshot_hour'        => 2,       // Uhrzeit der nächtlichen Sicherung
    ));
}

/**
 * Einstellungen speichern, ohne nicht übermittelte Werte zu verlieren.
 */
function riict_update_settings( $new ) {
    $settings = riict_get_settings();
    $settings = array_merge( $settings, (array) $new );
    update_option( 'riict_settings', $settings );
    return $settings;
}

function riict_folders_page_url() {
    $settings = riict_get_settings();
    if ( ! empty( $settings['folders_page'] ) ) {
        $url = get_permalink( $settings['folders_page'] );
        if ( $url && ! is_wp_error( $url ) && get_post_status( $settings['folders_page'] ) !== 'trash' ) {
            return $url;
        }
    }
    return '';
}

function riict_dashboard_url() {
    $settings = riict_get_settings();
    if ( ! empty( $settings['dashboard_page'] ) ) {
        $url = get_permalink( $settings['dashboard_page'] );
        if ( $url && ! is_wp_error( $url ) && get_post_status( $settings['dashboard_page'] ) !== 'trash' ) {
            return $url;
        }
    }
    return home_url( '/' );
}

function riict_form_url() {
    $settings = riict_get_settings();
    if ( ! empty( $settings['form_page'] ) ) {
        $url = get_permalink( $settings['form_page'] );
        if ( $url && ! is_wp_error( $url ) && get_post_status( $settings['form_page'] ) !== 'trash' ) {
            return $url;
        }
    }
    return '';
}

function riict_login_page_url() {
    $settings = riict_get_settings();
    if ( ! empty( $settings['login_page'] ) ) {
        $url = get_permalink( $settings['login_page'] );
        if ( $url && ! is_wp_error( $url ) && get_post_status( $settings['login_page'] ) !== 'trash' ) {
            return $url;
        }
    }
    return wp_login_url();
}

function riict_admin_page_url() {
    $settings = riict_get_settings();
    if ( ! empty( $settings['admin_page'] ) ) {
        $url = get_permalink( $settings['admin_page'] );
        if ( $url && ! is_wp_error( $url ) && get_post_status( $settings['admin_page'] ) !== 'trash' ) {
            return $url;
        }
    }
    return admin_url( 'edit.php?post_type=riict_document&page=riict-benutzer' );
}

function riict_survey_page_url() {
    $settings = riict_get_settings();
    if ( ! empty( $settings['survey_page'] ) ) {
        $url = get_permalink( $settings['survey_page'] );
        if ( $url && ! is_wp_error( $url ) && get_post_status( $settings['survey_page'] ) !== 'trash' ) {
            return $url;
        }
    }
    return '';
}

/* ==================================================================
 * 2. ABTEILUNGEN & ARTEN
 * ================================================================== */

function riict_get_abteilungen() {
    $abt = get_option( 'riict_abteilungen', array() );
    return is_array( $abt ) ? $abt : array();
}

function riict_get_arten() {
    $arten = get_option( 'riict_arten' );
    if ( ! is_array( $arten ) ) {
        $arten = array(
            'news'    => __( 'News', 'riict-intranet' ),
            'bericht' => __( 'Article', 'riict-intranet' ),
            'report'  => __( 'Report', 'riict-intranet' ),
        );
        add_option( 'riict_arten', $arten );
    }
    return $arten;
}

function riict_abt_role( $key ) {
    return 'riict_abt_' . $key;
}

/**
 * Ist der Benutzer tatsächlich Mitglied der Abteilung?
 * Geprüft wird direkt die Rollenliste des Benutzers – NICHT über
 * current_user_can(), da Rollen-Namen dort nicht zuverlässig sind
 * (Multisite, Rollen-Plugins, Filter auf user_has_cap).
 */
function riict_user_is_abt_member( $key, $user = null ) {
    $key = sanitize_key( $key );
    if ( $key === '' ) return false;
    if ( ! $user ) $user = wp_get_current_user();
    if ( ! $user || empty( $user->ID ) ) return false;
    return in_array( riict_abt_role( $key ), (array) $user->roles, true );
}

/**
 * Lesezugriff auf BEITRÄGE einer Abteilung (Administratoren immer).
 */
function riict_user_in_abteilung( $key ) {
    if ( current_user_can( 'manage_options' ) ) return true;
    return riict_user_is_abt_member( $key );
}

/**
 * Zugriff auf die DATEIABLAGE und die Navigation einer Abteilung.
 * Nur Mitglieder. Administratoren nur, wenn das in den Einstellungen
 * ausdrücklich erlaubt ist ("admin_all_abt").
 */
function riict_user_can_access_abteilung( $key ) {
    if ( ! is_user_logged_in() ) return false;
    if ( riict_user_is_abt_member( $key ) ) return true;
    return current_user_can( 'manage_options' ) && ! empty( riict_get_settings()['admin_all_abt'] );
}

/**
 * Nur die Abteilungen, auf die der aktuelle Benutzer Zugriff hat.
 */
function riict_get_accessible_abteilungen() {
    $out = array();
    foreach ( riict_get_abteilungen() as $key => $name ) {
        if ( riict_user_can_access_abteilung( $key ) ) {
            $out[ $key ] = $name;
        }
    }
    return $out;
}

function riict_get_user_abteilung() {
    $user = wp_get_current_user();
    if ( ! $user->ID ) return '';
    foreach ( riict_get_abteilungen() as $key => $name ) {
        if ( in_array( riict_abt_role( $key ), (array) $user->roles, true ) ) {
            return $key;
        }
    }
    return '';
}

function riict_user_can_view( $post_id ) {
    $zugriff = get_post_meta( $post_id, '_riict_zugriff', true );

    if ( $zugriff === 'oeffentlich' ) return true;
    if ( current_user_can( 'manage_options' ) ) return true;
    if ( $zugriff === 'privat' ) {
        $post = get_post( $post_id );
        return $post && get_current_user_id() == $post->post_author;
    }
    if ( $zugriff !== 'abteilung' ) return is_user_logged_in();
    $abt = get_post_meta( $post_id, '_riict_abteilung', true );
    if ( ! $abt ) return is_user_logged_in();
    return riict_user_is_abt_member( $abt );
}

/* ==================================================================
 * 3. BENUTZER-HELPER
 * ================================================================== */

function riict_get_main_role( $user ) {
    global $wp_roles;
    if ( ! $wp_roles ) $wp_roles = new WP_Roles();
    $all_roles  = array_keys( $wp_roles->roles );
    $user_roles = array_intersect( (array) $user->roles, $all_roles );
    $main_roles = array_filter( $user_roles, function( $r ) {
        return strpos( $r, 'riict_abt_' ) !== 0;
    });
    if ( ! empty( $main_roles ) ) return reset( $main_roles );
    return 'subscriber';
}

/**
 * Abteilungs-Rolle vor dem Löschen von allen Benutzern entfernen,
 * damit keine "verwaisten" Rollen zurückbleiben.
 */
function riict_remove_abteilung_role_from_users( $key ) {
    $role  = riict_abt_role( $key );
    $users = get_users( array( 'role' => $role, 'number' => 1000 ) );
    foreach ( $users as $u ) {
        $u->remove_role( $role );
    }
}

/**
 * Hauptrolle validieren: Abteilungs-Rollen sind keine Hauptrollen und
 * nicht existierende Rollen werden auf "subscriber" zurückgesetzt.
 */
/* ==================================================================
 * BERECHTIGUNGEN: FORMULARE / UMFRAGEN
 *
 * Bisher waren Formulare fest auf Administratoren beschränkt.
 * Jetzt über die Einstellungen steuerbar.
 * ================================================================== */

/**
 * Darf der Benutzer Formulare erstellen, bearbeiten und löschen?
 */
function riict_can_manage_surveys() {
    if ( ! is_user_logged_in() ) return false;
    if ( current_user_can( 'manage_options' ) ) return true;

    $mode = riict_get_settings()['survey_roles'] ?? 'editor';

    if ( $mode === 'all' ) {
        return true;
    }
    if ( $mode === 'editor' ) {
        // Redakteure und höher
        return current_user_can( 'edit_others_posts' );
    }
    return false; // 'admin'
}

/**
 * Darf der Benutzer die Auswertung sehen und exportieren?
 */
function riict_can_view_survey_results() {
    return riict_can_manage_surveys();
}

function riict_validate_main_role( $role ) {
    $role = sanitize_key( $role );
    if ( strpos( $role, 'riict_abt_' ) === 0 ) {
        return 'subscriber';
    }
    if ( ! get_role( $role ) ) {
        return 'subscriber';
    }
    return $role;
}

function riict_get_user_abts( $user ) {
    $abts = array();
    foreach ( riict_get_abteilungen() as $key => $name ) {
        if ( in_array( riict_abt_role( $key ), (array) $user->roles, true ) ) {
            $abts[ $key ] = $name;
        }
    }
    return $abts;
}

/* ==================================================================
 * 4. SHORTCODES
 * ================================================================== */

function riict_admin_link_shortcode( $atts ) {
    if ( ! current_user_can( 'manage_options' ) ) return '';
    $atts = shortcode_atts( array( 'text' => __( '⚙️ Administration', 'riict-intranet' ), 'class' => '' ), $atts, 'riict_admin_link' );
    $url = riict_admin_page_url();
    $class_attr = ! empty( $atts['class'] ) ? ' class="' . esc_attr( $atts['class'] ) . '"' : '';
    return '<a href="' . esc_url( $url ) . '"' . $class_attr . ' title="' . esc_attr__( 'Administration', 'riict-intranet' ) . '">' . esc_html( $atts['text'] ) . '</a>';
}
add_shortcode( 'riict_admin_link', 'riict_admin_link_shortcode' );

/* ==================================================================
 * 5. MENÜ-EINTRÄGE
 * ================================================================== */

function riict_settings_menu() {
    add_submenu_page(
        'edit.php?post_type=riict_document',
        __( 'Settings & documentation', 'riict-intranet' ),
        __( 'Settings & documentation', 'riict-intranet' ),
        'manage_options',
        'riict-einstellungen',
        'riict_render_settings_page'
    );
    add_submenu_page(
        'edit.php?post_type=riict_document',
        __( 'Public pages', 'riict-intranet' ),
        __( 'Public pages', 'riict-intranet' ),
        'manage_options',
        'riict-public-pages',
        'riict_render_public_pages_page'
    );
}
add_action( 'admin_menu', 'riict_settings_menu' );

/* ==================================================================
 * 6. EINSTELLUNGEN SPEICHERN (BACKEND)
 * ================================================================== */

function riict_process_settings() {
    if ( ! isset( $_POST['riict_action'] ) ) return;
    if ( ! current_user_can( 'manage_options' ) ) return;
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_nonce'] ?? '' ) ), 'riict_settings' ) ) return;

    $action = sanitize_key( $_POST['riict_action'] );
    $msg    = '';

    if ( $action === 'save_pages' ) {
        riict_update_settings( array(
            'dashboard_page'       => absint( $_POST['dashboard_page'] ?? 0 ),
            'form_page'            => absint( $_POST['form_page'] ?? 0 ),
            'login_page'           => absint( $_POST['login_page'] ?? 0 ),
            'admin_page'           => absint( $_POST['admin_page'] ?? 0 ),
            'survey_page'          => absint( $_POST['survey_page'] ?? 0 ),
            'folders_page'         => absint( $_POST['folders_page'] ?? 0 ),
            'abt_pages'            => empty( $_POST['abt_pages'] ) ? 0 : 1,
            'art_pages'            => empty( $_POST['art_pages'] ) ? 0 : 1,
            'art_menu'             => empty( $_POST['art_menu'] ) ? 0 : 1,
            'btn_colors'           => riict_button_colors_from_post(),
            'user_pages'           => empty( $_POST['user_pages'] ) ? 0 : 1,
            'user_page_visibility' => ( sanitize_key( $_POST['user_page_visibility'] ?? 'self' ) === 'all' ) ? 'all' : 'self',
            'survey_roles'         => in_array( sanitize_key( $_POST['survey_roles'] ?? 'editor' ), array( 'admin', 'editor', 'all' ), true ) ? sanitize_key( $_POST['survey_roles'] ) : 'editor',
            'takeover_minutes'     => max( 5, min( 1440, absint( $_POST['takeover_minutes'] ?? 60 ) ) ),
            'takeover_notify'      => empty( $_POST['takeover_notify'] ) ? 0 : 1,
            'office_links'         => empty( $_POST['office_links'] ) ? 0 : 1,
            'viewer'               => empty( $_POST['viewer'] ) ? 0 : 1,
            'soffice_path'         => preg_replace( '#[^A-Za-z0-9_./\- ]#', '', sanitize_text_field( wp_unslash( $_POST['soffice_path'] ?? '' ) ) ),
            'drawio_url'           => trim( esc_url_raw( wp_unslash( $_POST['drawio_url'] ?? '' ) ) ),
            'admin_all_abt'        => empty( $_POST['admin_all_abt'] ) ? 0 : 1,
            'use_fpb'              => empty( $_POST['use_fpb'] ) ? 0 : 1,
            'snapshot_days'        => max( 0, min( 14, absint( $_POST['snapshot_days'] ?? 7 ) ) ),
            'snapshot_hour'        => max( 0, min( 23, absint( $_POST['snapshot_hour'] ?? 2 ) ) ),
            'post_mails'           => in_array( sanitize_key( $_POST['post_mails'] ?? '' ), array( 'instant', 'daily' ), true ) ? sanitize_key( $_POST['post_mails'] ) : '',
        ) + ( function_exists( 'riict_mail_settings_from_post' ) ? riict_mail_settings_from_post() : array() ) );
        $msg = 'pages_saved';
    }

    elseif ( $action === 'save_license' ) {
        $key = trim( sanitize_textarea_field( wp_unslash( $_POST['riict_license_key'] ?? '' ) ) );
        $key = preg_replace( '/\s+/', '', $key );
        update_option( 'riict_license_key', $key );
        riict_license_flush();
        $lic = riict_license_status();
        $msg = ! empty( $lic['ok'] ) ? 'license_saved' : 'license_rejected';
    }

    elseif ( $action === 'generate_pages' ) {
        riict_folders_ensure_all();
        if ( riict_get_settings()['abt_pages'] ) {
            riict_abt_page_ensure_all();
        }
        riict_art_page_ensure_all();
        if ( riict_user_pages_enabled() ) {
            riict_user_page_ensure_all();
        }
        $msg = 'pages_generated';
    }

    elseif ( $action === 'add_abteilung' ) {
        $name = sanitize_text_field( wp_unslash( $_POST['new_abteilung'] ?? '' ) );
        if ( empty( $name ) ) { $msg = 'empty'; }
        else {
            $key = sanitize_key( $name );
            if ( empty( $key ) ) $key = 'abt-' . substr( md5( $name ), 0, 6 );
            $abt = riict_get_abteilungen();
            if ( isset( $abt[ $key ] ) ) { $msg = 'abt_exists'; }
            else {
                add_role( riict_abt_role( $key ), ( __( 'Department:', 'riict-intranet' ) . ' ' ) . $name, array( 'read' => true ) );
                $abt[ $key ] = $name;
                update_option( 'riict_abteilungen', $abt );

                // Ordner + Abteilungsseite anlegen
                do_action( 'riict_abteilung_created', $key, $name );
                $msg = 'abt_added';
            }
        }
    }

    elseif ( $action === 'delete_abteilung' ) {
        $key = sanitize_key( $_POST['delete_key'] ?? '' );
        $abt = riict_get_abteilungen();
        if ( $key && isset( $abt[ $key ] ) ) {
            unset( $abt[ $key ] );
            update_option( 'riict_abteilungen', $abt );

            // Rolle zuerst von allen Benutzern entfernen
            riict_remove_abteilung_role_from_users( $key );
            remove_role( riict_abt_role( $key ) );

            // Seite in den Papierkorb, Ordner archivieren
            do_action( 'riict_abteilung_deleted', $key );
            $msg = 'abt_deleted';
        }
    }

    elseif ( $action === 'add_art' ) {
        $name = sanitize_text_field( wp_unslash( $_POST['new_art'] ?? '' ) );
        if ( empty( $name ) ) { $msg = 'empty'; }
        else {
            $key = sanitize_key( $name );
            if ( empty( $key ) ) $key = 'art-' . substr( md5( $name ), 0, 6 );
            $arten = riict_get_arten();
            if ( isset( $arten[ $key ] ) ) { $msg = 'art_exists'; }
            else {
                $arten[ $key ] = $name;
                update_option( 'riict_arten', $arten );
                $msg = 'art_added';
            }
        }
    }

    elseif ( $action === 'delete_art' ) {
        $key = sanitize_key( $_POST['delete_key'] ?? '' );
        $arten = riict_get_arten();
        if ( $key && isset( $arten[ $key ] ) ) {
            unset( $arten[ $key ] );
            update_option( 'riict_arten', $arten );
            $msg = 'art_deleted';
        }
    }

    if ( $msg ) {
        wp_safe_redirect( admin_url( 'edit.php?post_type=riict_document&page=riict-einstellungen&msg=' . $msg ) );
        exit;
    }
}
add_action( 'admin_init', 'riict_process_settings' );

/* ==================================================================
 * 7. ÖFFENTLICHE SEITEN SPEICHERN
 * ================================================================== */

function riict_process_public_pages() {
    if ( ! isset( $_POST['riict_public_action'] ) || $_POST['riict_public_action'] !== 'save' ) return;
    if ( ! current_user_can( 'manage_options' ) ) return;
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_nonce'] ?? '' ) ), 'riict_public' ) ) return;

    $ids = array();
    if ( isset( $_POST['public_ids'] ) && is_array( $_POST['public_ids'] ) ) {
        $ids = array_filter( array_map( 'absint', $_POST['public_ids'] ) );
    }
    update_option( 'riict_public_pages', implode( ',', $ids ) );
    wp_safe_redirect( admin_url( 'edit.php?post_type=riict_document&page=riict-public-pages&msg=saved' ) );
    exit;
}
add_action( 'admin_init', 'riict_process_public_pages' );

/* ==================================================================
 * 8. USER-BAR
 * ================================================================== */

function riict_render_user_bar() {
    if ( ! is_user_logged_in() ) return '';

    $user     = wp_get_current_user();
    $abt_key  = riict_get_user_abteilung();
    $abt_name = '';
    $is_admin = current_user_can( 'manage_options' );

    if ( $abt_key ) {
        $abt = riict_get_abteilungen();
        if ( isset( $abt[ $abt_key ] ) ) $abt_name = $abt[ $abt_key ];
    }

    ob_start();
    ?>
    <div class="riict-user-bar">
        <div class="riict-user-bar-inner">
            <div class="riict-user-bar-left">
                <span class="riict-user-bar-avatar"><?php echo get_avatar( $user->ID, 28 ); ?></span>
                <span class="riict-user-bar-name"><?php echo esc_html( $user->display_name ); ?></span>
                <?php if ( $abt_name ) : ?><span class="riict-user-bar-abt"><?php echo esc_html( $abt_name ); ?></span><?php endif; ?>
            </div>
            <div class="riict-user-bar-right">
                <a href="<?php echo esc_url( riict_dashboard_url() ); ?>" class="riict-user-bar-link" title="<?php esc_attr_e( 'Dashboard', 'riict-intranet' ); ?>">🏠</a>
                <?php $form = riict_form_url(); if ( $form ) : ?>
                    <a href="<?php echo esc_url( $form ); ?>" class="riict-user-bar-link" title="<?php esc_attr_e( 'New post', 'riict-intranet' ); ?>">➕</a>
                <?php endif; ?>
                <?php $mail_url = function_exists( 'riict_mail_page_url' ) ? riict_mail_page_url() : ''; if ( $mail_url ) : ?>
                    <a href="<?php echo esc_url( $mail_url ); ?>" class="riict-user-bar-link" title="<?php esc_attr_e( 'E-mail', 'riict-intranet' ); ?>">✉️</a>
                <?php endif; ?>
                <?php if ( $is_admin ) : ?>
                    <a href="<?php echo esc_url( riict_admin_page_url() ); ?>" class="riict-user-bar-link" title="<?php esc_attr_e( 'Administration', 'riict-intranet' ); ?>">⚙️</a>
                <?php endif; ?>
                <span class="riict-user-bar-divider"></span>
                <a href="<?php echo esc_url( wp_logout_url( riict_login_page_url() ) ); ?>" class="riict-user-bar-logout" title="<?php esc_attr_e( 'Log out', 'riict-intranet' ); ?>"><?php esc_html_e( '🚪 Log out', 'riict-intranet' ); ?></a>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/* ==================================================================
 * 9. RENDER: EINSTELLUNGEN & DOKUMENTATION
 * ================================================================== */

function riict_render_settings_page() {
    $settings    = riict_get_settings();
    $abteilungen = riict_get_abteilungen();
    $arten       = riict_get_arten();

    $messages = array(
        'pages_saved'     => __( 'Pages saved.', 'riict-intranet' ),
        'license_saved'   => __( 'The license has been saved and verified.', 'riict-intranet' ),
        'license_rejected' => __( 'The license key was saved, but it is not valid. The Pro features remain locked – please see the reason in the license status below.', 'riict-intranet' ),
        'pages_generated' => __( 'Missing pages and folders have been created.', 'riict-intranet' ),
        'abt_added'   => __( 'Department created.', 'riict-intranet' ),
        'abt_deleted' => __( 'Department deleted.', 'riict-intranet' ),
        'art_added'   => __( 'Type created.', 'riict-intranet' ),
        'art_deleted' => __( 'Type deleted.', 'riict-intranet' ),
        'abt_exists'  => __( 'Department already exists.', 'riict-intranet' ),
        'art_exists'  => __( 'Type already exists.', 'riict-intranet' ),
        'empty'       => __( 'Please enter a name.', 'riict-intranet' ),
    );
    if ( riict_has_query( 'msg' ) && isset( $messages[ riict_query_key( 'msg' ) ] ) ) {
        $t = in_array( riict_query_key( 'msg' ), array( 'abt_exists', 'art_exists', 'empty' ), true ) ? 'error' : 'success';
        echo '<div class="notice notice-' . esc_attr( $t ) . ' is-dismissible"><p>' . esc_html( $messages[ riict_query_key( 'msg' ) ] ) . '</p></div>';
    }
    ?>
    <div class="wrap riict-settings-wrap">
        <h1><?php esc_html_e( 'RIICT Intranet – Settings & documentation', 'riict-intranet' ); ?></h1>

        <nav class="nav-tab-wrapper riict-settings-tabs" hidden>
            <?php
            foreach ( array(
                'pages'      => __( 'Pages', 'riict-intranet' ),
                'design'     => __( 'Appearance', 'riict-intranet' ),
                'auto'       => __( 'Automatic pages', 'riict-intranet' ),
                'forms'      => __( 'Forms & files', 'riict-intranet' ),
                'mail'       => __( 'E-mail', 'riict-intranet' ),
                'lizenz'     => __( 'License', 'riict-intranet' ),
                'struct'     => __( 'Departments & types', 'riict-intranet' ),
                'shortcodes' => __( 'Shortcodes', 'riict-intranet' ),
                'help'       => __( 'Help', 'riict-intranet' ),
            ) as $tab_key => $tab_label ) :
                ?>
                <a href="#<?php echo esc_attr( $tab_key ); ?>" class="nav-tab" data-tab="<?php echo esc_attr( $tab_key ); ?>"><?php echo esc_html( $tab_label ); ?></a>
            <?php endforeach; ?>
        </nav>

        <?php $lb = riict_license_banner(); ?>
        <div class="riict-admin-notice<?php echo 'ok' === $lb['level'] ? ' riict-admin-success' : ( 'info' === $lb['level'] ? '' : ' riict-admin-error' ); ?>">
            <?php echo esc_html( $lb['text'] ); ?>
        </div>

        <!-- ========== SEITEN ========== -->
        <h2 data-riict-tab="pages"><?php esc_html_e( 'Pages', 'riict-intranet' ); ?></h2>
        <p><?php esc_html_e( 'Assign the shortcodes to their pages. After saving a post, the user is redirected to the dashboard page.', 'riict-intranet' ); ?></p>

        <form method="post">
            <?php wp_nonce_field( 'riict_settings', 'riict_nonce' ); ?>
            <input type="hidden" name="riict_action" value="save_pages">
            <table class="form-table">
                <tr>
                    <th><label for="b_dashboard"><?php esc_html_e( 'Dashboard page', 'riict-intranet' ); ?></label></th>
                    <td>
                        <?php wp_dropdown_pages( array( 'name' => 'dashboard_page', 'id' => 'b_dashboard', 'selected' => (int) $settings['dashboard_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
                        <p class="description"><?php echo wp_kses_post( __( '<code>[intranet_dokumente]</code> – overview of all posts and documents', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_form"><?php esc_html_e( 'Form page', 'riict-intranet' ); ?></label></th>
                    <td>
                        <?php wp_dropdown_pages( array( 'name' => 'form_page', 'id' => 'b_form', 'selected' => (int) $settings['form_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
                        <p class="description"><?php echo wp_kses_post( __( '<code>[riict_form]</code> – create/edit a post or document', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_login"><?php esc_html_e( 'Login page', 'riict-intranet' ); ?></label></th>
                    <td>
                        <?php wp_dropdown_pages( array( 'name' => 'login_page', 'id' => 'b_login', 'selected' => (int) $settings['login_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
                        <p class="description"><?php echo wp_kses_post( __( '<code>[riict_login]</code> – custom login page (replaces wp-login.php if configured)', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_admin"><?php esc_html_e( 'Admin page', 'riict-intranet' ); ?></label></th>
                    <td>
                        <?php wp_dropdown_pages( array( 'name' => 'admin_page', 'id' => 'b_admin', 'selected' => (int) $settings['admin_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
                        <p class="description"><?php echo wp_kses_post( __( '<code>[riict_admin]</code> – complete admin panel in the front end', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_survey"><?php esc_html_e( 'Survey/form page', 'riict-intranet' ); ?></label></th>
                    <td>
                        <?php wp_dropdown_pages( array( 'name' => 'survey_page', 'id' => 'b_survey', 'selected' => (int) $settings['survey_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
                        <p class="description"><?php echo wp_kses_post( __( '<code>[riict_survey_list]</code> and <code>[riict_survey_builder]</code> – create and evaluate forms', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_folders"><?php esc_html_e( 'File store page', 'riict-intranet' ); ?></label></th>
                    <td>
                        <?php wp_dropdown_pages( array( 'name' => 'folders_page', 'id' => 'b_folders', 'selected' => (int) $settings['folders_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
                        <p class="description"><?php echo wp_kses_post( __( '<code>[riict_folders]</code> – overview of all folders (shared, departments, personal)', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_postmails"><?php esc_html_e( 'Notification for new posts', 'riict-intranet' ); ?></label></th>
                    <td>
                        <select name="post_mails" id="b_postmails">
                            <option value="" <?php selected( (string) $settings['post_mails'], '' ); ?>><?php esc_html_e( 'Off', 'riict-intranet' ); ?></option>
                            <option value="instant" <?php selected( (string) $settings['post_mails'], 'instant' ); ?>><?php esc_html_e( 'E-mail immediately', 'riict-intranet' ); ?></option>
                            <option value="daily" <?php selected( (string) $settings['post_mails'], 'daily' ); ?>><?php esc_html_e( 'Daily overview (one mail per day)', 'riict-intranet' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( 'Employees who may see a new post get an e-mail with a link (sent by WordPress).', 'riict-intranet' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2 style="margin-top:30px;" data-riict-tab="design"><?php esc_html_e( 'Buttons', 'riict-intranet' ); ?></h2>
            <p><?php esc_html_e( 'Colours of the button types in the frontend. Leave the default to use the colour of the plugin.', 'riict-intranet' ); ?></p>
            <table class="form-table">
                <?php
                $btn_colors = riict_button_colors();
                foreach ( riict_button_types() as $btn_type => $btn_def ) :
                    ?>
                    <tr>
                        <th><?php echo esc_html( $btn_def['label'] ); ?></th>
                        <td>
                            <?php foreach ( $btn_def['fields'] as $field => $field_def ) : ?>
                                <label style="display:inline-block;margin-right:18px;">
                                    <input type="color" name="riict_btn[<?php echo esc_attr( $btn_type ); ?>][<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $btn_colors[ $btn_type ][ $field ] ); ?>">
                                    <?php echo esc_html( $field_def[1] ); ?>
                                </label>
                            <?php endforeach; ?>
                            <p class="description"><?php echo esc_html( $btn_def['desc'] ); ?></p>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <th></th>
                    <td><label><input type="checkbox" name="riict_btn_reset" value="1"> <?php esc_html_e( 'Reset all button colours to the default', 'riict-intranet' ); ?></label></td>
                </tr>
            </table>

            <h2 style="margin-top:30px;" data-riict-tab="auto"><?php esc_html_e( 'Automatic pages', 'riict-intranet' ); ?></h2>
            <p><?php esc_html_e( 'A page with its own file store is created automatically for every department and every user.', 'riict-intranet' ); ?></p>
            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Department pages', 'riict-intranet' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="abt_pages" value="1" <?php checked( ! empty( $settings['abt_pages'] ) ); ?>>
                            <?php esc_html_e( 'Create a page for every department automatically', 'riict-intranet' ); ?>
                        </label>
                        <p class="description"><?php echo wp_kses_post( __( 'Page title <code>Department: {Name}</code> with <code>[riict_abteilung_page abt="{slug}"]</code> – contains forms, articles and the department\'s file store.', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Type pages', 'riict-intranet' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="art_pages" value="1" <?php checked( ! isset( $settings['art_pages'] ) || ! empty( $settings['art_pages'] ) ); ?>>
                            <?php esc_html_e( 'Create a page for every type automatically', 'riict-intranet' ); ?>
                        </label><br>
                        <label>
                            <input type="checkbox" name="art_menu" value="1" <?php checked( ! isset( $settings['art_menu'] ) || ! empty( $settings['art_menu'] ) ); ?>>
                            <?php esc_html_e( 'Add the pages to the menu of the theme', 'riict-intranet' ); ?>
                        </label>
                        <p class="description"><?php echo wp_kses_post( __( 'Page with the name of the type and <code>[intranet_dokumente art="{slug}"]</code>, below the dashboard page. Classic menus get a menu item; block themes show the page in the "Page list" navigation. <code>[riict_arten_nav]</code> shows all types, forms and templates as a list.', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'User pages', 'riict-intranet' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="user_pages" value="1" <?php checked( ! empty( $settings['user_pages'] ) ); ?>>
                            <?php esc_html_e( 'Create a page for every user automatically', 'riict-intranet' ); ?>
                        </label>
                        <p class="description"><?php echo wp_kses_post( __( 'Page title <code>Employee: {Name}</code> with <code>[riict_user_page user="{ID}"]</code> – contains profile, own posts and the personal file store.', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_upv"><?php esc_html_e( 'Visibility of user pages', 'riict-intranet' ); ?></label></th>
                    <td>
                        <select name="user_page_visibility" id="b_upv">
                            <option value="self" <?php selected( $settings['user_page_visibility'], 'self' ); ?>><?php esc_html_e( '🔒 Only the user + administrators', 'riict-intranet' ); ?></option>
                            <option value="all" <?php selected( $settings['user_page_visibility'], 'all' ); ?>><?php esc_html_e( '👥 All logged-in employees (profile & public posts)', 'riict-intranet' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( 'In both cases, the personal file store and private posts are only visible to the owner and administrators.', 'riict-intranet' ); ?></p>
                    </td>
                </tr>
            </table>
            <h2 style="margin-top:30px;" data-riict-tab="forms"><?php esc_html_e( 'Forms & files', 'riict-intranet' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th><label for="b_surveyroles"><?php esc_html_e( 'Create forms', 'riict-intranet' ); ?></label></th>
                    <td>
                        <select name="survey_roles" id="b_surveyroles">
                            <option value="admin" <?php selected( $settings['survey_roles'], 'admin' ); ?>><?php esc_html_e( 'Administrators only', 'riict-intranet' ); ?></option>
                            <option value="editor" <?php selected( $settings['survey_roles'], 'editor' ); ?>><?php esc_html_e( 'Editors and administrators', 'riict-intranet' ); ?></option>
                            <option value="all" <?php selected( $settings['survey_roles'], 'all' ); ?>><?php esc_html_e( 'All logged-in employees', 'riict-intranet' ); ?></option>
                        </select>
                        <p class="description"><?php echo wp_kses_post( __( 'Applies to the form editor, editing and deleting as well as the results including CSV export. The capability <code>edit_others_posts</code> is checked (editor and above).', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_takeover"><?php esc_html_e( 'Emergency access to personal folders', 'riict-intranet' ); ?></label></th>
                    <td>
                        <input type="number" name="takeover_minutes" id="b_takeover" min="5" max="1440"
                               value="<?php echo esc_attr( (int) $settings['takeover_minutes'] ); ?>" style="width:100px;"> <?php esc_html_e( 'minutes', 'riict-intranet' ); ?>
                        <p class="description"><?php echo wp_kses_post( __( 'In principle, administrators have <strong>no</strong> access to personal folders. In the frontend panel under <strong>📂 Folders</strong> access can be taken over for a limited time – with a reason and a log entry.', 'riict-intranet' ) ); ?></p>
                        <label style="display:block; margin-top:8px;">
                            <input type="checkbox" name="takeover_notify" value="1" <?php checked( ! empty( $settings['takeover_notify'] ) ); ?>>
                            <?php esc_html_e( 'Inform the affected user by e-mail', 'riict-intranet' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_fpb"><?php esc_html_e( 'Editor', 'riict-intranet' ); ?></label></th>
                    <td>
                        <label>
                            <input type="checkbox" name="use_fpb" id="b_fpb" value="1" <?php checked( ! empty( $settings['use_fpb'] ) ); ?>>
                            <?php esc_html_e( 'Use the drag-and-drop editor (Frontend Page Builder) for documents and news', 'riict-intranet' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'If the plugin “Frontend Page Builder” is installed, it is used; otherwise the bundled copy. Without the checkmark, the classic WordPress editor is used. Existing content is kept in both cases.', 'riict-intranet' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_adminabt"><?php esc_html_e( 'Department folders for admins', 'riict-intranet' ); ?></label></th>
                    <td>
                        <label>
                            <input type="checkbox" name="admin_all_abt" id="b_adminabt" value="1" <?php checked( ! empty( $settings['admin_all_abt'] ) ); ?>>
                            <?php echo wp_kses_post( __( 'Administrators see the file store of <strong>all</strong> departments', 'riict-intranet' ) ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Without the checkmark, administrators also only see the folders and menu items of the departments they are assigned to.', 'riict-intranet' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_snapdays"><?php esc_html_e( 'Previous versions & recycle bin', 'riict-intranet' ); ?></label></th>
                    <td>
                        <select name="snapshot_days" id="b_snapdays">
                            <option value="0" <?php selected( (int) $settings['snapshot_days'], 0 ); ?>><?php esc_html_e( 'Off (deleting is permanent)', 'riict-intranet' ); ?></option>
                            <?php for ( $d = 1; $d <= 14; $d++ ) : ?>
                                <option value="<?php echo esc_attr( $d ); ?>" <?php selected( (int) $settings['snapshot_days'], $d ); ?>><?php /* translators: %d: number of days */ echo esc_html( sprintf( _n( '%d day', '%d days', $d, 'riict-intranet' ), $d ) ); ?></option>
                            <?php endfor; ?>
                        </select>
                        <?php esc_html_e( 'Daily snapshot at', 'riict-intranet' ); ?>
                        <select name="snapshot_hour" id="b_snaphour">
                            <?php for ( $h = 0; $h <= 23; $h++ ) : ?>
                                <option value="<?php echo esc_attr( $h ); ?>" <?php selected( (int) $settings['snapshot_hour'], $h ); ?>><?php echo esc_html( sprintf( '%02d:05', $h ) ); ?></option>
                            <?php endfor; ?>
                        </select> <?php esc_html_e( '(local time)', 'riict-intranet' ); ?>
                        <p class="description"><?php esc_html_e( 'Every night the state of the file store is saved (“shadow copy”), deleted files go to the recycle bin. Users can open previous states in the file browser and restore files themselves. Thanks to hard links, unchanged files take no extra space.', 'riict-intranet' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_viewer"><?php esc_html_e( 'File preview', 'riict-intranet' ); ?></label></th>
                    <td>
                        <label>
                            <input type="checkbox" name="viewer" id="b_viewer" value="1" <?php checked( ! empty( $settings['viewer'] ) ); ?>>
                            <?php esc_html_e( 'View files in the file browser with one click instead of downloading them', 'riict-intranet' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Images, PDF, text, Word (docx), Excel/spreadsheets (xlsx, xls, ods, csv), PowerPoint (pptx) and odt are displayed in the browser. All display libraries are included in the plugin – the files never leave the intranet.', 'riict-intranet' ); ?></p>
                        <p style="margin-top:8px;">
                            <label for="b_soffice"><?php esc_html_e( 'LibreOffice path (optional)', 'riict-intranet' ); ?></label><br>
                            <input type="text" name="soffice_path" id="b_soffice" value="<?php echo esc_attr( $settings['soffice_path'] ); ?>" placeholder="<?php esc_attr_e( 'automatic, e.g. /usr/bin/soffice', 'riict-intranet' ); ?>" class="regular-text">
                        </p>
                        <p class="description"><?php echo function_exists( 'riict_viewer_status_text' ) ? esc_html( riict_viewer_status_text() ) : ''; ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_drawio"><?php esc_html_e( 'Drawings (draw.io)', 'riict-intranet' ); ?></label></th>
                    <td>
                        <input type="url" name="drawio_url" id="b_drawio" value="<?php echo esc_attr( $settings['drawio_url'] ); ?>" placeholder="https://embed.diagrams.net/" class="regular-text">
                        <p class="description"><?php echo wp_kses_post( __( 'Empty = official draw.io editor (embed.diagrams.net). The drawing is only passed on in the browser and saved in the file store, not at draw.io. To run the editor yourself (e.g. Docker image <code>jgraph/drawio</code>), enter its address here.', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="b_office"><?php esc_html_e( 'Office documents', 'riict-intranet' ); ?></label></th>
                    <td>
                        <label>
                            <input type="checkbox" name="office_links" id="b_office" value="1" <?php checked( ! empty( $settings['office_links'] ) ); ?>>
                            <?php esc_html_e( 'Show an "Open in Office" link for Word, Excel and PowerPoint files', 'riict-intranet' ); ?>
                        </label>
                        <p class="description"><?php echo wp_kses_post( __( 'Uses the Office URI scheme (<code>ms-word:ofe|u|…</code>). Word, Excel and PowerPoint open the file directly from the intranet. <strong>Saving back</strong> only works with a WebDAV or WOPI server (e.g. Collabora Online, ONLYOFFICE Docs) – without one, Office opens the file read-only.', 'riict-intranet' ) ); ?></p>
                    </td>
                </tr>
            </table>
            <?php
            if ( function_exists( 'riict_mail_render_settings' ) ) {
                riict_mail_render_settings();
            }
            ?>
            <div data-riict-tab="pages design auto forms mail"><?php submit_button( __( 'Save', 'riict-intranet' ) ); ?></div>
        </form>

        <form method="post" style="margin-top:-10px;" data-riict-tab="auto pages">
            <?php wp_nonce_field( 'riict_settings', 'riict_nonce' ); ?>
            <input type="hidden" name="riict_action" value="generate_pages">
            <button type="submit" class="button"><?php esc_html_e( '🔄 Create missing pages & folders now', 'riict-intranet' ); ?></button>
            <p class="description"><?php esc_html_e( 'Creates missing department and user pages as well as all folders in the file store.', 'riict-intranet' ); ?></p>
        </form>

        <!-- ========== ABTEILUNGEN ========== -->
        <h2 style="margin-top:30px;" data-riict-tab="struct"><?php esc_html_e( 'Departments', 'riict-intranet' ); ?></h2>
        <p><?php echo wp_kses_post( __( 'Departments are created as roles (<code>riict_abt_*</code>) and control access to posts, folders and forms.', 'riict-intranet' ) ); ?></p>

        <form method="post" style="margin-bottom:15px;">
            <?php wp_nonce_field( 'riict_settings', 'riict_nonce' ); ?>
            <input type="hidden" name="riict_action" value="add_abteilung">
            <input type="text" name="new_abteilung" placeholder="<?php esc_attr_e( 'e.g. Sales, HR, IT ...', 'riict-intranet' ); ?>" style="vertical-align:middle;">
            <button type="submit" class="button button-primary"><?php esc_html_e( '+ Add department', 'riict-intranet' ); ?></button>
        </form>

        <table class="widefat striped" style="max-width:800px;">
            <thead><tr><th><?php esc_html_e( 'Name', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Role slug', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Contributor', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Folder', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Page', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Action', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
                <?php if ( empty( $abteilungen ) ) : ?>
                    <tr><td colspan="6"><?php esc_html_e( 'No departments yet.', 'riict-intranet' ); ?></td></tr>
                <?php else : foreach ( $abteilungen as $key => $name ) :
                    $count = count( get_users( array( 'role' => riict_abt_role( $key ) ) ) );
                    $folder_path = riict_folders_base() . '/' . $key;
                    $has_folder = is_dir( $folder_path );
                    $abt_url    = function_exists( 'riict_abt_page_url' ) ? riict_abt_page_url( $key ) : '';
                ?>
                    <tr>
                        <td><strong><?php echo esc_html( $name ); ?></strong></td>
                        <td><code><?php echo esc_html( riict_abt_role( $key ) ); ?></code></td>
                        <td><?php echo intval( $count ); ?></td>
                        <td><?php echo $has_folder ? '✅ ' . intval( riict_count_items( $folder_path ) ) : '—'; ?></td>
                        <td>
                            <?php if ( $abt_url ) : ?>
                                <a href="<?php echo esc_url( $abt_url ); ?>" target="_blank"><?php esc_html_e( 'open', 'riict-intranet' ); ?></a>
                            <?php else : ?>—<?php endif; ?>
                        </td>
                        <td>
                            <form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Really delete this department?', 'riict-intranet' ) ) ); ?>);">
                                <?php wp_nonce_field( 'riict_settings', 'riict_nonce' ); ?>
                                <input type="hidden" name="riict_action" value="delete_abteilung">
                                <input type="hidden" name="delete_key" value="<?php echo esc_attr( $key ); ?>">
                                <button type="submit" class="button"><?php esc_html_e( 'Delete', 'riict-intranet' ); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>

        <!-- ========== ARTEN ========== -->
        <h2 style="margin-top:30px;" data-riict-tab="struct"><?php esc_html_e( 'Types', 'riict-intranet' ); ?></h2>
        <p><?php esc_html_e( 'Types classify posts and are used as a filter on the dashboard.', 'riict-intranet' ); ?></p>

        <form method="post" style="margin-bottom:15px;">
            <?php wp_nonce_field( 'riict_settings', 'riict_nonce' ); ?>
            <input type="hidden" name="riict_action" value="add_art">
            <input type="text" name="new_art" placeholder="<?php esc_attr_e( 'e.g. News, Article, Report, Circular ...', 'riict-intranet' ); ?>" style="vertical-align:middle;">
            <button type="submit" class="button button-primary"><?php esc_html_e( '+ Add type', 'riict-intranet' ); ?></button>
        </form>

        <table class="widefat striped" style="max-width:800px;">
            <thead><tr><th><?php esc_html_e( 'Name', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Slug', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Action', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
                <?php if ( empty( $arten ) ) : ?>
                    <tr><td colspan="3"><?php esc_html_e( 'No types yet.', 'riict-intranet' ); ?></td></tr>
                <?php else : foreach ( $arten as $key => $name ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html( $name ); ?></strong></td>
                        <td><code><?php echo esc_html( $key ); ?></code></td>
                        <td>
                            <form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Really delete this type?', 'riict-intranet' ) ) ); ?>);">
                                <?php wp_nonce_field( 'riict_settings', 'riict_nonce' ); ?>
                                <input type="hidden" name="riict_action" value="delete_art">
                                <input type="hidden" name="delete_key" value="<?php echo esc_attr( $key ); ?>">
                                <button type="submit" class="button"><?php esc_html_e( 'Delete', 'riict-intranet' ); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>

        <!-- ========== SHORTCODE-DOKUMENTATION ========== -->
        <h2 style="margin-top:40px;" data-riict-tab="shortcodes"><?php esc_html_e( 'Shortcode documentation', 'riict-intranet' ); ?></h2>

        <table class="widefat striped" style="max-width:1000px;">
            <thead>
                <tr>
                    <th style="width:280px;"><?php esc_html_e( 'Shortcode', 'riict-intranet' ); ?></th>
                    <th><?php esc_html_e( 'Description', 'riict-intranet' ); ?></th>
                    <th style="width:100px;"><?php esc_html_e( 'Page', 'riict-intranet' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <!-- Dashboard -->
                <tr style="background:#f0f9ff;">
                    <td colspan="3"><strong style="font-size:13px;"><?php esc_html_e( 'DASHBOARD & CONTENT', 'riict-intranet' ); ?></strong></td>
                </tr>
                <tr>
                    <td><code>[intranet_dokumente]</code></td>
                    <td><?php esc_html_e( 'Dashboard: all posts and documents as cards with a filter bar', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Dashboard', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[intranet_dokumente typ="riict_news"]</code></td>
                    <td><?php echo wp_kses_post( __( 'Show only one post type: <code>riict_document</code> or <code>riict_news</code>', 'riict-intranet' ) ); ?></td>
                    <td><?php esc_html_e( 'Dashboard', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[intranet_dokumente art="news"]</code></td>
                    <td><?php esc_html_e( 'Show only one type (see the table above for the slug)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Dashboard', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[intranet_dokumente abt="verkauf"]</code></td>
                    <td><?php echo wp_kses_post( __( 'Only posts of one department (slug without <code>riict_abt_</code>)', 'riict-intranet' ) ); ?></td>
                    <td><?php esc_html_e( 'Dashboard', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[intranet_dokumente kategorie="slug"]</code></td>
                    <td><?php esc_html_e( 'Only posts of one category', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Dashboard', 'riict-intranet' ); ?></td>
                </tr>

                <!-- Formular -->
                <tr style="background:#f0f9ff;">
                    <td colspan="3"><strong style="font-size:13px;">FORMULARE</strong></td>
                </tr>
                <tr>
                    <td><code>[riict_form]</code></td>
                    <td><?php esc_html_e( 'Form for documents (including file upload, type, department, visibility)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Form', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_form type="riict_news"]</code></td>
                    <td><?php esc_html_e( 'Form for news & reports (without file upload)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Form', 'riict-intranet' ); ?></td>
                </tr>

                <!-- Login -->
                <tr style="background:#f0f9ff;">
                    <td colspan="3"><strong style="font-size:13px;">LOGIN</strong></td>
                </tr>
                <tr>
                    <td><code>[riict_login]</code></td>
                    <td><?php esc_html_e( 'Custom login page (theme logo, password toggle)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Login', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_login title="Willkommen"]</code></td>
                    <td><?php esc_html_e( 'Custom title', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Login', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_lost_password]</code></td>
                    <td><?php esc_html_e( 'Lost password page (optional)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Login', 'riict-intranet' ); ?></td>
                </tr>

                <!-- Admin -->
                <tr style="background:#fff7ed;">
                    <td colspan="3"><strong style="font-size:13px;"><?php esc_html_e( 'ADMINISTRATION (admins only)', 'riict-intranet' ); ?></strong></td>
                </tr>
                <tr>
                    <td><code>[riict_admin]</code></td>
                    <td><?php esc_html_e( 'Complete admin panel: settings, departments, types, users, folders, forms', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Admin', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_admin_link]</code></td>
                    <td><?php esc_html_e( 'Link to the admin panel (only visible to admins)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Any', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_admin_link text="Einstellungen"]</code></td>
                    <td><?php esc_html_e( 'Link with custom text', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Any', 'riict-intranet' ); ?></td>
                </tr>

                <!-- Ordner -->
                <tr style="background:#f0f9ff;">
                    <td colspan="3"><strong style="font-size:13px;">DATEIABLAGE</strong></td>
                </tr>
                <tr>
                    <td><code>[riict_folders]</code></td>
                    <td><?php esc_html_e( 'Virtual directory: overview of all folders with upload, download and subfolders', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'File store', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_folders show_shared="false"]</code></td>
                    <td><?php esc_html_e( 'Without the shared folder', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'File store', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_folders show_user="false"]</code></td>
                    <td><?php esc_html_e( 'Without the personal file store', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'File store', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_folders root="verkauf"]</code></td>
                    <td><?php esc_html_e( 'Show only one folder (its root cannot be left)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Any', 'riict-intranet' ); ?></td>
                </tr>

                <!-- Abteilungs- & Benutzerseiten -->
                <tr style="background:#f0fdf4;">
                    <td colspan="3"><strong style="font-size:13px;"><?php esc_html_e( 'DEPARTMENT & USER PAGES (created automatically)', 'riict-intranet' ); ?></strong></td>
                </tr>
                <tr>
                    <td><code>[riict_abteilung_page abt="verkauf"]</code></td>
                    <td><?php echo wp_kses_post( __( 'Department page: forms, articles <strong>and file store</strong> of the department', 'riict-intranet' ) ); ?></td>
                    <td><?php esc_html_e( 'Department', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_abteilung_page abt="verkauf" ablage="false"]</code></td>
                    <td><?php echo wp_kses_post( __( 'Department page without file store (likewise <code>artikel="false"</code>, <code>formulare="false"</code>)', 'riict-intranet' ) ); ?></td>
                    <td><?php esc_html_e( 'Department', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_user_page]</code></td>
                    <td><?php esc_html_e( 'Page of the logged-in user: profile, own posts, personal file store', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'User', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_user_page user="12"]</code></td>
                    <td><?php esc_html_e( 'Page of a specific user (ID or username)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'User', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_user_page ablage="false"]</code></td>
                    <td><?php echo wp_kses_post( __( 'Without file store (likewise <code>beitraege="false"</code>, <code>profil="false"</code>)', 'riict-intranet' ) ); ?></td>
                    <td><?php esc_html_e( 'User', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_user_page_link]</code></td>
                    <td><?php esc_html_e( 'Link to the user\'s own page (e.g. in the menu or sidebar)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Any', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_benutzer_liste]</code></td>
                    <td><?php esc_html_e( 'Overview of all employee pages (only with visibility “All employees”)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Any', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_benutzer_liste abt="verkauf"]</code></td>
                    <td><?php esc_html_e( 'Only employees of one department', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Any', 'riict-intranet' ); ?></td>
                </tr>

                <!-- Filter -->
                <tr style="background:#f0f9ff;">
                    <td colspan="3"><strong style="font-size:13px;">SIDEBAR</strong></td>
                </tr>
                <tr>
                    <td><code>[riict_filters]</code></td>
                    <td><?php esc_html_e( 'Filter by post type, type, department (alternative to the widget)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Sidebar', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_user_info]</code></td>
                    <td><?php esc_html_e( 'User info box with navigation and logout (alternative to the widget)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Sidebar', 'riict-intranet' ); ?></td>
                </tr>

                <!-- Umfragen -->
                <tr style="background:#fff7ed;">
                    <td colspan="3"><strong style="font-size:13px;">UMFRAGEN</strong></td>
                </tr>
                <tr>
                    <td><code>[riict_survey_list]</code></td>
                    <td><?php esc_html_e( 'Overview of all available forms', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Forms', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_survey_builder]</code></td>
                    <td><?php esc_html_e( 'Form editor: create and edit surveys', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Forms', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_survey_fill]</code></td>
                    <td><?php esc_html_e( 'Loaded automatically when a form is opened', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Forms', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_survey_results]</code></td>
                    <td><?php esc_html_e( 'Results with evaluation and CSV export (admins only)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Forms', 'riict-intranet' ); ?></td>
                </tr>
                 <!-- Submenu Header -->
                <tr style="background:#fff7ed;">
                    <td colspan="3"><strong style="font-size:13px;"><?php esc_html_e( 'Header submenu', 'riict-intranet' ); ?></strong></td>
                </tr>
                <tr>
                    <td><code>[riict_abteilung_submenu]</code></td>
                    <td><?php esc_html_e( 'all departments as a submenu', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Submenu', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_mail]</code></td>
                    <td><?php esc_html_e( 'e-mail client of the logged-in user (switch on under E-mail)', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'E-mail', 'riict-intranet' ); ?></td>
                </tr>
                <tr>
                    <td><code>[riict_arten_nav]</code></td>
                    <td><?php esc_html_e( 'all posts, every type, forms and templates as links', 'riict-intranet' ); ?></td>
                    <td><?php esc_html_e( 'Navigation', 'riict-intranet' ); ?></td>
                </tr>
            </tbody>
        </table>

        <!-- ========== URL-PARAMETER ========== -->
        <h2 style="margin-top:30px;" data-riict-tab="shortcodes"><?php esc_html_e( 'URL filter parameters', 'riict-intranet' ); ?></h2>
        <p><?php esc_html_e( 'Appended to the dashboard URL; they override shortcode attributes. Can be combined:', 'riict-intranet' ); ?></p>
        <table class="widefat striped" style="max-width:600px;">
            <thead><tr><th><?php esc_html_e( 'Parameter', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Example', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
                <tr><td><code>typ</code></td><td><code>?typ=riict_news</code></td></tr>
                <tr><td><code>art</code></td><td><code>?art=bericht</code></td></tr>
                <tr><td><code>abt</code></td><td><code>?abt=verkauf</code></td></tr>
            </tbody>
        </table>
        <p style="margin-top:8px;"><?php echo wp_kses_post( __( '<strong>Combined:</strong> <code>?typ=riict_news&art=report</code>', 'riict-intranet' ) ); ?></p>

        <!-- ========== LIZENZ ========== -->
        <h2 data-riict-tab="lizenz"><?php esc_html_e( 'License', 'riict-intranet' ); ?></h2>
        <p><?php esc_html_e( 'Community edition (free): posts, templates, forms, file store incl. daily snapshots, recycle bin, file preview, drawings and synchronisation, login protection (2FA). The Pro license additionally unlocks the e-mail client, chat, batch actions and share links in the file store, and notification mails for new posts.', 'riict-intranet' ); ?></p>
        <form method="post">
            <?php wp_nonce_field( 'riict_settings', 'riict_nonce' ); ?>
            <input type="hidden" name="riict_action" value="save_license">
            <table class="form-table">
                <tr>
                    <th><label for="b_license"><?php esc_html_e( 'License key', 'riict-intranet' ); ?></label></th>
                    <td>
                        <textarea name="riict_license_key" id="b_license" rows="4" class="large-text code" placeholder="RII2.2026-1.…"><?php echo esc_textarea( get_option( 'riict_license_key', '' ) ); ?></textarea>
                        <p class="description"><?php esc_html_e( 'Paste the license key you received. It is verified offline against the domain of this installation.', 'riict-intranet' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Status', 'riict-intranet' ); ?></th>
                    <td><?php $lb2 = riict_license_banner(); echo esc_html( $lb2['text'] ); ?></td>
                </tr>
            </table>
            <?php submit_button( __( 'Save and verify', 'riict-intranet' ) ); ?>
        </form>
        <p class="description"><?php echo wp_kses_post( sprintf( __( 'Get your Pro license at %s.', 'riict-intranet' ), '<a href="' . esc_url( apply_filters( 'riict_pro_url', 'https://rineichen.ch/produkte' ) ) . '">RIICT Produkte</a>' ) ); ?></p>

        <!-- ========== SICHTBARKEIT ========== -->
        <h2 style="margin-top:30px;" data-riict-tab="help"><?php esc_html_e( 'Visibility levels', 'riict-intranet' ); ?></h2>
        <table class="widefat striped" style="max-width:700px;">
            <thead><tr><th><?php esc_html_e( 'Level', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Icon', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Access', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
                <tr><td><?php esc_html_e( 'Public', 'riict-intranet' ); ?></td><td>🌐</td><td><?php esc_html_e( 'Everyone – also without login', 'riict-intranet' ); ?></td></tr>
                <tr><td><?php esc_html_e( 'All employees', 'riict-intranet' ); ?></td><td>👥</td><td><?php esc_html_e( 'All logged-in users', 'riict-intranet' ); ?></td></tr>
                <tr><td><?php esc_html_e( 'Department only', 'riict-intranet' ); ?></td><td>🏢</td><td><?php esc_html_e( 'Only members of the selected department + admins', 'riict-intranet' ); ?></td></tr>
                <tr><td><?php esc_html_e( 'Private', 'riict-intranet' ); ?></td><td>🔒</td><td><?php esc_html_e( 'Only the author + admins', 'riict-intranet' ); ?></td></tr>
            </tbody>
        </table>

        <!-- ========== DATEIEN ========== -->
        <h2 style="margin-top:30px;" data-riict-tab="help"><?php esc_html_e( 'File store (virtual directory)', 'riict-intranet' ); ?></h2>
        <p><?php esc_html_e( 'The folders are created automatically in the upload directory:', 'riict-intranet' ); ?></p>
        <pre style="background:#f8fafc; padding:15px; border:1px solid #e2e8f0; border-radius:4px; overflow-x:auto;"><code><?php
            echo esc_html(
                "wp-content/uploads/riict/\n" .
                '├── .htaccess           ← ' . __( 'blocks direct access through the URL', 'riict-intranet' ) . "\n" .
                '├── gemeinsam/          ← ' . __( 'All employees', 'riict-intranet' ) . "\n" .
                '├── verkauf/            ← ' . __( 'Sales + admins only (department page)', 'riict-intranet' ) . "\n" .
                "│   ├── angebote/\n" .
                "│   └── vertraege/\n" .
                '├── it/                 ← ' . __( 'IT + admins only', 'riict-intranet' ) . "\n" .
                '├── benutzer/           ← ' . __( 'Personal folders', 'riict-intranet' ) . "\n" .
                '│   ├── max-muster/     ← ' . __( 'Max only (user page)', 'riict-intranet' ) . "\n" .
                "│   └── anna-beispiel/\n" .
                '├── survey-dateien/     ← ' . __( 'Uploads from forms', 'riict-intranet' ) . "\n" .
                '└── _archiv-*/          ← ' . __( 'Folders of deleted departments', 'riict-intranet' )
            );
        ?></code></pre>

        <table class="widefat striped" style="max-width:800px; margin-top:12px;">
            <thead><tr><th style="width:220px;"><?php esc_html_e( 'Folder', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Who has access', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Where visible', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
                <tr><td><code>gemeinsam/</code></td><td><?php esc_html_e( 'All logged-in employees', 'riict-intranet' ); ?></td><td><code>[riict_folders]</code></td></tr>
                <tr><td><code>{abteilung}/</code></td><td><?php esc_html_e( 'Only members of the department (admins only if allowed in the settings)', 'riict-intranet' ); ?></td><td><?php echo wp_kses_post( __( 'Department page + <code>[riict_folders]</code>', 'riict-intranet' ) ); ?></td></tr>
                <tr><td><code>benutzer/{slug}/</code></td><td><?php echo wp_kses_post( __( '<strong>Only the user</strong> – administrators only through the time-limited emergency access', 'riict-intranet' ) ); ?></td><td><?php echo wp_kses_post( __( 'User page + <code>[riict_folders]</code>', 'riict-intranet' ) ); ?></td></tr>
            </tbody>
        </table>

        <p style="margin-top:10px;">
            <?php echo wp_kses_post( __( '<strong>Security:</strong> the directory is protected against direct access by <code>.htaccess</code>. Files are delivered through <code>?riict_dl=...</code> – the plugin checks the permission on the server. On <strong>nginx</strong> the <code>.htaccess</code> has no effect; please add the following rule to the server configuration:', 'riict-intranet' ) ); ?>
        </p>
        <pre style="background:#f8fafc; padding:15px; border:1px solid #e2e8f0; border-radius:4px; overflow-x:auto;"><code>location ~* /wp-content/uploads/riict/ { deny all; return 403; }</code></pre>

        <p><?php esc_html_e( 'Allowed file types:', 'riict-intranet' ); ?> <code><?php echo esc_html( implode( ', ', riict_allowed_extensions() ) ); ?></code><br>
        <?php esc_html_e( 'Maximum file size:', 'riict-intranet' ); ?> <code><?php echo esc_html( riict_format_size( riict_max_upload_size() ) ); ?></code>
        <?php echo wp_kses_post( __( '(adjustable with the filters <code>riict_allowed_extensions</code> and <code>riict_max_upload_size</code>)', 'riict-intranet' ) ); ?></p>

        <!-- ========== WIDGETS ========== -->
        <h2 style="margin-top:30px;" data-riict-tab="help"><?php esc_html_e( 'Widgets', 'riict-intranet' ); ?></h2>
        <p><?php echo wp_kses_post( __( 'Available under <strong>Appearance → Widgets</strong>:', 'riict-intranet' ) ); ?></p>
        <table class="widefat striped" style="max-width:600px;">
            <thead><tr><th><?php esc_html_e( 'Widget', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Function', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
                <tr><td><strong><?php esc_html_e( 'Intranet filter', 'riict-intranet' ); ?></strong></td><td><?php esc_html_e( 'Filter by post type, type, department', 'riict-intranet' ); ?></td></tr>
                <tr><td><strong><?php esc_html_e( 'Intranet user', 'riict-intranet' ); ?></strong></td><td><?php esc_html_e( 'User info, navigation, logout', 'riict-intranet' ); ?></td></tr>
            </tbody>
        </table>

        <!-- ========== HINWEISE ========== -->
        <h2 style="margin-top:30px;" data-riict-tab="help"><?php esc_html_e( 'Important notes', 'riict-intranet' ); ?></h2>
        <ul style="list-style:disc; margin-left:20px; color:#475569; line-height:1.8;">
            <li><?php echo wp_kses_post( __( 'After <strong>plugin activation</strong> and <strong>updates</strong>: save the permalinks again under Settings → Permalinks', 'riict-intranet' ) ); ?></li>
            <li><?php echo wp_kses_post( __( 'The <strong>login page</strong> should be selected under "Public pages"', 'riict-intranet' ) ); ?></li>
            <li><?php echo wp_kses_post( __( 'When a <strong>department</strong> is created, its role, folder and department page are created automatically', 'riict-intranet' ) ); ?></li>
            <li><?php echo wp_kses_post( __( 'When a <strong>user</strong> is created, the personal folder and the user page are created automatically', 'riict-intranet' ) ); ?></li>
            <li><?php echo wp_kses_post( __( 'Something missing (e.g. after an update)? Use the button <strong>“Create missing pages &amp; folders now”</strong> above', 'riict-intranet' ) ); ?></li>
            <li><?php echo wp_kses_post( __( 'Deleted departments: the page is moved to the trash, a folder that is not empty is renamed to <code>_archiv-{slug}-{date}</code>', 'riict-intranet' ) ); ?></li>
            <li><?php esc_html_e( 'Deleted users: the page is moved to the trash, posts are assigned to the administrator who deleted the user, the personal folder is kept', 'riict-intranet' ); ?></li>
            <li><?php echo wp_kses_post( __( '<strong>Personal folders:</strong> administrators have no access. Emergency access in the frontend panel under <strong>📂 Folders</strong> – time-limited, with a reason, logged', 'riict-intranet' ) ); ?></li>
            <li><?php echo wp_kses_post( __( '<strong>Folder upload:</strong> a whole folder including subfolders can be uploaded in the file browser (migration). The limit is <code>max_file_uploads</code> in the PHP configuration – 20 files per upload by default', 'riict-intranet' ) ); ?></li>
            <li><?php echo wp_kses_post( __( '<strong>Forms:</strong> enabled for editors and administrators by default, can be changed above under "Forms &amp; files"', 'riict-intranet' ) ); ?></li>
            <li><?php echo wp_kses_post( __( 'The <strong>admin page</strong> does not need to be public – the ⚙️ link in the user bar works without it', 'riict-intranet' ) ); ?></li>
            <li><?php esc_html_e( 'Forms are saved as JSON files – they can be backed up or migrated by FTP', 'riict-intranet' ); ?></li>
            <li><?php echo wp_kses_post( __( 'All CSS classes use the prefix <code>riict-</code> and can be overridden in the theme', 'riict-intranet' ) ); ?></li>
        </ul>

    </div>
    <?php
}

/* ==================================================================
 * 10. RENDER: ÖFFENTLICHE SEITEN
 * ================================================================== */

function riict_render_public_pages_page() {
    if ( riict_query_key( 'msg' ) === 'saved' ) {
        echo ( '<div class="notice notice-success is-dismissible"><p>' . esc_html__( '✅ Public pages saved.', 'riict-intranet' ) . '</p></div>' );
    }

    $saved_raw = get_option( 'riict_public_pages', '' );
    $saved_ids = array_filter( array_map( 'absint', explode( ',', $saved_raw ) ) );
    $all_pages = get_pages( array( 'post_status' => 'publish', 'numberposts' => 999, 'orderby' => 'title', 'order' => 'ASC' ));
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Public pages', 'riict-intranet' ); ?></h1>
        <p><?php echo wp_kses_post( __( 'These pages are accessible <strong>without login</strong>. All other pages redirect visitors who are not logged in to the login page.', 'riict-intranet' ) ); ?></p>

        <form method="post">
            <?php wp_nonce_field( 'riict_public', 'riict_nonce' ); ?>
            <input type="hidden" name="riict_public_action" value="save">

            <h2><?php esc_html_e( 'Select pages', 'riict-intranet' ); ?></h2>
            <?php if ( empty( $all_pages ) ) : ?>
                <p><?php esc_html_e( 'No published pages found.', 'riict-intranet' ); ?></p>
            <?php else : ?>
                <div style="max-width:650px; margin-top:15px;">
                    <?php foreach ( $all_pages as $page ) : ?>
                        <label style="display:flex; align-items:center; padding:12px 15px; margin:0 0 6px 0; background:#fff; border:1px solid #dcdcde; border-radius:4px; cursor:pointer;">
                            <input type="checkbox" name="public_ids[]" value="<?php echo esc_attr( $page->ID ); ?>" <?php checked( in_array( $page->ID, $saved_ids ) ); ?> style="margin-right:14px; width:20px; height:20px; flex-shrink:0;">
                            <div>
                                <strong><?php echo esc_html( $page->post_title ); ?></strong>
                                <br><small style="color:#666;">ID: <?php echo esc_html( $page->ID ); ?> – <code><?php echo esc_html( $page->post_name ); ?></code></small>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php submit_button( __( 'Save', 'riict-intranet' ) ); ?>
        </form>

        <hr style="margin:35px 0;">
        <h2><?php esc_html_e( 'Currently public pages', 'riict-intranet' ); ?></h2>
        <?php if ( empty( $saved_ids ) ) : ?>
            <p><em><?php esc_html_e( 'No pages selected – the whole intranet is protected.', 'riict-intranet' ); ?></em></p>
        <?php else : ?>
            <table class="widefat striped" style="max-width:700px;">
                <thead><tr><th style="width:60px;">ID</th><th><?php esc_html_e( 'Page', 'riict-intranet' ); ?></th><th>URL</th></tr></thead>
                <tbody>
                    <?php foreach ( $saved_ids as $pid ) :
                        $p = get_post( $pid );
                        if ( ! $p ) continue;
                    ?>
                        <tr>
                            <td><?php echo esc_html( $pid ); ?></td>
                            <td><strong><?php echo esc_html( $p->post_title ); ?></strong></td>
                            <td><a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank"><?php echo esc_html( get_permalink( $pid ) ); ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Abteilungs-Links als HTML
 */
function riict_department_nav( $args = array() ) {
    if ( ! is_user_logged_in() ) return '';

    $abteilungen = riict_get_accessible_abteilungen();
    if ( empty( $abteilungen ) ) return '';

    $args = wp_parse_args( $args, array(
        'before'       => '',
        'after'        => '',
        'active_class'  => 'riict-dept-active',
        'container'    => true,
    ), $args );

    $current_abt = riict_has_query( 'abt' ) ? riict_query_key( 'abt' ) : '';
    $dashboard  = riict_dashboard_url();

    ob_start();
    if ( $args['container'] ) echo wp_kses( $args['before'], riict_kses_allowed() );

    foreach ( $abteilungen as $key => $name ) {
        $url   = add_query_arg( 'abt', $key, $dashboard );
        $class = ( $current_abt === $key ) ? ' ' . $args['active_class'] : '';
        echo '<a href="' . esc_url( $url ) . '" class="riict-dept-link' . esc_attr( $class ) . '">' . esc_html( $name ) . '</a>';
    }

    if ( $args['container'] ) echo wp_kses( $args['after'], riict_kses_allowed() );
    return ob_get_clean();
}

/**
 * Shortcode: [riict_dept_nav]
 */
function riict_dept_nav_shortcode( $atts ) {
    return riict_department_nav( $atts );
}
add_shortcode( 'riict_dept_nav', 'riict_dept_nav_shortcode' );

/* ==================================================================
 * SHORTCODE: ABTEILUNG SUBMENU (für Header)
 * ================================================================== */

function riict_abteilung_submenu_shortcode() {
    if ( ! is_user_logged_in() ) return '';

    // Nur Abteilungen, auf die der Benutzer Zugriff hat
    $abteilungen = riict_get_accessible_abteilungen();
    if ( empty( $abteilungen ) ) return '';

    // Sicherstellen, dass jede Abteilung eine Seite besitzt (Selbstheilung)
    if ( ! empty( riict_get_settings()['abt_pages'] ) ) {
        riict_abt_page_ensure_all();
    }

    $current_id = get_queried_object_id();
    $dashboard  = riict_dashboard_url() ?: home_url( '/' );

    ob_start();
    ?>
    <nav class="riict-abteilung-submenu">
        <ul>
            <li><a href="<?php echo esc_url( $dashboard ); ?>"><?php esc_html_e( '📁 All', 'riict-intranet' ); ?></a></li>
            <?php foreach ( $abteilungen as $key => $name ) :
                $page_id = riict_abt_page_get( $key, $name, ! empty( riict_get_settings()['abt_pages'] ) );
                $url     = $page_id ? get_permalink( $page_id ) : '#';
                $active  = ( $page_id && (int) $current_id === (int) $page_id ) ? 'riict-abt-active' : '';
            ?>
                <li class="<?php echo esc_attr( $active ); ?>">
                    <a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <?php
    return ob_get_clean();
}
add_shortcode( 'riict_abteilung_submenu', 'riict_abteilung_submenu_shortcode' );
/* ==================================================================
 * BUTTON TYPES: colours adjustable in the settings
 * ================================================================== */

/**
 * Button types with their colour fields and default values.
 *
 * @return array
 */
function riict_button_types() {
    return array(
        'main'   => array(
            'label'  => __( 'Create buttons', 'riict-intranet' ),
            'desc'   => __( '"Create new post", "Create new form", "Create new template" on the dashboard.', 'riict-intranet' ),
            'fields' => array(
                'bg'    => array( '#0b381b', __( 'Background', 'riict-intranet' ) ),
                'hover' => array( '#059669', __( 'Mouse over', 'riict-intranet' ) ),
                'text'  => array( '#ffffff', __( 'Text', 'riict-intranet' ) ),
            ),
        ),
        'action' => array(
            'label'  => __( 'Action buttons', 'riict-intranet' ),
            'desc'   => __( 'Open, download, save, print preview, templates …', 'riict-intranet' ),
            'fields' => array(
                'bg'    => array( '#2563eb', __( 'Background', 'riict-intranet' ) ),
                'hover' => array( '#1d4ed8', __( 'Mouse over', 'riict-intranet' ) ),
                'text'  => array( '#ffffff', __( 'Text', 'riict-intranet' ) ),
            ),
        ),
        'edit'   => array(
            'label'  => __( 'Edit buttons', 'riict-intranet' ),
            'desc'   => __( '"Edit" on posts.', 'riict-intranet' ),
            'fields' => array(
                'bg'    => array( '#f59e0b', __( 'Background', 'riict-intranet' ) ),
                'hover' => array( '#d97706', __( 'Mouse over', 'riict-intranet' ) ),
            ),
        ),
        'delete' => array(
            'label'  => __( 'Delete buttons', 'riict-intranet' ),
            'desc'   => __( '"Delete" on posts and files.', 'riict-intranet' ),
            'fields' => array(
                'bg'    => array( '#ef4444', __( 'Background', 'riict-intranet' ) ),
                'hover' => array( '#dc2626', __( 'Mouse over', 'riict-intranet' ) ),
            ),
        ),
    );
}

/**
 * Current button colours (saved value or default) per type and field.
 *
 * @return array
 */
function riict_button_colors() {
    $saved = riict_get_settings()['btn_colors'] ?? array();
    $out   = array();
    foreach ( riict_button_types() as $type => $def ) {
        foreach ( $def['fields'] as $field => $field_def ) {
            $val = isset( $saved[ $type ][ $field ] ) ? sanitize_hex_color( $saved[ $type ][ $field ] ) : '';
            $out[ $type ][ $field ] = $val ? $val : $field_def[0];
        }
    }
    return $out;
}

/**
 * Button colours from the settings form (only values that differ from the default are stored).
 *
 * @return array
 */
function riict_button_colors_from_post() {
    // Nonce checked by the caller (riict_process_settings).
    if ( ! empty( $_POST['riict_btn_reset'] ) || ! isset( $_POST['riict_btn'] ) || ! is_array( $_POST['riict_btn'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return array();
    }
    $posted = wp_unslash( $_POST['riict_btn'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value goes through sanitize_hex_color() below.
    $out    = array();
    foreach ( riict_button_types() as $type => $def ) {
        foreach ( $def['fields'] as $field => $field_def ) {
            $val = isset( $posted[ $type ][ $field ] ) ? sanitize_hex_color( (string) $posted[ $type ][ $field ] ) : '';
            if ( $val && strtolower( $val ) !== strtolower( $field_def[0] ) ) {
                $out[ $type ][ $field ] = $val;
            }
        }
    }
    return $out;
}

/**
 * CSS custom properties for the button colours (added to riict-intranet.css).
 *
 * @return string
 */
function riict_button_css() {
    $saved = riict_get_settings()['btn_colors'] ?? array();
    if ( empty( $saved ) ) {
        return '';
    }
    $vars = array();
    foreach ( riict_button_colors() as $type => $fields ) {
        foreach ( $fields as $field => $val ) {
            $vars[] = '--riict-btn-' . $type . '-' . $field . ':' . $val;
        }
    }
    return ':root{' . implode( ';', $vars ) . '}';
}
