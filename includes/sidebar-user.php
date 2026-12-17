<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * WIDGET: Benutzer-Info
 * ================================================================== */

class Riict_User_Widget extends WP_Widget {

    public function __construct() {
        parent::__construct(
            'riict_user_widget',
            __( 'Intranet user', 'riict-intranet' ),
            array( 'description' => __( 'Shows user info, navigation and logout.', 'riict-intranet' ) )
        );
    }

    public function widget( $args, $instance ) {
        if ( ! is_user_logged_in() ) return;

        riict_echo_widget_wrap( $args['before_widget'] );
        riict_echo_html( riict_render_user_sidebar() );
        riict_echo_widget_wrap( $args['after_widget'] );
    }

    public function form( $instance ) {
        $title = $instance['title'] ?? '';
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title (empty = no title):', 'riict-intranet' ); ?></label>
            <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
                type="text" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'My account', 'riict-intranet' ); ?>">
        </p>
        <?php
    }

    public function update( $new_instance, $old_instance ) {
        return array( 'title' => sanitize_text_field( $new_instance['title'] ?? '' ) );
    }
}

add_action( 'widgets_init', function() {
    register_widget( 'Riict_User_Widget' );
});


/* ==================================================================
 * SHORTCODE: [riict_user_info]
 * ================================================================== */

function riict_user_info_shortcode() {
    if ( ! is_user_logged_in() ) return '';
    return riict_render_user_sidebar();
}
add_shortcode( 'riict_user_info', 'riict_user_info_shortcode' );


/* ==================================================================
 * RENDER
 * ================================================================== */

function riict_render_user_sidebar() {
    $user     = wp_get_current_user();
    $name     = $user->display_name;
    $email    = $user->user_email;
    $abt_key  = riict_get_user_abteilung();
    $abt_name = '';
    $is_admin = current_user_can( 'manage_options' );

    if ( $abt_key ) {
        $abt = riict_get_abteilungen();
        if ( isset( $abt[ $abt_key ] ) ) {
            $abt_name = $abt[ $abt_key ];
        }
    }

    $dashboard_url = riict_dashboard_url();
    $form_url      = riict_form_url();
    $admin_url     = $is_admin ? riict_admin_page_url() : '';
    $logout_url    = wp_logout_url( riict_login_page_url() );
    $post_count    = count_user_posts( $user->ID, array( 'riict_document', 'riict_news' ) );

    ob_start();
    if ( function_exists( 'riict_enqueue_script' ) ) {
        riict_enqueue_script( 'riict-core' );
    }
    ?>
    <div class="riict-user-sidebar">

        <!-- Avatar & Name -->
        <div class="riict-us-profile">
            <div class="riict-us-avatar"><?php echo get_avatar( $user->ID, 64 ); ?></div>
            <div class="riict-us-name"><?php echo esc_html( $name ); ?></div>
            <?php if ( $abt_name ) : ?>
                <div class="riict-us-abt"><?php echo esc_html( $abt_name ); ?></div>
            <?php endif; ?>
            <div class="riict-us-email"><?php echo esc_html( $email ); ?></div>
        </div>

        <!-- Globale Suche & Neuigkeiten -->
        <div class="riict-us-tools">
            <input type="search" data-riict-search autocomplete="off"
                placeholder="<?php esc_attr_e( 'Search the intranet …', 'riict-intranet' ); ?>"
                aria-label="<?php esc_attr_e( 'Search the intranet …', 'riict-intranet' ); ?>">
            <button type="button" class="riict-us-bell" data-riict-bell title="<?php esc_attr_e( 'New for me', 'riict-intranet' ); ?>">🔔<span class="riict-bell-badge" hidden></span></button>
        </div>

        <!-- Statistik -->
        <div class="riict-us-stats">
            <div class="riict-us-stat">
                <span class="riict-us-stat-num"><?php echo intval( $post_count ); ?></span>
                <span class="riict-us-stat-label"><?php esc_html_e( 'Posts', 'riict-intranet' ); ?></span>
            </div>
        </div>

        <!-- Navigation -->
        <div class="riict-us-nav">
            <?php if ( $dashboard_url ) : ?>
                <a href="<?php echo esc_url( $dashboard_url ); ?>" class="riict-us-nav-item">
                    <span class="riict-us-nav-icon">🏠</span> <?php esc_html_e( 'Dashboard', 'riict-intranet' ); ?>
                </a>
            <?php endif; ?>
            <?php if ( $form_url ) : ?>
            <a href="<?php echo esc_url( $form_url ); ?>" class="riict-us-nav-item">
                <span class="riict-us-nav-icon">➕</span> <?php esc_html_e( 'New post', 'riict-intranet' ); ?>
            </a>
            <?php endif; ?>
            <?php
                $new_tpl = ( $form_url && function_exists( 'riict_can_manage_templates' ) && riict_can_manage_templates() ) ? riict_templates_page_url( array( 'riict_tpl_edit' => 'new' ) ) : '';
                if ( $new_tpl ) :
            ?>
            <a href="<?php echo esc_url( $new_tpl ); ?>" class="riict-us-nav-item">
                <span class="riict-us-nav-icon">📑</span> <?php esc_html_e( 'New template', 'riict-intranet' ); ?>
            </a>
            <?php endif; ?>
            <?php
                $my_page = function_exists( 'riict_user_page_url' ) ? riict_user_page_url() : '';
                if ( $my_page ) :
            ?>
            <a href="<?php echo esc_url( $my_page ); ?>" class="riict-us-nav-item">
                <span class="riict-us-nav-icon">👤</span> <?php esc_html_e( 'My page', 'riict-intranet' ); ?>
            </a>
            <?php endif; ?>
            <?php if ( function_exists( 'riict_2fa_user_enabled' ) && $dashboard_url ) : ?>
            <a href="<?php echo esc_url( add_query_arg( 'riict_2fa', 'setup', $dashboard_url ) ); ?>" class="riict-us-nav-item">
                <span class="riict-us-nav-icon">🔐</span> <?php esc_html_e( 'Login protection', 'riict-intranet' ); ?>
            </a>
            <?php endif; ?>
            <?php
                $folders_url = function_exists( 'riict_folders_page_url' ) ? riict_folders_page_url() : '';
                if ( $folders_url ) :
            ?>
            <a href="<?php echo esc_url( $folders_url ); ?>" class="riict-us-nav-item">
                <span class="riict-us-nav-icon">📂</span> <?php esc_html_e( 'File store', 'riict-intranet' ); ?>
            </a>
            <?php endif; ?>
            <?php foreach ( (array) apply_filters( 'riict_user_nav_items', array() ) as $nav_item ) : ?>
            <a href="<?php echo esc_url( $nav_item['url'] ); ?>" class="riict-us-nav-item">
                <span class="riict-us-nav-icon"><?php echo esc_html( $nav_item['icon'] ); ?></span> <?php echo esc_html( $nav_item['label'] ); ?>
            </a>
            <?php endforeach; ?>
            <?php
                $survey_url = riict_survey_page_url();
                if ( $survey_url ) :
            ?>
            <a href="<?php echo esc_url( $survey_url ); ?>" class="riict-us-nav-item">
                <span class="riict-us-nav-icon">📋</span> <?php esc_html_e( 'Forms', 'riict-intranet' ); ?>
            </a>
            <?php endif; ?>
            <?php if ( $is_admin ) :
            $settings = riict_get_settings();
            $frontend_admin = ! empty( $settings['admin_page'] ) ? get_permalink( $settings['admin_page'] ) : '';
            if ( $frontend_admin && ! is_wp_error( $frontend_admin ) ) :
            ?>
                <a href="<?php echo esc_url( $frontend_admin ); ?>" class="riict-us-nav-item riict-us-nav-admin">
                <span class="riict-us-nav-icon">⚙️</span> <?php esc_html_e( 'Administration', 'riict-intranet' ); ?>
                </a>
            <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Abmelden -->
        <a href="<?php echo esc_url( $logout_url ); ?>" class="riict-us-logout">
            <?php esc_html_e( '🚪 Log out', 'riict-intranet' ); ?>
        </a>

    </div>
    <?php
    return ob_get_clean();
}