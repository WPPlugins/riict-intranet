<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * ABTEILUNGS-SEITEN
 * Pro Abteilung wird automatisch eine eigene Seite erstellt mit:
 *   – Formularen der Abteilung
 *   – freigegebenen Artikeln der Abteilung
 *   – der Dateiablage der Abteilung (virtuelles Verzeichnis)
 * ================================================================== */

/**
 * Seiten-ID einer Abteilung holen – erstellt die Seite falls nötig
 */
function riict_abt_page_get( $key, $name = '', $create = true ) {
    $key = sanitize_key( $key );
    if ( empty( $key ) ) return 0;

    // Existiert bereits eine Seite für diese Abteilung?
    $existing = get_posts( array(
        'post_type'        => 'page',
        'post_status'      => array( 'publish', 'draft', 'private' ),
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'meta_key'         => '_riict_abt_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
        'meta_value'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
        'no_found_rows'    => true,
    ) );
    if ( ! empty( $existing ) ) return (int) $existing[0];

    if ( ! $create ) return 0;

    // Namen ermitteln, falls nicht mitgegeben
    if ( empty( $name ) ) {
        $abt  = riict_get_abteilungen();
        $name = $abt[ $key ] ?? $key;
    }

    $page_id = wp_insert_post( array(
        'post_title'   => ( __( 'Department:', 'riict-intranet' ) . ' ' ) . $name,
        'post_name'    => 'abteilung-' . sanitize_title( $key ),
        'post_content' => '[riict_abteilung_page abt="' . $key . '"]',
        'post_type'    => 'page',
        'post_status'  => 'publish',
    ) );

    if ( is_wp_error( $page_id ) || ! $page_id ) return 0;

    update_post_meta( $page_id, '_riict_abt_page', $key );
    return (int) $page_id;
}

/**
 * URL der Abteilungsseite
 */
function riict_abt_page_url( $key ) {
    $settings = riict_get_settings();
    $id = riict_abt_page_get( $key, '', ! empty( $settings['abt_pages'] ) );
    if ( ! $id ) return '';
    $url = get_permalink( $id );
    return ( $url && ! is_wp_error( $url ) ) ? $url : '';
}

/**
 * Sicherstellen, dass jede Abteilung eine Seite besitzt
 */
function riict_abt_page_ensure_all() {
    foreach ( riict_get_abteilungen() as $key => $name ) {
        riict_abt_page_get( $key, $name );
    }
}

/**
 * Hook: Abteilung erstellt → Seite anlegen
 */
function riict_abt_page_on_create( $key, $name = '' ) {
    $settings = riict_get_settings();
    if ( empty( $settings['abt_pages'] ) ) return;
    riict_abt_page_get( $key, $name );
}
add_action( 'riict_abteilung_created', 'riict_abt_page_on_create', 10, 2 );

/**
 * Hook: Abteilung gelöscht → Seite in den Papierkorb
 */
function riict_abt_page_on_delete( $key ) {
    $pages = get_posts( array(
        'post_type'        => 'page',
        'post_status'      => 'any',
        'posts_per_page'   => -1,
        'fields'           => 'ids',
        'meta_key'         => '_riict_abt_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
        'meta_value'       => sanitize_key( $key ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
    ) );
    foreach ( $pages as $pid ) {
        wp_trash_post( $pid );
    }
}
add_action( 'riict_abteilung_deleted', 'riict_abt_page_on_delete' );


/* ==================================================================
 * SICHTBARKEIT: Darf der aktuelle Besucher diesen Artikel sehen?
 * ================================================================== */

function riict_abt_page_can_view( $post, $abt_key ) {
    $zugriff = get_post_meta( $post->ID, '_riict_zugriff', true );
    if ( empty( $zugriff ) ) $zugriff = 'alle';

    if ( $zugriff === 'oeffentlich' ) return true;
    if ( $zugriff === 'alle' )        return is_user_logged_in();
    if ( $zugriff === 'abteilung' )   return current_user_can( 'manage_options' ) || riict_user_in_abteilung( $abt_key );
    if ( $zugriff === 'privat' )      return current_user_can( 'manage_options' ) || (int) $post->post_author === get_current_user_id();

    return false;
}


/* ==================================================================
 * SHORTCODE: [riict_abteilung_page abt="verkauf"]
 *
 * Attribute:
 *   abt      Slug der Abteilung (Pflicht)
 *   ablage   true|false – Dateiablage anzeigen (Default: true)
 *   artikel  true|false – Artikel anzeigen (Default: true)
 *   formulare true|false – Formulare anzeigen (Default: true)
 * ================================================================== */

function riict_abteilung_page_shortcode( $atts ) {
    $atts = shortcode_atts( array(
        'abt'       => '',
        'ablage'    => 'true',
        'artikel'   => 'true',
        'formulare' => 'true',
    ), $atts, 'riict_abteilung_page' );

    $key = sanitize_key( $atts['abt'] );
    $abt = riict_get_abteilungen();

    if ( empty( $key ) || ! isset( $abt[ $key ] ) ) {
        return ( '<div class="riict-admin-notice riict-admin-error">' . esc_html__( 'This department no longer exists.', 'riict-intranet' ) . '</div>' );
    }
    $name = $abt[ $key ];

    $show_ablage = filter_var( $atts['ablage'], FILTER_VALIDATE_BOOLEAN );
    $show_arts   = filter_var( $atts['artikel'], FILTER_VALIDATE_BOOLEAN );
    $show_forms  = filter_var( $atts['formulare'], FILTER_VALIDATE_BOOLEAN );

    /* ---------------------------------------------------------
     * FALLS EIN FORMULAR AUFGERUFEN WURDE (?survey=...)
     * ------------------------------------------------------- */
    $fill_slug = riict_has_query( 'survey' ) ? riict_query_text( 'survey' ) : '';
    if ( $fill_slug ) {
        $parts = explode( '/', $fill_slug );
        if ( ( $parts[0] ?? '' ) === $key ) {
            return riict_survey_render_fill( $fill_slug );
        }
    }

    /* ---------------------------------------------------------
     * FORMULARE DIESER ABTEILUNG
     * ------------------------------------------------------- */
    $forms = array();
    if ( $show_forms && function_exists( 'riict_survey_scanned_forms' ) ) {
        foreach ( riict_survey_scanned_forms() as $slug => $f ) {
            if ( ( $f['folder'] ?? '' ) === $key ) {
                $forms[ $slug ] = $f;
            }
        }
    }

    /* ---------------------------------------------------------
     * ARTIKEL DIESER ABTEILUNG (Dokumente + News)
     * ------------------------------------------------------- */
    $posts = array();
    if ( $show_arts ) {
        $all = get_posts( array(
            'post_type'      => array( 'riict_document', 'riict_news' ),
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'meta_key'       => '_riict_abteilung', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
            'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
            'orderby'        => 'date',
            'order'          => 'DESC',
        ) );
        foreach ( $all as $p ) {
            if ( riict_abt_page_can_view( $p, $key ) ) $posts[] = $p;
        }
    }

    /* ---------------------------------------------------------
     * DATEIABLAGE DIESER ABTEILUNG
     * ------------------------------------------------------- */
    $ablage_ok = $show_ablage
        && function_exists( 'riict_folders_render_browser' )
        && riict_user_can_access_folder( $key );

    if ( $ablage_ok ) {
        riict_create_abteilung_folder( $key );
    }

    $current_folder = riict_query_path( 'folder' );
    $file_count     = $ablage_ok ? riict_count_items( riict_folders_base() . '/' . $key ) : 0;

    $arten = riict_get_arten();

    $vis_labels = array(
        'oeffentlich' => array( __( '🌐 Public', 'riict-intranet' ), 'riict-doc-vis-public' ),
        'alle'        => array( __( '👥 All employees', 'riict-intranet' ), 'riict-doc-vis-all' ),
        'abteilung'   => array( __( '🏢 Department', 'riict-intranet' ), 'riict-doc-vis-abt' ),
        'privat'      => array( __( '🔒 Private', 'riict-intranet' ), 'riict-doc-vis-private' ),
    );

    ob_start();
    ?>
    <div class="riict-abt-page">

        <div class="riict-abt-page-header">
            <h2>🏢 <?php echo esc_html( $name ); ?></h2>
            <p class="riict-abt-page-count">
                <?php echo count( $posts ); ?> <?php esc_html_e( 'articles ·', 'riict-intranet' ); ?>
                <?php echo count( $forms ); ?> <?php esc_html_e( 'Forms', 'riict-intranet' ); ?><?php if ( $ablage_ok ) : ?> ·
                <?php echo intval( $file_count ); ?> <?php esc_html_e( 'items in the file store', 'riict-intranet' ); ?><?php endif; ?>
            </p>
        </div>

        <?php /* ==================== SPRUNGMARKEN ==================== */ ?>
        <div class="riict-abt-jump">
            <?php if ( ! empty( $forms ) ) : ?><a href="#riict-abt-formulare"><?php esc_html_e( '📋 Forms', 'riict-intranet' ); ?></a><?php endif; ?>
            <?php if ( $show_arts ) : ?><a href="#riict-abt-artikel"><?php esc_html_e( '📄 Articles', 'riict-intranet' ); ?></a><?php endif; ?>
            <?php if ( $ablage_ok ) : ?><a href="#riict-ablage"><?php esc_html_e( '📂 File store', 'riict-intranet' ); ?></a><?php endif; ?>
        </div>

        <?php /* ==================== FORMULARE ==================== */ ?>
        <?php if ( ! empty( $forms ) ) : ?>
            <h3 class="riict-abt-section-title" id="riict-abt-formulare"><?php esc_html_e( '📋 Forms', 'riict-intranet' ); ?></h3>
            <div class="riict-survey-list" style="margin-bottom: 30px;">
                <?php foreach ( $forms as $slug => $f ) :
                    $count    = riict_survey_count_responses( $slug );
                    $fill_url = add_query_arg( 'survey', $slug );
                ?>
                    <div class="riict-survey-card">
                        <div class="riict-survey-card-icon">📋</div>
                        <div class="riict-survey-card-info">
                            <div class="riict-survey-card-title"><?php echo esc_html( $f['title'] ); ?></div>
                            <div class="riict-survey-card-meta">
                                <?php echo intval( $f['fields'] ); ?> <?php esc_html_e( 'questions ·', 'riict-intranet' ); ?>
                                <?php echo intval( $count ); ?> <?php esc_html_e( 'Answers', 'riict-intranet' ); ?>
                            </div>
                            <?php if ( ! empty( $f['desc'] ) ) : ?>
                                <div class="riict-survey-card-desc"><?php echo esc_html( $f['desc'] ); ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="riict-survey-card-actions">
                            <a href="<?php echo esc_url( $fill_url ); ?>" class="riict-survey-btn riict-survey-btn-fill"><?php esc_html_e( '✏️ Fill in', 'riict-intranet' ); ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php /* ==================== ARTIKEL ==================== */ ?>
        <?php if ( $show_arts ) : ?>
            <h3 class="riict-abt-section-title" id="riict-abt-artikel"><?php esc_html_e( '📄 Articles', 'riict-intranet' ); ?></h3>

            <?php if ( empty( $posts ) ) : ?>
                <div class="riict-folders-empty"><?php esc_html_e( 'No published articles in this department yet.', 'riict-intranet' ); ?></div>
            <?php else : ?>
                <div class="riict-doc-grid">
                    <?php foreach ( $posts as $p ) :
                        $zugriff  = get_post_meta( $p->ID, '_riict_zugriff', true ) ?: 'alle';
                        $art_key  = get_post_meta( $p->ID, '_riict_art', true );
                        $art_name = $arten[ $art_key ] ?? '';
                        $author   = get_userdata( $p->post_author );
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
                                📅 <?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $p->post_date ) ) ); ?> ·
                                ✍️ <?php echo esc_html( $author ? $author->display_name : __( 'Unknown', 'riict-intranet' ) ); ?>
                            </div>

                            <div class="riict-btn-group">
                                <a class="riict-doc-download-btn" href="<?php echo esc_url( get_permalink( $p ) ); ?>"><?php esc_html_e( '👁️ View', 'riict-intranet' ); ?></a>
                                <?php if ( $file_url ) : ?>
                                    <a class="riict-edit-btn" href="<?php echo esc_url( $file_url ); ?>" target="_blank"><?php esc_html_e( '⬇️ File', 'riict-intranet' ); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php /* ==================== DATEIABLAGE ==================== */ ?>
        <?php if ( $show_ablage ) : ?>
            <h3 class="riict-abt-section-title"><?php esc_html_e( '📂 File store', 'riict-intranet' ); ?></h3>

            <?php if ( ! $ablage_ok ) : ?>
                <div class="riict-folders-empty">
                    <?php esc_html_e( 'The file store of this department is only visible to its members.', 'riict-intranet' ); ?>
                </div>
            <?php else : ?>
                <?php
                riict_folders_show_notice();
                riict_folders_render_browser( array(
                    'root'      => $key,
                    'current'   => $current_folder,
                    'anchor'    => 'riict-ablage',
                    'can_write' => true,
                ) );
                ?>
            <?php endif; ?>
        <?php endif; ?>

    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'riict_abteilung_page', 'riict_abteilung_page_shortcode' );
