<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * WIDGET: Intranet Filter
 * ================================================================== */

class Riict_Filter_Widget extends WP_Widget {

    public function __construct() {
        parent::__construct(
            'riict_filter_widget',
            __( 'Intranet filter', 'riict-intranet' ),
            array(
                'description' => __( 'Filter by post type, type and department on the intranet dashboard.', 'riict-intranet' ),
            )
        );
    }

    public function widget( $args, $instance ) {
        // Nur anzeigen wenn auf einer Intranet-Seite
        if ( ! is_user_logged_in() ) return;

        riict_echo_widget_wrap( $args['before_widget'] );

        $title = ! empty( $instance['title'] ) ? $instance['title'] : __( 'Filter', 'riict-intranet' );
        riict_echo_widget_wrap( $args['before_title'] . esc_html( $title ) . $args['after_title'] );

        riict_echo_html( riict_render_sidebar_filter() );

        riict_echo_widget_wrap( $args['after_widget'] );
    }

    public function form( $instance ) {
        $title = ! empty( $instance['title'] ) ? $instance['title'] : __( 'Filter', 'riict-intranet' );
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'riict-intranet' ); ?></label>
            <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
                type="text" value="<?php echo esc_attr( $title ); ?>">
        </p>
        <?php
    }

    public function update( $new_instance, $old_instance ) {
        $instance = array();
        $instance['title'] = sanitize_text_field( $new_instance['title'] ?? __( 'Filter', 'riict-intranet' ) );
        return $instance;
    }
}
add_action( 'widgets_init', function() {
    register_widget( 'Riict_Filter_Widget' );
});

/* ==================================================================
 * SHORTCODE: [riict_filters] (Alternative zum Widget)
 * ================================================================== */

function riict_filters_shortcode() {
    if ( ! is_user_logged_in() ) return '';
    return riict_render_sidebar_filter();
}
add_shortcode( 'riict_filters', 'riict_filters_shortcode' );


/* ==================================================================
 * RENDER: Filter HTML
 * ================================================================== */

function riict_render_sidebar_filter() {
    // Nur Abteilungen, auf die der Benutzer Zugriff hat
    $abteilungen = riict_get_accessible_abteilungen();
    $arten       = riict_get_arten();
    $survey_url  = riict_survey_page_url();

    // Aktive Filter aus URL
    $typ = riict_has_query( 'typ' ) ? riict_query_key( 'typ' ) : '';
    $art = riict_has_query( 'art' ) ? riict_query_key( 'art' ) : '';
    $abt = riict_has_query( 'abt' ) ? riict_query_key( 'abt' ) : '';

    // Basis-URL ohne Filter-Parameter
    $base_url = remove_query_arg( array( 'typ', 'art', 'abt' ) );

    // Pages of the types: links go to the page of the type
    $current_id    = get_queried_object_id();
    $art_page_ids  = array();
    $nav_arten     = function_exists( 'riict_arten_for_nav' ) ? riict_arten_for_nav() : $arten;
    if ( function_exists( 'riict_art_page_get' ) ) {
        foreach ( $nav_arten as $k => $n ) {
            $art_page_ids[ $k ] = riict_art_page_get( $k, $n, riict_art_pages_enabled() );
        }
    }
    $on_art_page   = $current_id && in_array( (int) $current_id, array_map( 'intval', $art_page_ids ), true );
    $templates_url = function_exists( 'riict_templates_page_url' ) ? riict_templates_page_url() : '';
    $dash          = riict_dashboard_url();

    ob_start();
    ?>
    <div class="riict-sidebar-filter">

        <!-- Aktive Filter anzeigen -->
        <?php if ( $typ || $art || $abt ) : ?>
            <div class="riict-sf-active">
                <div class="riict-sf-active-title"><?php esc_html_e( 'Active filters:', 'riict-intranet' ); ?></div>
                <?php if ( $typ ) : ?>
                    <span class="riict-sf-tag">
                        <?php
                        $typ_labels = array( 'riict_document' => __( 'Documents', 'riict-intranet' ), 'riict_news' => __( 'News', 'riict-intranet' ) );
                        echo esc_html( $typ_labels[ $typ ] ?? $typ );
                        ?>
                        <a href="<?php echo esc_url( remove_query_arg( 'typ' ) ); ?>" class="riict-sf-remove" title="<?php esc_attr_e( 'Remove', 'riict-intranet' ); ?>">×</a>
                    </span>
                <?php endif; ?>
                <?php if ( $art && isset( $arten[ $art ] ) ) : ?>
                    <span class="riict-sf-tag">
                        <?php echo esc_html( $arten[ $art ] ); ?>
                        <a href="<?php echo esc_url( remove_query_arg( 'art' ) ); ?>" class="riict-sf-remove" title="<?php esc_attr_e( 'Remove', 'riict-intranet' ); ?>">×</a>
                    </span>
                <?php endif; ?>
                <?php if ( $abt && isset( $abteilungen[ $abt ] ) ) : ?>
                    <span class="riict-sf-tag">
                        <?php echo esc_html( $abteilungen[ $abt ] ); ?>
                        <a href="<?php echo esc_url( remove_query_arg( 'abt' ) ); ?>" class="riict-sf-remove" title="<?php esc_attr_e( 'Remove', 'riict-intranet' ); ?>">×</a>
                    </span>
                <?php endif; ?>
                <a href="<?php echo esc_url( $base_url ); ?>" class="riict-sf-clear"><?php esc_html_e( 'Clear all', 'riict-intranet' ); ?></a>
            </div>
        <?php endif; ?>

        <!-- All posts and the types (sorted), then forms and templates -->
        <div class="riict-sf-group riict-sf-group-main">
            <div class="riict-sf-options">
                <?php $all_on = ( '' === $art && ! $on_art_page ); ?>
                <a href="<?php echo esc_url( $on_art_page ? $dash : $base_url ); ?>" class="riict-sf-option <?php echo $all_on ? 'riict-sf-active' : ''; ?>">
                    <span class="riict-sf-check"><?php echo $all_on ? '●' : '○'; ?></span>
                    <?php esc_html_e( '📄 All posts', 'riict-intranet' ); ?>
                </a>
                <?php foreach ( $nav_arten as $key => $name ) :
                    $art_page = isset( $art_page_ids[ $key ] ) ? $art_page_ids[ $key ] : 0;
                    $art_url  = $art_page ? get_permalink( $art_page ) : add_query_arg( 'art', $key, $base_url );
                    $is_on    = ( $art === $key ) || ( $art_page && (int) $art_page === (int) $current_id );
                ?>
                    <a href="<?php echo esc_url( $art_url ); ?>" class="riict-sf-option riict-sf-sub <?php echo $is_on ? 'riict-sf-active' : ''; ?>">
                        <span class="riict-sf-check"><?php echo $is_on ? '●' : '○'; ?></span>
                        <?php echo esc_html( $name ); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ( $survey_url || $templates_url ) : ?>
            <div class="riict-sf-group riict-sf-group-links">
                <div class="riict-sf-options">
                    <?php if ( $survey_url ) : ?>
                        <a href="<?php echo esc_url( $survey_url ); ?>" class="riict-sf-option riict-sf-link">
                            <span class="riict-sf-check">→</span>
                            <?php esc_html_e( '📋 Forms', 'riict-intranet' ); ?>
                        </a>
                    <?php endif; ?>
                    <?php if ( $templates_url ) : ?>
                        <a href="<?php echo esc_url( $templates_url ); ?>" class="riict-sf-option riict-sf-link">
                            <span class="riict-sf-check">→</span>
                            <?php esc_html_e( '📑 Templates', 'riict-intranet' ); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Abteilung -->
        <?php if ( ! empty( $abteilungen ) ) : ?>
            <div class="riict-sf-group">
                <div class="riict-sf-group-title"><?php esc_html_e( 'Department', 'riict-intranet' ); ?></div>
                <div class="riict-sf-options">
                    <a href="<?php echo esc_url( $base_url ); ?>" class="riict-sf-option <?php echo $abt === '' ? 'riict-sf-active' : ''; ?>">
                        <span class="riict-sf-check"><?php echo $abt === '' ? '●' : '○'; ?></span>
                        <?php esc_html_e( 'All', 'riict-intranet' ); ?>
                    </a>
                    <?php foreach ( $abteilungen as $key => $name ) : ?>
                        <a href="<?php echo esc_url( add_query_arg( 'abt', $key, $base_url ) ); ?>" class="riict-sf-option <?php echo $abt === $key ? 'riict-sf-active' : ''; ?>">
                            <span class="riict-sf-check"><?php echo $abt === $key ? '●' : '○'; ?></span>
                            <?php echo esc_html( $name ); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    </div>
    <?php
    return ob_get_clean();
}