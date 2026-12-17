<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * BENUTZER-SEITEN
 * Pro Benutzer wird automatisch eine eigene Seite erstellt mit:
 *   – Profil (Name, Abteilungen, Statistik)
 *   – eigenen Beiträgen & Dokumenten
 *   – der persönlichen Dateiablage (virtuelles Verzeichnis)
 *
 * Aufruf über den Shortcode [riict_user_page].
 * ================================================================== */

/* ==================================================================
 * 1. EINSTELLUNGEN
 * ================================================================== */

function riict_user_pages_enabled() {
    $s = riict_get_settings();
    return ! empty( $s['user_pages'] );
}

/**
 * 'self' = nur der Benutzer selbst + Admins
 * 'all'  = alle eingeloggten Mitarbeiter sehen das Profil
 *          (Dateiablage und private Beiträge bleiben trotzdem privat)
 */
function riict_user_page_visibility() {
    $s = riict_get_settings();
    return ( ( $s['user_page_visibility'] ?? 'self' ) === 'all' ) ? 'all' : 'self';
}


/* ==================================================================
 * 2. SEITE ERSTELLEN / FINDEN
 * ================================================================== */

/**
 * Seiten-ID eines Benutzers holen – erstellt die Seite falls nötig.
 */
function riict_user_page_get( $user_id, $create = true ) {
    $user_id = (int) $user_id;
    if ( ! $user_id ) return 0;

    $user = get_userdata( $user_id );
    if ( ! $user ) return 0;

    $existing = get_posts( array(
        'post_type'        => 'page',
        'post_status'      => array( 'publish', 'draft', 'private' ),
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'meta_key'         => '_riict_user_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
        'meta_value'       => $user_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
        'no_found_rows'    => true,
    ) );
    if ( ! empty( $existing ) ) return (int) $existing[0];

    if ( ! $create ) return 0;

    $page_id = wp_insert_post( array(
        'post_title'   => ( __( 'Employee:', 'riict-intranet' ) . ' ' ) . $user->display_name,
        'post_name'    => 'benutzer-' . sanitize_title( $user->user_nicename ),
        'post_content' => '[riict_user_page user="' . $user_id . '"]',
        'post_type'    => 'page',
        'post_status'  => 'publish',
    ) );

    if ( is_wp_error( $page_id ) || ! $page_id ) return 0;

    update_post_meta( $page_id, '_riict_user_page', $user_id );

    // Persönlichen Ordner gleich mit anlegen
    riict_create_user_folder( $user_id );

    return (int) $page_id;
}

function riict_user_page_url( $user_id = 0 ) {
    $user_id = $user_id ? (int) $user_id : get_current_user_id();
    $id      = riict_user_page_get( $user_id, riict_user_pages_enabled() );
    if ( ! $id ) return '';
    $url = get_permalink( $id );
    return ( $url && ! is_wp_error( $url ) ) ? $url : '';
}

/**
 * Für alle vorhandenen Benutzer Seiten und Ordner anlegen.
 */
function riict_user_page_ensure_all() {
    $created = 0;
    $users   = get_users( array( 'fields' => array( 'ID' ), 'number' => 1000 ) );
    foreach ( $users as $u ) {
        $before = riict_user_page_get( $u->ID, false );
        riict_user_page_get( $u->ID, true );
        riict_create_user_folder( $u->ID );
        if ( ! $before ) $created++;
    }
    return $created;
}


/* ==================================================================
 * 3. HOOKS
 * ================================================================== */

function riict_user_page_on_register( $user_id ) {
    if ( ! riict_user_pages_enabled() ) return;
    riict_user_page_get( $user_id );
}
add_action( 'user_register', 'riict_user_page_on_register', 20 );

/**
 * Anzeigename geändert → Seitentitel nachziehen
 */
function riict_user_page_on_update( $user_id ) {
    $page_id = riict_user_page_get( $user_id, false );
    if ( ! $page_id ) return;

    $user = get_userdata( $user_id );
    if ( ! $user ) return;

    $title = ( __( 'Employee:', 'riict-intranet' ) . ' ' ) . $user->display_name;
    if ( get_the_title( $page_id ) !== $title ) {
        wp_update_post( array( 'ID' => $page_id, 'post_title' => $title ) );
    }
}
add_action( 'profile_update', 'riict_user_page_on_update' );

/**
 * Benutzer gelöscht → Seite in den Papierkorb.
 * Der persönliche Ordner bleibt erhalten (Datenverlust vermeiden).
 */
function riict_user_page_on_delete( $user_id ) {
    $page_id = riict_user_page_get( $user_id, false );
    if ( $page_id ) {
        wp_trash_post( $page_id );
    }
}
add_action( 'delete_user', 'riict_user_page_on_delete' );


/* ==================================================================
 * 4. ZUGRIFF
 * ================================================================== */

function riict_user_page_can_view( $user_id ) {
    if ( ! is_user_logged_in() ) return false;
    if ( current_user_can( 'manage_options' ) ) return true;
    if ( (int) $user_id === get_current_user_id() ) return true;
    return ( riict_user_page_visibility() === 'all' );
}

function riict_user_page_is_owner( $user_id ) {
    return current_user_can( 'manage_options' ) || (int) $user_id === get_current_user_id();
}

/**
 * Darf die persönliche Ablage dieses Benutzers angezeigt werden?
 * Administratoren nur bei aktiver Übernahme (siehe folder-system.php).
 */
function riict_user_page_can_manage_files( $user_id ) {
    if ( (int) $user_id === get_current_user_id() ) return true;
    return riict_folder_takeover_active( riict_user_folder_slug( $user_id ) );
}


/* ==================================================================
 * 5. SHORTCODE: [riict_user_page]
 *
 * Attribute:
 *   user       Benutzer-ID oder Login (Default: eingeloggter Benutzer)
 *   ablage     true|false – persönliche Dateiablage (Default: true)
 *   beitraege  true|false – eigene Beiträge (Default: true)
 *   profil     true|false – Profil-Kopf (Default: true)
 * ================================================================== */

function riict_user_page_shortcode( $atts ) {
    if ( ! is_user_logged_in() ) {
        return ( '<div class="riict-admin-notice riict-admin-error">' . esc_html__( 'Please log in.', 'riict-intranet' ) . '</div>' );
    }

    $atts = shortcode_atts( array(
        'user'      => '',
        'ablage'    => 'true',
        'beitraege' => 'true',
        'profil'    => 'true',
    ), $atts, 'riict_user_page' );

    // Benutzer ermitteln
    $user = null;
    if ( $atts['user'] !== '' ) {
        $user = is_numeric( $atts['user'] )
            ? get_userdata( (int) $atts['user'] )
            : get_user_by( 'login', sanitize_user( $atts['user'] ) );
    } else {
        $user = wp_get_current_user();
    }

    if ( ! $user || ! $user->ID ) {
        return ( '<div class="riict-admin-notice riict-admin-error">' . esc_html__( 'This user no longer exists.', 'riict-intranet' ) . '</div>' );
    }

    if ( ! riict_user_page_can_view( $user->ID ) ) {
        return ( '<div class="riict-admin-notice riict-admin-error">' . esc_html__( 'This page is only visible to the employee it belongs to.', 'riict-intranet' ) . '</div>' );
    }

    $is_owner   = riict_user_page_is_owner( $user->ID );
    $show_prof  = filter_var( $atts['profil'], FILTER_VALIDATE_BOOLEAN );
    $show_posts = filter_var( $atts['beitraege'], FILTER_VALIDATE_BOOLEAN );
    $can_files  = riict_user_page_can_manage_files( $user->ID );
    $show_abl   = filter_var( $atts['ablage'], FILTER_VALIDATE_BOOLEAN ) && $can_files;
    $is_takeover = $can_files && (int) $user->ID !== get_current_user_id();

    // Abteilungen
    $abts = riict_get_user_abts( $user );

    // Beiträge
    $posts = array();
    if ( $show_posts ) {
        $all = get_posts( array(
            'post_type'      => array( 'riict_document', 'riict_news' ),
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'author'         => $user->ID,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ) );
        foreach ( $all as $p ) {
            // Private Beiträge nur für den Besitzer / Admins
            $zugriff = get_post_meta( $p->ID, '_riict_zugriff', true ) ?: 'alle';
            if ( $zugriff === 'privat' && ! $is_owner ) continue;
            $posts[] = $p;
        }
    }

    // Persönliche Ablage
    $user_root  = '';
    $file_count = 0;
    if ( $show_abl && function_exists( 'riict_folders_render_browser' ) ) {
        $user_root  = riict_create_user_folder( $user->ID );
        $file_count = $user_root ? riict_count_items( riict_folders_base() . '/' . $user_root ) : 0;
    }

    $current_folder = riict_query_path( 'folder' );

    $arten      = riict_get_arten();
    $form_url   = riict_form_url();
    $vis_labels = array(
        'oeffentlich' => array( __( '🌐 Public', 'riict-intranet' ), 'riict-doc-vis-public' ),
        'alle'        => array( __( '👥 All employees', 'riict-intranet' ), 'riict-doc-vis-all' ),
        'abteilung'   => array( __( '🏢 Department', 'riict-intranet' ), 'riict-doc-vis-abt' ),
        'privat'      => array( __( '🔒 Private', 'riict-intranet' ), 'riict-doc-vis-private' ),
    );

    ob_start();
    ?>
    <div class="riict-user-page">

        <?php /* ==================== PROFIL ==================== */ ?>
        <?php if ( $show_prof ) : ?>
            <div class="riict-user-page-header">
                <div class="riict-user-page-avatar"><?php echo get_avatar( $user->ID, 72 ); ?></div>
                <div class="riict-user-page-info">
                    <h2><?php echo esc_html( $user->display_name ); ?></h2>
                    <?php if ( ! empty( $abts ) ) : ?>
                        <div class="riict-user-page-abts">
                            <?php foreach ( $abts as $k => $n ) :
                                $abt_url = function_exists( 'riict_abt_page_url' ) ? riict_abt_page_url( $k ) : ''; ?>
                                <?php if ( $abt_url ) : ?>
                                    <a class="riict-user-page-abt" href="<?php echo esc_url( $abt_url ); ?>">🏢 <?php echo esc_html( $n ); ?></a>
                                <?php else : ?>
                                    <span class="riict-user-page-abt">🏢 <?php echo esc_html( $n ); ?></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ( $is_owner ) : ?>
                        <div class="riict-user-page-email"><?php echo esc_html( $user->user_email ); ?></div>
                    <?php endif; ?>
                </div>
                <div class="riict-user-page-stats">
                    <div class="riict-us-stat">
                        <span class="riict-us-stat-num"><?php echo intval( count( $posts ) ); ?></span>
                        <span class="riict-us-stat-label"><?php esc_html_e( 'Posts', 'riict-intranet' ); ?></span>
                    </div>
                    <?php if ( $show_abl ) : ?>
                        <div class="riict-us-stat">
                            <span class="riict-us-stat-num"><?php echo intval( $file_count ); ?></span>
                            <span class="riict-us-stat-label"><?php esc_html_e( 'Files', 'riict-intranet' ); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php /* ==================== BEITRÄGE ==================== */ ?>
        <?php if ( $show_posts ) : ?>
            <h3 class="riict-abt-section-title" id="riict-user-beitraege"><?php esc_html_e( '📄 Posts & documents', 'riict-intranet' ); ?></h3>

            <?php if ( $is_owner && $form_url ) : ?>
                <div class="riict-dashboard-buttons">
                    <a href="<?php echo esc_url( $form_url ); ?>" class="riict-new-post-btn"><?php esc_html_e( '+ New post / document', 'riict-intranet' ); ?></a>
                </div>
            <?php endif; ?>

            <?php if ( empty( $posts ) ) : ?>
                <div class="riict-folders-empty"><?php esc_html_e( 'No posts yet.', 'riict-intranet' ); ?></div>
            <?php else : ?>
                <div class="riict-doc-grid">
                    <?php foreach ( $posts as $p ) :
                        $zugriff  = get_post_meta( $p->ID, '_riict_zugriff', true ) ?: 'alle';
                        $art_key  = get_post_meta( $p->ID, '_riict_art', true );
                        $art_name = $arten[ $art_key ] ?? '';
                        $file_url = get_post_meta( $p->ID, '_riict_doc_file_url', true );
                        $vis      = $vis_labels[ $zugriff ] ?? $vis_labels['alle'];
                    ?>
                        <div class="riict-doc-card">
                            <div class="riict-doc-icon"><?php echo $p->post_type === 'riict_news' ? '📰' : '📄'; ?></div>

                            <?php if ( $art_name ) : ?>
                                <span class="riict-doc-art"><?php echo esc_html( $art_name ); ?></span>
                            <?php endif; ?>
                            <span class="riict-doc-visibility <?php echo esc_attr( $vis[1] ); ?>"><?php echo esc_html( $vis[0] ); ?></span>

                            <h3 class="riict-doc-title">
                                <a href="<?php echo esc_url( get_permalink( $p ) ); ?>"><?php echo esc_html( $p->post_title ); ?></a>
                            </h3>

                            <div class="riict-doc-excerpt">
                                <?php echo esc_html( riict_content_excerpt( $p->post_content, 22 ) ); ?>
                            </div>

                            <div class="riict-doc-meta">
                                📅 <?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $p->post_date ) ) ); ?>
                            </div>

                            <div class="riict-btn-group">
                                <a class="riict-doc-download-btn" href="<?php echo esc_url( get_permalink( $p ) ); ?>"><?php esc_html_e( '👁️ View', 'riict-intranet' ); ?></a>
                                <?php if ( $file_url ) : ?>
                                    <a class="riict-edit-btn" href="<?php echo esc_url( $file_url ); ?>" target="_blank"><?php esc_html_e( '⬇️ File', 'riict-intranet' ); ?></a>
                                <?php endif; ?>
                                <?php if ( $is_owner && $form_url ) : ?>
                                    <a class="riict-edit-btn" href="<?php echo esc_url( add_query_arg( 'edit_id', $p->ID, $form_url ) ); ?>">✏️</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php /* ==================== PERSÖNLICHE ABLAGE ==================== */ ?>
        <?php if ( $show_abl && $user_root ) : ?>
            <h3 class="riict-abt-section-title"><?php esc_html_e( '🗄️ Personal file store', 'riict-intranet' ); ?></h3>
            <?php if ( $is_takeover ) : ?>
                <div class="riict-admin-notice riict-admin-warn">
                    <?php esc_html_e( '⚠️ Emergency access active. You are viewing the personal file store of', 'riict-intranet' ); ?>
                    <strong><?php echo esc_html( $user->display_name ); ?></strong><?php esc_html_e( '. Access is time-limited and has been logged.', 'riict-intranet' ); ?>
                </div>
            <?php else : ?>
                <p class="riict-folders-desc"><?php esc_html_e( 'These files are only visible to you – administrators have no access either, unless they explicitly take over.', 'riict-intranet' ); ?></p>
            <?php endif; ?>
            <?php
            riict_folders_show_notice();
            riict_folders_render_browser( array(
                'root'      => $user_root,
                'current'   => $current_folder,
                'anchor'    => 'riict-ablage',
                'can_write' => true,
            ) );
            ?>
        <?php endif; ?>

    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'riict_user_page', 'riict_user_page_shortcode' );


/* ==================================================================
 * 6. SHORTCODE: [riict_user_page_link]
 * ================================================================== */

function riict_user_page_link_shortcode( $atts ) {
    if ( ! is_user_logged_in() ) return '';

    $atts = shortcode_atts( array(
        'text'  => __( '👤 My page', 'riict-intranet' ),
        'class' => 'riict-us-nav-item',
    ), $atts, 'riict_user_page_link' );

    $url = riict_user_page_url();
    if ( ! $url ) return '';

    return '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $atts['class'] ) . '">' . esc_html( $atts['text'] ) . '</a>';
}
add_shortcode( 'riict_user_page_link', 'riict_user_page_link_shortcode' );


/* ==================================================================
 * 7. SHORTCODE: [riict_benutzer_liste]
 * Übersicht aller Mitarbeiterseiten
 * ================================================================== */

function riict_benutzer_liste_shortcode( $atts ) {
    if ( ! is_user_logged_in() ) return '';

    $atts = shortcode_atts( array(
        'abt' => '',   // optional auf eine Abteilung einschränken
    ), $atts, 'riict_benutzer_liste' );

    if ( riict_user_page_visibility() !== 'all' && ! current_user_can( 'manage_options' ) ) {
        return ( '<div class="riict-folders-empty">' . esc_html__( 'The employee pages are not shared.', 'riict-intranet' ) . '</div>' );
    }

    $args = array( 'number' => 500, 'orderby' => 'display_name' );
    $key  = sanitize_key( $atts['abt'] );
    if ( $key ) {
        $args['role'] = riict_abt_role( $key );
    }
    $users = get_users( $args );

    if ( empty( $users ) ) {
        return ( '<div class="riict-folders-empty">' . esc_html__( 'No employees found.', 'riict-intranet' ) . '</div>' );
    }

    ob_start();
    echo '<div class="riict-folders-grid">';
    foreach ( $users as $u ) {
        $url  = riict_user_page_url( $u->ID );
        $abts = riict_get_user_abts( $u );
        $meta = ! empty( $abts ) ? implode( ', ', $abts ) : __( 'No department', 'riict-intranet' );
        ?>
        <a href="<?php echo esc_url( $url ? $url : '#' ); ?>" class="riict-folder-card">
            <div class="riict-folder-icon"><?php echo get_avatar( $u->ID, 40 ); ?></div>
            <div class="riict-folder-name"><?php echo esc_html( $u->display_name ); ?></div>
            <div class="riict-folder-meta"><?php echo esc_html( $meta ); ?></div>
        </a>
        <?php
    }
    echo '</div>';
    return ob_get_clean();
}
add_shortcode( 'riict_benutzer_liste', 'riict_benutzer_liste_shortcode' );


/* ==================================================================
 * 8. ADMIN-TAB: Seiten (Abteilungen & Benutzer)
 * ================================================================== */

function riict_pages_admin_tab() {
    if ( function_exists( 'riict_admin_notice' ) ) {
        riict_admin_notice();
    }

    $abteilungen = riict_get_abteilungen();
    $users       = get_users( array( 'number' => 500, 'orderby' => 'display_name' ) );
    ?>
    <h2 class="riict-admin-heading"><?php esc_html_e( 'Automatic pages', 'riict-intranet' ); ?></h2>
    <p class="riict-admin-desc">
        <?php esc_html_e( 'A page is created automatically for every department and every user. Missing pages can be generated here at any time.', 'riict-intranet' ); ?>
    </p>

    <form method="post" class="riict-admin-inline-form">
        <input type="hidden" name="riict_admin_action" value="generate_pages">
        <?php riict_admin_nonce_field(); ?>
        <button type="submit" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '🔄 Create missing pages & folders now', 'riict-intranet' ); ?></button>
    </form>

    <h3 class="riict-admin-heading" style="margin-top:25px;"><?php esc_html_e( '🏢 Department pages', 'riict-intranet' ); ?></h3>
    <?php if ( empty( $abteilungen ) ) : ?>
        <div class="riict-admin-empty"><?php esc_html_e( 'No departments yet.', 'riict-intranet' ); ?></div>
    <?php else : ?>
        <table class="riict-admin-table">
            <thead><tr><th><?php esc_html_e( 'Department', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Page', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Folder', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Shortcode', 'riict-intranet' ); ?></th></tr></thead>
            <tbody>
            <?php foreach ( $abteilungen as $key => $name ) :
                $url    = riict_abt_page_url( $key );
                $folder = riict_folders_base() . '/' . $key; ?>
                <tr>
                    <td><strong><?php echo esc_html( $name ); ?></strong></td>
                    <td>
                        <?php if ( $url ) : ?>
                            <a href="<?php echo esc_url( $url ); ?>" target="_blank"><?php esc_html_e( 'Open page', 'riict-intranet' ); ?></a>
                        <?php else : ?>—<?php endif; ?>
                    </td>
                    <td><?php echo is_dir( $folder ) ? '✅ ' . intval( riict_count_items( $folder ) ) . ( ' ' . esc_html__( 'Elements', 'riict-intranet' ) ) : '—'; ?></td>
                    <td><code>[riict_abteilung_page abt="<?php echo esc_html( $key ); ?>"]</code></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3 class="riict-admin-heading" style="margin-top:25px;"><?php esc_html_e( '👤 User pages', 'riict-intranet' ); ?></h3>
    <p class="riict-admin-hint">
        <?php esc_html_e( 'Visibility:', 'riict-intranet' ); ?> <strong><?php echo riict_user_page_visibility() === 'all' ? esc_html__( 'All employees see the profiles', 'riict-intranet' ) : esc_html__( 'Only the user + admins', 'riict-intranet' ); ?></strong>
        <?php echo wp_kses_post( __( '– can be changed in the “Settings” tab.<br> Administrators have no access to the <strong>personal file store</strong>. Emergency access in the <strong>📂 Folders</strong> tab.', 'riict-intranet' ) ); ?>
    </p>
    <table class="riict-admin-table">
        <thead><tr><th><?php esc_html_e( 'User', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Page', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Personal folder', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Shortcode', 'riict-intranet' ); ?></th></tr></thead>
        <tbody>
        <?php foreach ( $users as $u ) :
            $pid    = riict_user_page_get( $u->ID, false );
            $url    = $pid ? get_permalink( $pid ) : '';
            $rel    = riict_user_folder_path( $u->ID );
            $folder = riict_folders_base() . '/' . $rel; ?>
            <tr>
                <td><strong><?php echo esc_html( $u->display_name ); ?></strong><br><small><?php echo esc_html( $u->user_login ); ?></small></td>
                <td>
                    <?php if ( $url ) : ?>
                        <a href="<?php echo esc_url( $url ); ?>" target="_blank"><?php esc_html_e( 'Open page', 'riict-intranet' ); ?></a>
                    <?php else : ?>
                        <span class="riict-admin-badge-warn">fehlt</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ( is_dir( $folder ) ) : ?>
                        <code><?php echo esc_html( $rel ); ?></code>
                        <?php if ( riict_folder_takeover_active( riict_user_folder_slug( $u->ID ) ) ) : ?>
                            <span class="riict-admin-badge-warn"><?php esc_html_e( 'Access taken over', 'riict-intranet' ); ?></span>
                        <?php endif; ?>
                    <?php else : ?>—<?php endif; ?>
                </td>
                <td><code>[riict_user_page user="<?php echo intval( $u->ID ); ?>"]</code></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}
