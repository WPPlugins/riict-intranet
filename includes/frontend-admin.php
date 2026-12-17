<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * SHORTCODE: [riict_admin]
 * ================================================================== */

function riict_admin_shortcode() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return '';
    }

    riict_admin_handle_actions();

    $tab = riict_has_query( 'tab' ) ? riict_query_key( 'tab' ) : 'settings';
    if ( ! in_array( $tab, array( 'settings', 'abteilungen', 'arten', 'benutzer', 'mail', 'seiten', 'ordner', 'umfragen', 'sync' ), true ) ) {
        $tab = 'settings';
    }

    ob_start();
    riict_echo_html( riict_render_user_bar() );
    echo '<div class="riict-admin-container">';

    echo ( '<h1 class="riict-admin-title">' . esc_html__( '⚙️ Intranet administration', 'riict-intranet' ) . '</h1>' );

    riict_admin_render_tabs( $tab );
    echo '<div class="riict-admin-content">';

    switch ( $tab ) {
        case 'settings':
            riict_admin_tab_settings();
            break;
        case 'abteilungen':
            riict_admin_tab_abteilungen();
            break;
        case 'arten':
            riict_admin_tab_arten();
            break;
        case 'benutzer':
            riict_admin_tab_benutzer();
            break;
        case 'mail':
            if ( function_exists( 'riict_mail_admin_tab' ) ) {
                riict_mail_admin_tab();
            }
            break;
        case 'seiten':
            riict_pages_admin_tab();
            break;
        case 'ordner':
            riict_admin_notice();
            riict_folders_admin_tab();
            break;
        case 'sync':
            riict_admin_notice();
            riict_sync_admin_tab();
            break;
        case 'umfragen':
            if ( function_exists( 'riict_survey_admin_tab' ) ) {
                riict_survey_admin_tab();
            } else {
                echo ( '<div class="riict-admin-notice riict-admin-error">' . esc_html__( 'The forms module is not available.', 'riict-intranet' ) . '</div>' );
            }
            break;
    }

    echo '</div>';
    echo '</div>';
    return ob_get_clean();
}
add_shortcode( 'riict_admin', 'riict_admin_shortcode' );


/* ==================================================================
 * TABS
 * ================================================================== */

function riict_admin_tab_url( $tab ) {
    return add_query_arg( array( 'tab' => $tab ), remove_query_arg( array( 'tab', 'msg', 'edit' ) ) );
}

function riict_admin_render_tabs( $active ) {
    $tabs = array(
        'settings'     => __( '📄 Settings', 'riict-intranet' ),
        'abteilungen'  => __( '🏢 Departments', 'riict-intranet' ),
        'arten'        => __( '🏷️ Types', 'riict-intranet' ),
        'benutzer'     => __( '👥 Users', 'riict-intranet' ),
        'mail'         => __( '✉️ E-mail', 'riict-intranet' ),
        'seiten'       => __( '📑 Pages', 'riict-intranet' ),
        'ordner'       => __( '📂 Folders', 'riict-intranet' ),
        'umfragen'     => __( '📋 Forms', 'riict-intranet' ),
        'sync'         => __( '🔄 Sync', 'riict-intranet' ),
    );

    echo '<div class="riict-admin-tabs">';
    foreach ( $tabs as $key => $label ) {
        $class = $active === $key ? ' riict-admin-tab-active' : '';
        echo '<a href="' . esc_url( riict_admin_tab_url( $key ) ) . '" class="riict-admin-tab' . esc_attr( $class ) . '">' . esc_html( $label ) . '</a>';
    }
    echo '</div>';
}


/* ==================================================================
 * NACHRICHTEN
 * ================================================================== */

function riict_admin_notice() {
    $msgs = array(
        'saved'        => array( 'success', __( 'Settings saved.', 'riict-intranet' ) ),
        'abt_added'    => array( 'success', __( 'Department created.', 'riict-intranet' ) ),
        'abt_deleted'  => array( 'success', __( 'Department deleted.', 'riict-intranet' ) ),
        'art_added'    => array( 'success', __( 'Type created.', 'riict-intranet' ) ),
        'art_deleted'  => array( 'success', __( 'Type deleted.', 'riict-intranet' ) ),
        'user_created' => array( 'success', __( 'User created.', 'riict-intranet' ) ),
        'user_updated' => array( 'success', __( 'User updated.', 'riict-intranet' ) ),
        'user_deleted' => array( 'success', __( 'User deleted.', 'riict-intranet' ) ),
        'pages_generated' => array( 'success', __( 'Missing pages and folders have been created.', 'riict-intranet' ) ),
        'takeover_started' => array( 'success', __( 'Access taken over. The action has been logged.', 'riict-intranet' ) ),
        'pro_required'     => array( 'error',   __( 'This feature is part of the Pro license of RIICT Intranet.', 'riict-intranet' ) ),
        'takeover_ended'   => array( 'success', __( 'Access released again.', 'riict-intranet' ) ),
        'snapshot_created' => array( 'success', __( 'Snapshot created.', 'riict-intranet' ) ),
        'snapshot_busy'    => array( 'error',   __( 'A snapshot is already running. Please try again later.', 'riict-intranet' ) ),
        'snapshot_error'   => array( 'error',   __( 'Snapshot failed (check write permissions/disk space).', 'riict-intranet' ) ),
        'takeover_empty'   => array( 'error',   __( 'Please enter a reason.', 'riict-intranet' ) ),
        'empty'        => array( 'error', __( 'Please enter a name.', 'riict-intranet' ) ),
        'abt_exists'   => array( 'error', __( 'Department already exists.', 'riict-intranet' ) ),
        'art_exists'   => array( 'error', __( 'Type already exists.', 'riict-intranet' ) ),
        'user_empty'   => array( 'error', __( 'Please enter username, e-mail and password.', 'riict-intranet' ) ),
        'user_exists'  => array( 'error', __( 'Username already exists.', 'riict-intranet' ) ),
        'email_exists' => array( 'error', __( 'E-mail address is already in use.', 'riict-intranet' ) ),
        'pw_short'     => array( 'error', __( 'The password must have at least 6 characters.', 'riict-intranet' ) ),
        'self_delete'  => array( 'error', __( 'You cannot delete your own account.', 'riict-intranet' ) ),
    );

    if ( function_exists( 'riict_sync_admin_messages' ) ) {
        $msgs = array_merge( $msgs, riict_sync_admin_messages() );
    }

    if ( ! riict_has_query( 'msg' ) || ! isset( $msgs[ riict_query_key( 'msg' ) ] ) ) {
        return;
    }

    $m     = $msgs[ riict_query_key( 'msg' ) ];
    $class = $m[0] === 'success' ? 'riict-admin-success' : 'riict-admin-error';
    echo '<div class="riict-admin-notice ' . esc_attr( $class ) . '">' . esc_html( $m[1] ) . '</div>';
}


/* ==================================================================
 * AKTIONEN VERARBEITEN
 * ================================================================== */

function riict_admin_handle_actions() {
    if ( ! isset( $_POST['riict_admin_action'] ) ) {
        return;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_admin_nonce'] ?? '' ) ), 'riict_admin' ) ) {
        return;
    }

    $action = sanitize_key( $_POST['riict_admin_action'] );
    $tab    = 'settings';
    $msg    = '';

    // ------------------------------------------
    // EINSTELLUNGEN
    // ------------------------------------------
    if ( $action === 'save_settings' ) {
        riict_update_settings( array(
            'dashboard_page'       => absint( $_POST['dashboard_page'] ?? 0 ),
            'form_page'            => absint( $_POST['form_page'] ?? 0 ),
            'login_page'           => absint( $_POST['login_page'] ?? 0 ),
            'admin_page'           => absint( $_POST['admin_page'] ?? 0 ),
            'survey_page'          => absint( $_POST['survey_page'] ?? 0 ),
            'folders_page'         => absint( $_POST['folders_page'] ?? 0 ),
            'abt_pages'            => empty( $_POST['abt_pages'] ) ? 0 : 1,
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
        ) );
        $msg = 'saved';
    }

    // ------------------------------------------
    // FEHLENDE SEITEN & ORDNER ERZEUGEN
    // ------------------------------------------
    elseif ( $action === 'generate_pages' ) {
        $tab = 'seiten';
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

    // ------------------------------------------
    // ABTEILUNG HINZUFÜGEN
    // ------------------------------------------
    elseif ( $action === 'add_abteilung' ) {
        $tab = 'abteilungen';
        $name = sanitize_text_field( wp_unslash( $_POST['riict_item_name'] ?? '' ) );
        if ( empty( $name ) ) {
            $msg = 'empty';
        } else {
            $key = sanitize_key( $name );
            if ( empty( $key ) ) $key = 'abt-' . substr( md5( $name ), 0, 6 );
            $abt = riict_get_abteilungen();
            if ( isset( $abt[ $key ] ) ) {
                $msg = 'abt_exists';
            } else {
                add_role( riict_abt_role( $key ), ( __( 'Department:', 'riict-intranet' ) . ' ' ) . $name, array( 'read' => true ) );
                $abt[ $key ] = $name;
                update_option( 'riict_abteilungen', $abt );

                // Ordner + Abteilungsseite anlegen
                do_action( 'riict_abteilung_created', $key, $name );
                $msg = 'abt_added';
            }
        }
    }

    // ------------------------------------------
    // ABTEILUNG LÖSCHEN
    // ------------------------------------------
    elseif ( $action === 'delete_abteilung' ) {
        $tab = 'abteilungen';
        $key = sanitize_key( $_POST['key'] ?? '' );
        $abt = riict_get_abteilungen();
        if ( $key && isset( $abt[ $key ] ) ) {
            unset( $abt[ $key ] );
            update_option( 'riict_abteilungen', $abt );

            riict_remove_abteilung_role_from_users( $key );
            remove_role( riict_abt_role( $key ) );

            // Seite in den Papierkorb, Ordner archivieren
            do_action( 'riict_abteilung_deleted', $key );
            $msg = 'abt_deleted';
        }
    }

    // ------------------------------------------
    // ART HINZUFÜGEN
    // ------------------------------------------
    elseif ( $action === 'add_art' ) {
        $tab = 'arten';
        $name = sanitize_text_field( wp_unslash( $_POST['riict_item_name'] ?? '' ) );
        if ( empty( $name ) ) {
            $msg = 'empty';
        } else {
            $key = sanitize_key( $name );
            if ( empty( $key ) ) $key = 'art-' . substr( md5( $name ), 0, 6 );
            $arten = riict_get_arten();
            if ( isset( $arten[ $key ] ) ) {
                $msg = 'art_exists';
            } else {
                $arten[ $key ] = $name;
                update_option( 'riict_arten', $arten );
                $msg = 'art_added';
            }
        }
    }

    // ------------------------------------------
    // ART LÖSCHEN
    // ------------------------------------------
    elseif ( $action === 'delete_art' ) {
        $tab = 'arten';
        $key = sanitize_key( $_POST['key'] ?? '' );
        $arten = riict_get_arten();
        if ( $key && isset( $arten[ $key ] ) ) {
            unset( $arten[ $key ] );
            update_option( 'riict_arten', $arten );
            $msg = 'art_deleted';
        }
    }

    // ------------------------------------------
    // BENUTZER ERSTELLEN
    // ------------------------------------------
    elseif ( $action === 'create_user' ) {
        $tab = 'benutzer';
        $login    = sanitize_text_field( wp_unslash( $_POST['user_login'] ?? '' ) );
        $email    = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
        $password = isset( $_POST['user_pass'] ) ? $_POST['user_pass'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- passwords are stored unchanged, as WordPress core does.
        $first    = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last     = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
        $role     = riict_validate_main_role( sanitize_key( $_POST['user_role'] ?? 'subscriber' ) );
        $abts     = isset( $_POST['abteilungen'] ) ? array_map( 'sanitize_key', (array) $_POST['abteilungen'] ) : array();

        if ( empty( $login ) || empty( $email ) || empty( $password ) ) {
            $msg = 'user_empty';
        } elseif ( username_exists( $login ) ) {
            $msg = 'user_exists';
        } elseif ( email_exists( $email ) ) {
            $msg = 'email_exists';
        } elseif ( strlen( $password ) < 6 ) {
            $msg = 'pw_short';
        } else {
            $uid = wp_create_user( $login, $password, $email );
            if ( is_wp_error( $uid ) ) {
                $msg = 'user_empty';
            } else {
                wp_update_user( array(
                    'ID'         => $uid,
                    'first_name' => $first,
                    'last_name'  => $last,
                    'role'       => $role,
                ));
                $u = get_userdata( $uid );
                foreach ( riict_get_abteilungen() as $k => $n ) {
                    if ( in_array( $k, $abts, true ) ) {
                        $u->add_role( riict_abt_role( $k ) );
                    }
                }

                // Persönlicher Ordner + Benutzerseite
                riict_create_user_folder( $uid );
                if ( riict_user_pages_enabled() ) {
                    riict_user_page_get( $uid );
                }

                $msg = 'user_created';
            }
        }
    }

    // ------------------------------------------
    // BENUTZER AKTUALISIEREN
    // ------------------------------------------
    elseif ( $action === 'update_user' ) {
        $tab = 'benutzer';
        $uid      = absint( $_POST['user_id'] ?? 0 );
        $first    = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last     = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
        $email    = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
        $role     = riict_validate_main_role( sanitize_key( $_POST['user_role'] ?? 'subscriber' ) );
        $abts     = isset( $_POST['abteilungen'] ) ? array_map( 'sanitize_key', (array) $_POST['abteilungen'] ) : array();
        $new_pass = isset( $_POST['new_password'] ) ? $_POST['new_password'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- passwords are stored unchanged, as WordPress core does.

        if ( ! $uid || ! get_userdata( $uid ) ) {
            $msg = 'user_empty';
        } else {
            $update = array(
                'ID'         => $uid,
                'first_name' => $first,
                'last_name'  => $last,
                'email'      => $email,
                'role'       => $role,
            );
            if ( ! empty( $new_pass ) ) {
                $update['user_pass'] = $new_pass;
            }
            wp_update_user( $update );

            $u = get_userdata( $uid );
            foreach ( riict_get_abteilungen() as $k => $n ) {
                if ( in_array( $k, $abts, true ) ) {
                    $u->add_role( riict_abt_role( $k ) );
                } else {
                    $u->remove_role( riict_abt_role( $k ) );
                }
            }
            $msg = 'user_updated';
        }
    }

    // ------------------------------------------
    // PERSÖNLICHEN ORDNER ÜBERNEHMEN / FREIGEBEN
    // ------------------------------------------
    elseif ( $action === 'takeover_start' ) {
        $tab    = 'ordner';
        $slug   = sanitize_key( $_POST['slug'] ?? '' );
        $reason = sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) );
        $mins   = absint( $_POST['minutes'] ?? 0 );

        if ( ! $slug || $reason === '' ) {
            $msg = 'takeover_empty';
        } else {
            riict_folder_takeover_start( $slug, $mins, $reason );
            $msg = 'takeover_started';
        }
    }

    elseif ( $action === 'snapshot_now' ) {
        $tab = 'ordner';
        $res = riict_versions_create_snapshot( true );
        riict_versions_prune();
        $msg = ( $res === 'busy' ) ? 'snapshot_busy' : ( $res ? 'snapshot_created' : 'snapshot_error' );
    }

    elseif ( $action === 'takeover_end' ) {
        $tab  = 'ordner';
        $slug = sanitize_key( $_POST['slug'] ?? '' );
        if ( $slug ) {
            riict_folder_takeover_end( $slug );
            $msg = 'takeover_ended';
        }
    }

    // ------------------------------------------
    // BENUTZER LÖSCHEN
    // ------------------------------------------
    elseif ( $action === 'delete_user' ) {
        $tab = 'benutzer';
        $uid = absint( $_POST['user_id'] ?? 0 );
        if ( ! $uid ) {
            $msg = 'user_empty';
        } elseif ( $uid === get_current_user_id() ) {
            $msg = 'self_delete';
        } else {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            // Inhalte dem loeschenden Administrator zuweisen
            wp_delete_user( $uid, get_current_user_id() );
            $msg = 'user_deleted';
        }
    }

    // ------------------------------------------
    // SYNCHRONISATION
    // ------------------------------------------
    elseif ( strpos( $action, 'sync_' ) === 0 && function_exists( 'riict_sync_handle_admin_action' ) ) {
        $tab = 'sync';
        $msg = riict_sync_handle_admin_action( $action );
    }

    // Weiterleitung
    if ( $msg ) {
        wp_safe_redirect( add_query_arg( array( 'tab' => $tab, 'msg' => $msg ), remove_query_arg( 'edit' ) ) );
        exit;
    }
}
add_action( 'template_redirect', 'riict_admin_handle_actions' );


/* ==================================================================
 * NONCE FELD
 * ================================================================== */

function riict_admin_nonce_field() {
    wp_nonce_field( 'riict_admin', 'riict_admin_nonce' );
}


/* ==================================================================
 * TAB: EINSTELLUNGEN
 * ================================================================== */

function riict_admin_tab_settings() {
    $s = riict_get_settings();
    riict_admin_notice();
    ?>
    <h2 class="riict-admin-heading"><?php esc_html_e( 'Assign pages', 'riict-intranet' ); ?></h2>
    <p class="riict-admin-desc"><?php esc_html_e( 'Select the pages that contain the shortcodes.', 'riict-intranet' ); ?></p>

    <form method="post" class="riict-admin-form">
        <input type="hidden" name="riict_admin_action" value="save_settings">
        <?php riict_admin_nonce_field(); ?>

        <div class="riict-admin-field">
            <label for="s_dashboard"><?php esc_html_e( 'Dashboard page', 'riict-intranet' ); ?></label>
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( 'Page with <code>[intranet_dokumente]</code>', 'riict-intranet' ) ); ?></p>
            <?php wp_dropdown_pages( array( 'name' => 'dashboard_page', 'id' => 's_dashboard', 'selected' => (int) $s['dashboard_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
        </div>

        <div class="riict-admin-field">
            <label for="s_form"><?php esc_html_e( 'Form page', 'riict-intranet' ); ?></label>
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( 'Page with <code>[riict_form]</code>', 'riict-intranet' ) ); ?></p>
            <?php wp_dropdown_pages( array( 'name' => 'form_page', 'id' => 's_form', 'selected' => (int) $s['form_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
        </div>

        <div class="riict-admin-field">
            <label for="s_login"><?php esc_html_e( 'Login page', 'riict-intranet' ); ?></label>
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( 'Page with <code>[riict_login]</code>', 'riict-intranet' ) ); ?></p>
            <?php wp_dropdown_pages( array( 'name' => 'login_page', 'id' => 's_login', 'selected' => (int) $s['login_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
        </div>

        <div class="riict-admin-field">
            <label for="s_admin"><?php esc_html_e( 'Admin page', 'riict-intranet' ); ?></label>
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( 'Page with <code>[riict_admin]</code>', 'riict-intranet' ) ); ?></p>
            <?php wp_dropdown_pages( array( 'name' => 'admin_page', 'id' => 's_admin', 'selected' => (int) $s['admin_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
        </div>
        <div class="riict-admin-field">
            <label for="fe_survey"><?php esc_html_e( 'Survey/form page', 'riict-intranet' ); ?></label>
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( 'Page with <code>[riict_survey_list]</code> and <code>[riict_survey_builder]</code>', 'riict-intranet' ) ); ?></p>
            <?php wp_dropdown_pages( array( 'name' => 'survey_page', 'id' => 'fe_survey', 'selected' => (int) $s['survey_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
        </div>

        <div class="riict-admin-field">
            <label for="fe_folders"><?php esc_html_e( 'File store page', 'riict-intranet' ); ?></label>
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( 'Page with <code>[riict_folders]</code>', 'riict-intranet' ) ); ?></p>
            <?php wp_dropdown_pages( array( 'name' => 'folders_page', 'id' => 'fe_folders', 'selected' => (int) $s['folders_page'], 'show_option_none' => esc_html__( '— Please select —', 'riict-intranet' ), 'option_none_value' => 0 ) ); ?>
        </div>

        <h2 class="riict-admin-heading" style="margin-top:25px;"><?php esc_html_e( 'Automatic pages', 'riict-intranet' ); ?></h2>
        <p class="riict-admin-desc"><?php esc_html_e( 'A page with its own file store is created automatically for every department and every user.', 'riict-intranet' ); ?></p>

        <div class="riict-admin-field">
            <label class="riict-admin-check">
                <input type="checkbox" name="abt_pages" value="1" <?php checked( ! empty( $s['abt_pages'] ) ); ?>>
                <?php esc_html_e( 'Create department pages automatically', 'riict-intranet' ); ?>
            </label>
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( '<code>[riict_abteilung_page abt="{slug}"]</code> – forms, articles and file store of the department', 'riict-intranet' ) ); ?></p>
        </div>

        <div class="riict-admin-field">
            <label class="riict-admin-check">
                <input type="checkbox" name="user_pages" value="1" <?php checked( ! empty( $s['user_pages'] ) ); ?>>
                <?php esc_html_e( 'Create user pages automatically', 'riict-intranet' ); ?>
            </label>
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( '<code>[riict_user_page user="{ID}"]</code> – profile, own posts and personal file store', 'riict-intranet' ) ); ?></p>
        </div>

        <div class="riict-admin-field">
            <label for="fe_upv"><?php esc_html_e( 'Visibility of user pages', 'riict-intranet' ); ?></label>
            <select name="user_page_visibility" id="fe_upv">
                <option value="self" <?php selected( $s['user_page_visibility'], 'self' ); ?>><?php esc_html_e( '🔒 Only the user + admins', 'riict-intranet' ); ?></option>
                <option value="all" <?php selected( $s['user_page_visibility'], 'all' ); ?>><?php esc_html_e( '👥 All logged-in employees', 'riict-intranet' ); ?></option>
            </select>
            <p class="riict-admin-hint"><?php esc_html_e( 'The personal file store and private posts always stay visible to the owner only.', 'riict-intranet' ); ?></p>
        </div>

        <h2 class="riict-admin-heading" style="margin-top:25px;"><?php esc_html_e( 'Forms & files', 'riict-intranet' ); ?></h2>

        <div class="riict-admin-field">
            <label for="fe_surveyroles"><?php esc_html_e( 'Who can create forms?', 'riict-intranet' ); ?></label>
            <select name="survey_roles" id="fe_surveyroles">
                <option value="admin" <?php selected( $s['survey_roles'], 'admin' ); ?>><?php esc_html_e( 'Administrators only', 'riict-intranet' ); ?></option>
                <option value="editor" <?php selected( $s['survey_roles'], 'editor' ); ?>><?php esc_html_e( 'Editors and administrators', 'riict-intranet' ); ?></option>
                <option value="all" <?php selected( $s['survey_roles'], 'all' ); ?>><?php esc_html_e( 'All logged-in employees', 'riict-intranet' ); ?></option>
            </select>
            <p class="riict-admin-hint"><?php esc_html_e( 'Applies to the form editor, editing, deleting and the results including CSV export.', 'riict-intranet' ); ?></p>
        </div>

        <div class="riict-admin-field">
            <label for="fe_takeover"><?php esc_html_e( 'Duration of an emergency access (minutes)', 'riict-intranet' ); ?></label>
            <input type="number" name="takeover_minutes" id="fe_takeover" min="5" max="1440"
                   value="<?php echo esc_attr( (int) $s['takeover_minutes'] ); ?>" class="riict-admin-input" style="max-width:120px;">
            <p class="riict-admin-hint"><?php esc_html_e( 'Default when an administrator takes over a personal folder.', 'riict-intranet' ); ?></p>
        </div>

        <div class="riict-admin-field">
            <label class="riict-admin-check">
                <input type="checkbox" name="takeover_notify" value="1" <?php checked( ! empty( $s['takeover_notify'] ) ); ?>>
                <?php esc_html_e( 'Notify the user by e-mail on emergency access', 'riict-intranet' ); ?>
            </label>
        </div>

        <div class="riict-admin-field">
            <label class="riict-admin-check">
                <input type="checkbox" name="use_fpb" value="1" <?php checked( ! empty( $s['use_fpb'] ) ); ?>>
                <?php esc_html_e( 'Use the drag-and-drop editor for documents and news', 'riict-intranet' ); ?>
            </label>
            <p class="riict-admin-hint"><?php esc_html_e( 'Without the checkmark, the classic WordPress editor is used. Existing content is kept.', 'riict-intranet' ); ?></p>
        </div>

        <div class="riict-admin-field">
            <label class="riict-admin-check">
                <input type="checkbox" name="admin_all_abt" value="1" <?php checked( ! empty( $s['admin_all_abt'] ) ); ?>>
                <?php esc_html_e( 'Administrators see the file store of all departments', 'riict-intranet' ); ?>
            </label>
            <p class="riict-admin-hint"><?php esc_html_e( 'Without the checkmark, administrators also only see the folders and menu items of their own departments.', 'riict-intranet' ); ?></p>
        </div>

        <div class="riict-admin-field">
            <label for="fe_snapdays"><?php esc_html_e( 'Previous versions & recycle bin', 'riict-intranet' ); ?></label>
            <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                <select name="snapshot_days" id="fe_snapdays" class="riict-admin-input" style="max-width:240px;">
                    <option value="0" <?php selected( (int) $s['snapshot_days'], 0 ); ?>><?php esc_html_e( 'Off (deleting is permanent)', 'riict-intranet' ); ?></option>
                    <?php for ( $d = 1; $d <= 14; $d++ ) : ?>
                        <option value="<?php echo esc_attr( $d ); ?>" <?php selected( (int) $s['snapshot_days'], $d ); ?>><?php /* translators: %d: number of days */ echo esc_html( sprintf( _n( 'Keep %d day', 'Keep %d days', $d, 'riict-intranet' ), $d ) ); ?></option>
                    <?php endfor; ?>
                </select>
                <span><?php esc_html_e( 'Snapshot at', 'riict-intranet' ); ?></span>
                <select name="snapshot_hour" class="riict-admin-input" style="max-width:110px;">
                    <?php for ( $h = 0; $h <= 23; $h++ ) : ?>
                        <option value="<?php echo esc_attr( $h ); ?>" <?php selected( (int) $s['snapshot_hour'], $h ); ?>><?php echo esc_html( sprintf( '%02d:05', $h ) ); ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <p class="riict-admin-hint"><?php esc_html_e( 'Nightly snapshot of the file store plus recycle bin. Users restore deleted or previous files in the file browser themselves.', 'riict-intranet' ); ?></p>
        </div>

        <div class="riict-admin-field">
            <label class="riict-admin-check">
                <input type="checkbox" name="viewer" value="1" <?php checked( ! empty( $s['viewer'] ) ); ?>>
                <?php esc_html_e( 'View files in the file browser with one click (preview)', 'riict-intranet' ); ?>
            </label>
            <p class="riict-admin-hint"><?php esc_html_e( 'Images, PDF, text, docx, xlsx/xls/ods/csv, pptx and odt in the browser. doc, ppt, odp and rtf need LibreOffice on the server.', 'riict-intranet' ); ?><br>
            <?php echo function_exists( 'riict_viewer_status_text' ) ? esc_html( riict_viewer_status_text() ) : ''; ?></p>
            <input type="text" name="soffice_path" class="riict-admin-input" style="max-width:360px; margin-top:6px;" value="<?php echo esc_attr( $s['soffice_path'] ); ?>" placeholder="<?php esc_attr_e( 'LibreOffice path (empty = automatic)', 'riict-intranet' ); ?>">
        </div>

        <div class="riict-admin-field">
            <label for="fe_drawio"><?php esc_html_e( 'Drawings (draw.io)', 'riict-intranet' ); ?></label>
            <input type="url" name="drawio_url" id="fe_drawio" class="riict-admin-input" style="max-width:360px;" value="<?php echo esc_attr( $s['drawio_url'] ); ?>" placeholder="https://embed.diagrams.net/">
            <p class="riict-admin-hint"><?php echo wp_kses_post( __( 'Empty = official draw.io editor. Enter your own installation here (e.g. Docker <code>jgraph/drawio</code>).', 'riict-intranet' ) ); ?></p>
        </div>

        <div class="riict-admin-field">
            <label class="riict-admin-check">
                <input type="checkbox" name="office_links" value="1" <?php checked( ! empty( $s['office_links'] ) ); ?>>
                <?php esc_html_e( 'Show "Open in Office" links for Word, Excel and PowerPoint files', 'riict-intranet' ); ?>
            </label>
            <p class="riict-admin-hint"><?php esc_html_e( 'Opens the file in the installed Office application. Read-only without a WebDAV/WOPI server.', 'riict-intranet' ); ?></p>
        </div>

        <button type="submit" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '💾 Save', 'riict-intranet' ); ?></button>
    </form>
    <?php
}


/* ==================================================================
 * TAB: ABTEILUNGEN
 * ================================================================== */

function riict_admin_tab_abteilungen() {
    $abt = riict_get_abteilungen();
    riict_admin_notice();
    ?>
    <h2 class="riict-admin-heading"><?php esc_html_e( 'Manage departments', 'riict-intranet' ); ?></h2>
    <p class="riict-admin-desc"><?php esc_html_e( 'Departments are created as roles and assigned to users.', 'riict-intranet' ); ?></p>

    <form method="post" class="riict-admin-inline-form">
        <input type="hidden" name="riict_admin_action" value="add_abteilung">
        <?php riict_admin_nonce_field(); ?>
        <input type="text" name="riict_item_name" placeholder="<?php esc_attr_e( 'e.g. Sales, HR, IT ...', 'riict-intranet' ); ?>" class="riict-admin-input" required>
        <button type="submit" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '+ Add', 'riict-intranet' ); ?></button>
    </form>

    <?php if ( empty( $abt ) ) : ?>
        <div class="riict-admin-empty"><?php esc_html_e( 'No departments yet.', 'riict-intranet' ); ?></div>
    <?php else : ?>
        <table class="riict-admin-table">
            <thead>
                <tr><th><?php esc_html_e( 'Name', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Slug', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Contributor', 'riict-intranet' ); ?></th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ( $abt as $key => $name ) :
                    $count = count( get_users( array( 'role' => riict_abt_role( $key ) ) ) );
                ?>
                    <tr>
                        <td><strong><?php echo esc_html( $name ); ?></strong></td>
                        <td><code><?php echo esc_html( riict_abt_role( $key ) ); ?></code></td>
                        <td><?php echo intval( $count ); ?></td>
                        <td>
                            <?php if ( $count > 0 ) : ?>
                                <span class="riict-admin-badge-warn"><?php esc_html_e( 'In use', 'riict-intranet' ); ?></span>
                            <?php else : ?>
                                <form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Really delete?', 'riict-intranet' ) ) ); ?>);">
                                    <input type="hidden" name="riict_admin_action" value="delete_abteilung">
                                    <input type="hidden" name="key" value="<?php echo esc_attr( $key ); ?>">
                                    <?php riict_admin_nonce_field(); ?>
                                    <button type="submit" class="riict-admin-btn riict-admin-btn-danger riict-admin-btn-small"><?php esc_html_e( '🗑️ Delete', 'riict-intranet' ); ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?php
}


/* ==================================================================
 * TAB: ARTEN
 * ================================================================== */

function riict_admin_tab_arten() {
    $arten = riict_get_arten();
    riict_admin_notice();
    ?>
    <h2 class="riict-admin-heading"><?php esc_html_e( 'Manage types', 'riict-intranet' ); ?></h2>
    <p class="riict-admin-desc"><?php esc_html_e( 'Types classify posts (e.g. news, article, report). Every type gets its own page with a link in the menu.', 'riict-intranet' ); ?></p>

    <form method="post" class="riict-admin-inline-form">
        <input type="hidden" name="riict_admin_action" value="add_art">
        <?php riict_admin_nonce_field(); ?>
        <input type="text" name="riict_item_name" placeholder="<?php esc_attr_e( 'e.g. News, Article, Report ...', 'riict-intranet' ); ?>" class="riict-admin-input" required>
        <button type="submit" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '+ Add', 'riict-intranet' ); ?></button>
    </form>

    <?php if ( empty( $arten ) ) : ?>
        <div class="riict-admin-empty"><?php esc_html_e( 'No types yet.', 'riict-intranet' ); ?></div>
    <?php else : ?>
        <table class="riict-admin-table">
            <thead>
                <tr><th><?php esc_html_e( 'Name', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Slug', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Page / link', 'riict-intranet' ); ?></th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ( $arten as $key => $name ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html( $name ); ?></strong></td>
                        <td><code><?php echo esc_html( $key ); ?></code></td>
                        <td>
                            <?php $art_url = riict_art_page_url( $key ); ?>
                            <?php if ( $art_url ) : ?>
                                <a href="<?php echo esc_url( $art_url ); ?>"><?php echo esc_html( $art_url ); ?></a><br>
                            <?php endif; ?>
                            <code>[intranet_dokumente art="<?php echo esc_html( $key ); ?>"]</code>
                        </td>
                        <td>
                            <form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Really delete?', 'riict-intranet' ) ) ); ?>);">
                                <input type="hidden" name="riict_admin_action" value="delete_art">
                                <input type="hidden" name="key" value="<?php echo esc_attr( $key ); ?>">
                                <?php riict_admin_nonce_field(); ?>
                                <button type="submit" class="riict-admin-btn riict-admin-btn-danger riict-admin-btn-small"><?php esc_html_e( '🗑️ Delete', 'riict-intranet' ); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?php
}


/* ==================================================================
 * TAB: BENUTZER
 * ================================================================== */

function riict_admin_tab_benutzer() {
    riict_admin_notice();

    $abteilungen = riict_get_abteilungen();
    $edit_id     = riict_has_query( 'edit' ) ? riict_query_int( 'edit' ) : 0;

    // Bearbeiten-Modus
    if ( $edit_id && get_userdata( $edit_id ) ) {
        riict_admin_user_form( get_userdata( $edit_id ), $abteilungen );
        return;
    }

    $users = get_users( array( 'orderby' => 'registered', 'order' => 'DESC' ) );
    $roles = array(
        'administrator' => __( 'Admin', 'riict-intranet' ),
        'editor'        => __( 'Editor', 'riict-intranet' ),
        'author'        => __( 'Author', 'riict-intranet' ),
        'contributor'   => __( 'Contributor', 'riict-intranet' ),
        'subscriber'    => __( 'Subscriber', 'riict-intranet' ),
    );
    ?>
    <h2 class="riict-admin-heading"><?php esc_html_e( 'Manage users', 'riict-intranet' ); ?></h2>
    <p class="riict-admin-desc"><?php esc_html_e( 'Create users, edit them or assign departments.', 'riict-intranet' ); ?></p>

    <!-- Neuer Benutzer -->
    <div class="riict-admin-card">
        <h3 class="riict-admin-card-title"><?php esc_html_e( '➕ Create new user', 'riict-intranet' ); ?></h3>
        <form method="post" class="riict-admin-form">
            <input type="hidden" name="riict_admin_action" value="create_user">
            <?php riict_admin_nonce_field(); ?>

            <div class="riict-admin-grid">
                <div class="riict-admin-field">
                    <label for="nu_login"><?php esc_html_e( 'Username *', 'riict-intranet' ); ?></label>
                    <input type="text" name="user_login" id="nu_login" class="riict-admin-input" required>
                </div>
                <div class="riict-admin-field">
                    <label for="nu_email"><?php esc_html_e( 'E-mail *', 'riict-intranet' ); ?></label>
                    <input type="email" name="user_email" id="nu_email" class="riict-admin-input" required>
                </div>
                <div class="riict-admin-field">
                    <label for="nu_pass"><?php echo wp_kses_post( __( 'Password * <small>(min. 6)</small>', 'riict-intranet' ) ); ?></label>
                    <input type="password" name="user_pass" id="nu_pass" class="riict-admin-input" required minlength="6">
                </div>
                <div class="riict-admin-field">
                    <label for="nu_first"><?php esc_html_e( 'First name', 'riict-intranet' ); ?></label>
                    <input type="text" name="first_name" id="nu_first" class="riict-admin-input">
                </div>
                <div class="riict-admin-field">
                    <label for="nu_last"><?php esc_html_e( 'Last name', 'riict-intranet' ); ?></label>
                    <input type="text" name="last_name" id="nu_last" class="riict-admin-input">
                </div>
                <div class="riict-admin-field">
                    <label for="nu_role"><?php esc_html_e( 'Role', 'riict-intranet' ); ?></label>
                    <select name="user_role" id="nu_role" class="riict-admin-input">
                        <?php foreach ( $roles as $k => $v ) : ?>
                            <option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ( ! empty( $abteilungen ) ) : ?>
                <div class="riict-admin-field" style="margin-top:15px;">
                    <label><?php esc_html_e( 'Departments', 'riict-intranet' ); ?></label>
                    <div class="riict-admin-checkboxes">
                        <?php foreach ( $abteilungen as $k => $n ) : ?>
                            <label class="riict-admin-checkbox-label">
                                <input type="checkbox" name="abteilungen[]" value="<?php echo esc_attr( $k ); ?>">
                                <?php echo esc_html( $n ); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <button type="submit" class="riict-admin-btn riict-admin-btn-primary" style="margin-top:20px;"><?php esc_html_e( '👤 Create user', 'riict-intranet' ); ?></button>
        </form>
    </div>

    <!-- Benutzerliste -->
    <h3 class="riict-admin-heading" style="margin-top:30px;"><?php esc_html_e( 'All users (', 'riict-intranet' ); ?><?php echo count( $users ); ?>)</h3>

    <?php if ( empty( $users ) ) : ?>
        <div class="riict-admin-empty"><?php esc_html_e( 'No users.', 'riict-intranet' ); ?></div>
    <?php else : ?>
        <div class="riict-admin-user-list">
            <?php foreach ( $users as $u ) :
                $main  = riict_get_main_role( $u );
                $u_abt = riict_get_user_abts( $u );
                $self  = $u->ID === get_current_user_id();
            ?>
                <div class="riict-admin-user-card">
                    <div class="riict-admin-user-avatar"><?php echo get_avatar( $u->ID, 48 ); ?></div>
                    <div class="riict-admin-user-info">
                        <div class="riict-admin-user-name">
                            <?php echo esc_html( $u->display_name ); ?>
                            <?php if ( $self ) : ?><span class="riict-admin-badge-self"><?php esc_html_e( 'You', 'riict-intranet' ); ?></span><?php endif; ?>
                        </div>
                        <div class="riict-admin-user-meta">
                            <span class="riict-admin-badge-role"><?php echo esc_html( $roles[ $main ] ?? $main ); ?></span>
                            <?php foreach ( $u_abt as $n ) : ?>
                                <span class="riict-admin-badge-abt"><?php echo esc_html( $n ); ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="riict-admin-user-email"><?php echo esc_html( $u->user_email ); ?></div>
                    </div>
                    <div class="riict-admin-user-actions">
                        <a href="<?php echo esc_url( add_query_arg( 'edit', $u->ID, riict_admin_tab_url( 'benutzer' ) ) ); ?>" class="riict-admin-btn riict-admin-btn-edit riict-admin-btn-small"><?php esc_html_e( '✏️ Edit', 'riict-intranet' ); ?></a>
                        <?php if ( ! $self ) : ?>
                            <form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( sprintf( /* translators: %s: user's display name */ __( 'Delete user “%s”?', 'riict-intranet' ), $u->display_name ) ) ); ?>);">
                                <input type="hidden" name="riict_admin_action" value="delete_user">
                                <input type="hidden" name="user_id" value="<?php echo esc_attr( $u->ID ); ?>">
                                <?php riict_admin_nonce_field(); ?>
                                <button type="submit" class="riict-admin-btn riict-admin-btn-danger riict-admin-btn-small">🗑️</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php
}


/* ==================================================================
 * BENUTZER BEARBEITEN FORMULAR
 * ================================================================== */

function riict_admin_user_form( $user, $abteilungen ) {
    $roles = array(
        'administrator' => __( 'Admin', 'riict-intranet' ),
        'editor'        => __( 'Editor', 'riict-intranet' ),
        'author'        => __( 'Author', 'riict-intranet' ),
        'contributor'   => __( 'Contributor', 'riict-intranet' ),
        'subscriber'    => __( 'Subscriber', 'riict-intranet' ),
    );

    $main  = riict_get_main_role( $user );
    $u_abt = array_keys( riict_get_user_abts( $user ) );
    $back  = riict_admin_tab_url( 'benutzer' );
    ?>
    <h2 class="riict-admin-heading"><?php esc_html_e( '✏️ Edit user:', 'riict-intranet' ); ?> <?php echo esc_html( $user->display_name ); ?></h2>

    <div class="riict-admin-card">
        <form method="post" class="riict-admin-form">
            <input type="hidden" name="riict_admin_action" value="update_user">
            <input type="hidden" name="user_id" value="<?php echo esc_attr( $user->ID ); ?>">
            <?php riict_admin_nonce_field(); ?>

            <div class="riict-admin-grid">
                <div class="riict-admin-field">
                    <label><?php esc_html_e( 'Username', 'riict-intranet' ); ?></label>
                    <input type="text" value="<?php echo esc_attr( $user->user_login ); ?>" class="riict-admin-input" disabled>
                    <small class="riict-admin-hint"><?php esc_html_e( 'Cannot be changed.', 'riict-intranet' ); ?></small>
                </div>
                <div class="riict-admin-field">
                    <label for="eu_email">E-Mail</label>
                    <input type="email" name="user_email" id="eu_email" class="riict-admin-input" value="<?php echo esc_attr( $user->user_email ); ?>" required>
                </div>
                <div class="riict-admin-field">
                    <label for="eu_first"><?php esc_html_e( 'First name', 'riict-intranet' ); ?></label>
                    <input type="text" name="first_name" id="eu_first" class="riict-admin-input" value="<?php echo esc_attr( $user->first_name ); ?>">
                </div>
                <div class="riict-admin-field">
                    <label for="eu_last"><?php esc_html_e( 'Last name', 'riict-intranet' ); ?></label>
                    <input type="text" name="last_name" id="eu_last" class="riict-admin-input" value="<?php echo esc_attr( $user->last_name ); ?>">
                </div>
                <div class="riict-admin-field">
                    <label for="eu_role"><?php esc_html_e( 'Role', 'riict-intranet' ); ?></label>
                    <select name="user_role" id="eu_role" class="riict-admin-input">
                        <?php foreach ( $roles as $k => $v ) : ?>
                            <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $main, $k ); ?>><?php echo esc_html( $v ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="riict-admin-field">
                    <label for="eu_pass"><?php esc_html_e( 'New password', 'riict-intranet' ); ?></label>
                    <input type="password" name="new_password" id="eu_pass" class="riict-admin-input" placeholder="<?php esc_attr_e( 'Empty = keep', 'riict-intranet' ); ?>" minlength="6">
                    <small class="riict-admin-hint"><?php esc_html_e( 'At least 6 characters.', 'riict-intranet' ); ?></small>
                </div>
            </div>

            <?php if ( ! empty( $abteilungen ) ) : ?>
                <div class="riict-admin-field" style="margin-top:15px;">
                    <label><?php esc_html_e( 'Departments', 'riict-intranet' ); ?></label>
                    <div class="riict-admin-checkboxes">
                        <?php foreach ( $abteilungen as $k => $n ) : ?>
                            <label class="riict-admin-checkbox-label">
                                <input type="checkbox" name="abteilungen[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $u_abt ) ); ?>>
                                <?php echo esc_html( $n ); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="riict-admin-btn-group" style="margin-top:20px;">
                <button type="submit" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '💾 Save', 'riict-intranet' ); ?></button>
                <a href="<?php echo esc_url( $back ); ?>" class="riict-admin-btn riict-admin-btn-secondary"><?php esc_html_e( '← Back', 'riict-intranet' ); ?></a>
            </div>
        </form>
    </div>
    <?php
}