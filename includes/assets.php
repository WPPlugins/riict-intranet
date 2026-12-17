<?php
/**
 * Scripts and styles.
 *
 * All JavaScript and CSS lives in assets/ and is loaded with
 * wp_enqueue_script() / wp_enqueue_style(). Texts and settings for the
 * scripts are passed with wp_add_inline_script() (window.RIICT_*_DATA).
 *
 * Scripts are registered in the <head> with the "defer" strategy. Pages that
 * contain an intranet shortcode load them early (riict_enqueue_for_content());
 * everything else is enqueued when the markup is rendered, in which case
 * WordPress prints the script in the footer.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Script handles: file and data callback.
 *
 * @return array
 */
function riict_script_list() {
    return array(
        'riict-login'          => array( 'login.js', 'riict_login_script_data', 'RIICT_LOGIN_DATA', array() ),
        'riict-drawio'         => array( 'drawio.js', 'riict_drawio_script_data', 'RIICT_DRAWIO_DATA', array() ),
        'riict-viewer'         => array( 'viewer.js', 'riict_viewer_script_data', 'RIICT_VIEWER_DATA', array( 'riict-drawio' ) ),
        'riict-folders'        => array( 'folders.js', 'riict_folders_script_data', 'RIICT_FOLDERS_DATA', array() ),
        'riict-core'           => array( 'intranet.js', 'riict_core_script_data', 'RIICT_CORE_DATA', array() ),
        'riict-survey-list'    => array( 'survey-list.js', 'riict_survey_list_script_data', 'RIICT_SURVEY_LIST_DATA', array() ),
        'riict-survey-builder' => array( 'survey-builder.js', 'riict_survey_builder_script_data', 'RIICT_SURVEY_BUILDER_DATA', array() ),
        'riict-sync-admin'     => array( 'sync-admin.js', 'riict_sync_script_data', 'RIICT_SYNC_DATA', array() ),
        'riict-admin-doc-file' => array( 'admin-doc-file.js', 'riict_docfile_script_data', 'RIICT_DOCFILE_DATA', array( 'jquery' ) ),
        'riict-print'          => array( 'print.js', 'riict_print_script_data', 'RIICT_PRINT_DATA', array() ),
        'riict-mail'           => array( 'mail.js', 'riict_mail_script_data', 'RIICT_MAIL_DATA', array() ),
        'riict-chat'           => array( 'chat.js', 'riict_chat_script_data', 'RIICT_CHAT_DATA', array( 'riict-mail' ) ),
        'riict-settings-tabs'  => array( 'settings-tabs.js', 'riict_settings_tabs_script_data', 'RIICT_SETTINGS_TABS_DATA', array() ),
    );
}

/**
 * Cache-busting version for a plugin file: plugin version plus file mtime,
 * so updated assets reload in the browser without a plugin version bump.
 *
 * @param string $file Path relative to the plugin directory.
 * @return string
 */
function riict_asset_version( $file ) {
    $path = RIICT_PLUGIN_DIR . ltrim( $file, '/' );
    $time = is_readable( $path ) ? filemtime( $path ) : 0;
    return RIICT_VERSION . ( $time ? '.' . $time : '' );
}

/**
 * Registers all scripts and styles (once per request).
 */
function riict_register_assets() {
    static $done = false;
    if ( $done ) {
        return;
    }
    $done = true;

    wp_register_style( 'riict-intranet', RIICT_PLUGIN_URL . 'assets/css/riict-intranet.css', array(), RIICT_VERSION );
    if ( function_exists( 'riict_button_css' ) && riict_button_css() ) {
        wp_add_inline_style( 'riict-intranet', riict_button_css() );
    }
    wp_register_style( 'riict-admin', RIICT_PLUGIN_URL . 'assets/css/admin.css', array(), RIICT_VERSION );
    wp_register_style( 'riict-print', RIICT_PLUGIN_URL . 'assets/css/print.css', array(), RIICT_VERSION );
    wp_register_style( 'riict-mail-card', RIICT_PLUGIN_URL . 'assets/css/mail-card.css', array(), RIICT_VERSION );

    foreach ( riict_script_list() as $handle => $def ) {
        list( $file, $data_cb, $var, $deps ) = $def;
        $ver = 'riict-mail' === $handle ? riict_asset_version( 'assets/js/' . $file ) : RIICT_VERSION;
        wp_register_script(
            $handle,
            RIICT_PLUGIN_URL . 'assets/js/' . $file,
            $deps,
            $ver,
            array(
                'in_footer' => false,
                'strategy'  => 'defer',
            )
        );
        $data = call_user_func( $data_cb );
        if ( ! empty( $data ) ) {
            wp_add_inline_script( $handle, 'var ' . $var . ' = ' . wp_json_encode( $data ) . ';', 'before' );
        }
    }
}

/**
 * Enqueues one of the intranet scripts.
 *
 * @param string $handle Handle from riict_script_list().
 */
function riict_enqueue_script( $handle ) {
    riict_register_assets();
    wp_enqueue_script( $handle );
}

/**
 * Front end: styles on every page (widgets, login), scripts for the
 * shortcodes found in the current page.
 */
function riict_enqueue_frontend_assets() {
    riict_register_assets();
    wp_enqueue_style( 'riict-intranet' );
    riict_enqueue_for_content();
}
add_action( 'wp_enqueue_scripts', 'riict_enqueue_frontend_assets' );

/**
 * Loads the scripts needed by the shortcodes of the current page early.
 */
function riict_enqueue_for_content() {
    if ( ! is_singular() ) {
        return;
    }
    if ( is_singular( array( 'riict_document', 'riict_news' ) ) ) {
        riict_print_assets();
    }
    $post = get_post();
    if ( ! $post || false === strpos( $post->post_content, '[' ) ) {
        return;
    }
    $map = array(
        'riict_login'          => array( 'riict-login' ),
        'riict_folders'        => array( 'riict-folders', 'riict-viewer', 'riict-drawio' ),
        'riict_abteilung_page' => array( 'riict-folders', 'riict-viewer', 'riict-drawio' ),
        'riict_user_page'      => array( 'riict-folders', 'riict-viewer', 'riict-drawio' ),
        'riict_survey_list'    => array( 'riict-survey-list' ),
        'riict_survey_builder' => array( 'riict-survey-builder' ),
        'riict_admin'          => array( 'riict-sync-admin' ),
    );
    foreach ( $map as $tag => $handles ) {
        if ( has_shortcode( $post->post_content, $tag ) ) {
            foreach ( $handles as $handle ) {
                if ( 'riict-viewer' === $handle && ! riict_viewer_enabled() ) {
                    continue;
                }
                wp_enqueue_script( $handle );
            }
        }
    }
    if ( has_shortcode( $post->post_content, 'riict_form' ) ) {
        riict_print_assets();
        if ( function_exists( 'riict_use_fpb' ) && riict_use_fpb() ) {
            riict_fpb_print_assets_once();
        }
    }
}

/**
 * Admin: user management styles and the media button of the document meta box.
 *
 * @param string $hook Current admin page.
 */
function riict_enqueue_admin_assets( $hook ) {
    riict_register_assets();
    if ( false !== strpos( (string) $hook, 'riict-benutzer' ) ) {
        wp_enqueue_style( 'riict-admin' );
    }
    if ( false !== strpos( (string) $hook, 'riict-einstellungen' ) ) {
        wp_enqueue_script( 'riict-settings-tabs' );
    }
    if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && 'riict_document' === get_post_type() ) {
        wp_enqueue_media();
        wp_enqueue_script( 'riict-admin-doc-file' );
    }
}
add_action( 'admin_enqueue_scripts', 'riict_enqueue_admin_assets' );

/**
 * Data for assets/js/settings-tabs.js (window.RIICT_SETTINGS_TABS_DATA).
 *
 * @return array
 */
function riict_settings_tabs_script_data() {
    return array( 'saved' => riict_has_query( 'msg' ) ? riict_query_key( 'msg' ) : '' );
}

/**
 * Data for assets/js/login.js (window.RIICT_LOGIN_DATA).
 *
 * @return array
 */
function riict_login_script_data() {
    return array(
    );
}

/**
 * Data for assets/js/drawio.js (window.RIICT_DRAWIO_DATA).
 *
 * @return array
 */
function riict_drawio_script_data() {
    return array(
        0 => riict_drawio_config(),
        1 => __( 'No write permission in this folder.', 'riict-intranet' ),
        2 => __( 'Please enter a name.', 'riict-intranet' ),
        3 => __( 'Invalid drawing.', 'riict-intranet' ),
        4 => __( 'The drawing is too large.', 'riict-intranet' ),
        5 => __( 'Folder not found.', 'riict-intranet' ),
        6 => __( 'Saving failed.', 'riict-intranet' ),
        7 => __( 'draw.io – ', 'riict-intranet' ),
        8 => __( 'Drawing', 'riict-intranet' ),
        9 => __( 'Drawing.drawio', 'riict-intranet' ),
        10 => __( 'Saving failed.', 'riict-intranet' ),
        11 => __( 'Saved: ', 'riict-intranet' ),
        12 => __( 'The drawing was not saved: ', 'riict-intranet' ),
        13 => __( 'Drawing', 'riict-intranet' ),
        14 => __( 'View only – changes cannot be saved here.', 'riict-intranet' ),
        15 => __( 'The drawing could not be loaded: ', 'riict-intranet' ),
        16 => __( 'Name of the new drawing:', 'riict-intranet' ),
        17 => __( 'Drawing', 'riict-intranet' ),
        18 => __( 'Converter could not be loaded', 'riict-intranet' ),
        19 => __( 'LibreDWG module incomplete', 'riict-intranet' ),
        20 => __( 'Reading DWG … LibreDWG is loaded the first time (approx. 10 MB).', 'riict-intranet' ),
        21 => __( 'LibreDWG could not convert the file. Tip: convert it to DXF with the ODA File Converter.', 'riict-intranet' ),
        22 => __( 'no drawable elements found in model space', 'riict-intranet' ),
        23 => __( ' elements · ', 'riict-intranet' ),
        24 => __( ' layers · ', 'riict-intranet' ),
        25 => __( ' groups', 'riict-intranet' ),
        26 => __( 'Not converted: ', 'riict-intranet' ),
        27 => __( '✏️ Edit in draw.io', 'riict-intranet' ),
        28 => __( '👁️ View in draw.io', 'riict-intranet' ),
        29 => __( '💾 Save as .drawio', 'riict-intranet' ),
        30 => __( 'Saving …', 'riict-intranet' ),
        31 => __( '💾 Save as .drawio', 'riict-intranet' ),
    );
}

/**
 * Data for assets/js/viewer.js (window.RIICT_VIEWER_DATA).
 *
 * @return array
 */
function riict_viewer_script_data() {
    return array(
        0 => riict_viewer_libs(),
        1 => riict_viewer_soffice() !== '',
        2 => __( 'Previous image (←)', 'riict-intranet' ),
        3 => __( 'Next image (→)', 'riict-intranet' ),
        4 => __( '📝 Open in Office', 'riict-intranet' ),
        5 => __( '⬇️ Download', 'riict-intranet' ),
        6 => __( 'Close (Esc)', 'riict-intranet' ),
        7 => __( 'Loading …', 'riict-intranet' ),
        8 => __( '⬇️ Download', 'riict-intranet' ),
        9 => __( '📝 Open in Office', 'riict-intranet' ),
        10 => __( 'PDF preview', 'riict-intranet' ),
        11 => __( 'Creating preview …', 'riict-intranet' ),
        12 => __( 'no PDF preview', 'riict-intranet' ),
        13 => __( 'The image could not be displayed.', 'riict-intranet' ),
        14 => __( 'Reading drawing …', 'riict-intranet' ),
        15 => __( 'Drawing module not loaded', 'riict-intranet' ),
        16 => __( 'No preview could be created for this file.', 'riict-intranet' ),
        17 => __( 'This format (', 'riict-intranet' ),
        18 => __( ') cannot be previewed in the browser. With LibreOffice on the server, these files can be displayed as well.', 'riict-intranet' ),
        19 => __( 'There is no preview for this file type.', 'riict-intranet' ),
        20 => __( 'The preview could not be displayed (', 'riict-intranet' ),
        21 => __( 'Empty sheet', 'riict-intranet' ),
        /* translators: %d: number of rows */
        22 => __( 'Only the first %d rows are shown – download the file for all data.', 'riict-intranet' ),
        23 => __( 'not a valid ODT file', 'riict-intranet' ),
        24 => __( 'no text content found', 'riict-intranet' ),
    );
}

/**
 * Data for assets/js/folders.js (window.RIICT_FOLDERS_DATA).
 *
 * @return array
 */
function riict_folders_script_data() {
    return array(
        0 => __( ' files (', 'riict-intranet' ),
        1 => __( 'Please select a folder first.', 'riict-intranet' ),
        2 => __( 'No permission for this folder.', 'riict-intranet' ),
        3 => __( 'Folder not found.', 'riict-intranet' ),
        4 => __( 'No files received.', 'riict-intranet' ),
        5 => __( 'Error while uploading.', 'riict-intranet' ),
        6 => __( ' file(s) uploaded', 'riict-intranet' ),
        7 => __( ' skipped', 'riict-intranet' ),
        8 => __( '. Reloading page …', 'riict-intranet' ),
        9 => __( 'Uploading … ', 'riict-intranet' ),
        10 => __( 'Upload aborted.', 'riict-intranet' ),
        11 => __( 'Error while uploading.', 'riict-intranet' ),
        12 => __( 'No matching files found.', 'riict-intranet' ),
        13 => __( 'selected', 'riict-intranet' ),
        14 => __( 'Delete the selected files?', 'riict-intranet' ),
        15 => __( 'Please select at least one file.', 'riict-intranet' ),
        16 => __( 'Share file', 'riict-intranet' ),
        17 => __( 'Create link', 'riict-intranet' ),
        18 => __( 'Copy', 'riict-intranet' ),
        19 => __( 'Copied.', 'riict-intranet' ),
        20 => __( 'Revoke', 'riict-intranet' ),
        21 => __( 'unlimited', 'riict-intranet' ),
        22 => __( 'Expires:', 'riict-intranet' ),
        23 => __( '1 day', 'riict-intranet' ),
        24 => __( '7 days', 'riict-intranet' ),
        25 => __( '30 days', 'riict-intranet' ),
        26 => __( 'Anyone with this link can download the file – without logging in.', 'riict-intranet' ),
        'nonce' => wp_create_nonce( 'riict_folders' ),
    );
}

/**
 * Data for assets/js/admin-doc-file.js (window.RIICT_DOCFILE_DATA).
 *
 * @return array
 */
function riict_docfile_script_data() {
    return array(
        0 => __( 'Select document', 'riict-intranet' ),
        1 => __( 'Set as file', 'riict-intranet' ),
    );
}

/**
 * Data for assets/js/survey-list.js (window.RIICT_SURVEY_LIST_DATA).
 *
 * @return array
 */
function riict_survey_list_script_data() {
    return array(
        0 => __( '✅ Copied', 'riict-intranet' ),
        1 => __( '🔗 Share', 'riict-intranet' ),
    );
}

/**
 * Data for assets/js/survey-builder.js (window.RIICT_SURVEY_BUILDER_DATA).
 *
 * @return array
 */
function riict_survey_builder_script_data() {
    return array(
        0 => riict_survey_field_types(),
        1 => esc_html__( 'New field', 'riict-intranet' ),
        2 => esc_html__( '🗑️ Delete', 'riict-intranet' ),
        3 => esc_html__( 'Type', 'riict-intranet' ),
        4 => esc_html__( 'Question/text', 'riict-intranet' ),
        5 => esc_attr__( 'Enter question...', 'riict-intranet' ),
        6 => esc_html__( 'Help text', 'riict-intranet' ),
        7 => esc_attr__( 'e.g. Please fill in', 'riict-intranet' ),
        8 => esc_html__( 'Placeholder', 'riict-intranet' ),
        9 => esc_attr__( 'e.g. Enter text', 'riict-intranet' ),
        10 => esc_html__( 'Required', 'riict-intranet' ),
        11 => esc_html__( 'Options (one per line)', 'riict-intranet' ),
        12 => esc_attr__( 'Option 1
Option 2
Option 3', 'riict-intranet' ),
        13 => __( 'Really remove this field?', 'riict-intranet' ),
        14 => __( 'New field', 'riict-intranet' ),
        15 => __( 'New field', 'riict-intranet' ),
    );
}

/**
 * Data for assets/js/sync-admin.js (window.RIICT_SYNC_DATA).
 *
 * @return array
 */
function riict_sync_script_data() {
    return array(
    );
}
