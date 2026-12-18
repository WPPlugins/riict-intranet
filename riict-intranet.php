<?php
/**
 * Plugin Name: RIICT Intranet
 * Plugin URI: https://rineichen.ch
 * Description: Company intranet with documents, news, departments, access control, a protected file store with versions, file preview, drawings and two-site synchronisation.
 * Version: 5.0.2
 * Author: Reto Ineichen
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: riict-intranet
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
 * Schutz gegen doppeltes Laden.
 * Liegt eine zweite Kopie des Plugins im Plugin-Verzeichnis (z.B. eine
 * alte Hauptdatei nach einem Update per FTP oder ein zweiter Ordner),
 * wird diese Kopie hier sauber abgebrochen statt Warnungen und
 * "headers already sent"-Fehler zu erzeugen. Im Backend erscheint ein
 * Hinweis mit beiden Dateipfaden, damit die doppelte Kopie gelöscht
 * werden kann.
 */
if ( defined( 'RIICT_VERSION' ) ) {
    $riict_duplicate_file = __FILE__;
    add_action( 'admin_notices', function () use ( $riict_duplicate_file ) {
        if ( ! current_user_can( 'activate_plugins' ) ) return;
        // Woher stammt die zuerst geladene Kopie? Ältere Versionen setzen
        // RIICT_PLUGIN_FILE nicht – dann über die Funktionen ermitteln.
        $first = defined( 'RIICT_PLUGIN_FILE' ) ? RIICT_PLUGIN_FILE : '';
        $files = array();
        foreach ( array( 'riict_register_post_types', 'riict_get_settings', 'riict_protect_site' ) as $fn ) {
            if ( function_exists( $fn ) ) {
                try {
                    $rf = new ReflectionFunction( $fn );
                    $files[] = $rf->getFileName();
                } catch ( Exception $e ) {}
            }
        }
        if ( $first === '' && ! empty( $files ) ) {
            $first = dirname( dirname( $files[0] ) ) . '/  (File: ' . $files[0] . ')';
        }
        if ( $first === '' ) {
            // Weder Funktionen noch Pfad: Konstante kommt von anderswo (Theme, wp-config, mu-plugin)
            foreach ( get_included_files() as $inc ) {
                if ( $inc === $riict_duplicate_file ) continue;
                $src = @file_get_contents( $inc, false, null, 0, 200000 );
                if ( $src && strpos( $src, "'RIICT_VERSION'" ) !== false ) {
                    $first = $inc;
                    break;
                }
            }
        }
        $first   = $first !== '' ? $first : __( '(could not be determined)', 'riict-intranet' );
        $old_ver = defined( 'RIICT_VERSION' ) ? RIICT_VERSION : '?';

        echo ( '<div class="notice notice-error"><p><strong>' . esc_html__( 'RIICT Intranet is installed twice.', 'riict-intranet' ) . '</strong><br>' )
           . ( esc_html__( 'Active (version', 'riict-intranet' ) . ' ' ) . esc_html( $old_ver ) . '): <code>' . esc_html( $first ) . '</code><br>'
           . ( esc_html__( 'Skipped:', 'riict-intranet' ) . ' <code>' ) . esc_html( $riict_duplicate_file ) . '</code><br>'
           . ( esc_html__( 'So the copy named above is running, not the skipped one.', 'riict-intranet' ) . ' ' )
           . ( esc_html__( 'Please remove the extra copy (plugin list, folder', 'riict-intranet' ) . ' <code>wp-content/mu-plugins</code> ' . esc_html__( 'or by FTP).', 'riict-intranet' ) . '</p></div>' );
    } );
    return;
}

define( 'RIICT_VERSION', '5.0.2' );
define( 'RIICT_PLUGIN_FILE', __FILE__ );
define( 'RIICT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RIICT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Translations (English is the base language, German ships in /languages).
add_action( 'init', function() {
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- loads the bundled German translation in /languages.
    load_plugin_textdomain( 'riict-intranet', false, dirname( plugin_basename( RIICT_PLUGIN_FILE ) ) . '/languages' );
}, 0 );

// Alle Module laden
require_once RIICT_PLUGIN_DIR . 'includes/kses.php';
require_once RIICT_PLUGIN_DIR . 'includes/request.php';
require_once RIICT_PLUGIN_DIR . 'includes/fs.php';
require_once RIICT_PLUGIN_DIR . 'includes/assets.php';
require_once RIICT_PLUGIN_DIR . 'includes/print.php';
require_once RIICT_PLUGIN_DIR . 'includes/templates.php';
require_once RIICT_PLUGIN_DIR . 'includes/doc-parts.php';
require_once RIICT_PLUGIN_DIR . 'includes/protection.php';
require_once RIICT_PLUGIN_DIR . 'includes/post-types.php';
require_once RIICT_PLUGIN_DIR . 'includes/meta-boxes.php';
require_once RIICT_PLUGIN_DIR . 'includes/settings.php';
require_once RIICT_PLUGIN_DIR . 'includes/fpb-i18n.php';
require_once RIICT_PLUGIN_DIR . 'includes/editor.php';
require_once RIICT_PLUGIN_DIR . 'includes/frontend-form.php';
require_once RIICT_PLUGIN_DIR . 'includes/frontend-display.php';
require_once RIICT_PLUGIN_DIR . 'includes/user-roles.php';
require_once RIICT_PLUGIN_DIR . 'includes/styles.php';
require_once RIICT_PLUGIN_DIR . 'includes/sidebar-filter.php';
require_once RIICT_PLUGIN_DIR . 'includes/frontend-admin.php'; 
require_once RIICT_PLUGIN_DIR . 'includes/sidebar-user.php';
require_once RIICT_PLUGIN_DIR . 'includes/custom-login.php';
require_once RIICT_PLUGIN_DIR . 'includes/backend-users.php';
require_once RIICT_PLUGIN_DIR . 'includes/folder-system.php';
require_once RIICT_PLUGIN_DIR . 'includes/folder-versions.php';
require_once RIICT_PLUGIN_DIR . 'includes/file-viewer.php';
require_once RIICT_PLUGIN_DIR . 'includes/drawio.php';
require_once RIICT_PLUGIN_DIR . 'includes/sync.php';
require_once RIICT_PLUGIN_DIR . 'includes/survey-builder.php';
require_once RIICT_PLUGIN_DIR . 'includes/abteilung-pages.php';
require_once RIICT_PLUGIN_DIR . 'includes/art-pages.php';
require_once RIICT_PLUGIN_DIR . 'includes/mail.php';
require_once RIICT_PLUGIN_DIR . 'includes/edition.php';
require_once RIICT_PLUGIN_DIR . 'includes/chat.php';
require_once RIICT_PLUGIN_DIR . 'includes/user-pages.php';
require_once RIICT_PLUGIN_DIR . 'includes/core.php';
require_once RIICT_PLUGIN_DIR . 'includes/post-mails.php';
require_once RIICT_PLUGIN_DIR . 'includes/totp.php';

// Aktivierung: Permalinks flushen
register_activation_hook( __FILE__, function() {
    riict_register_post_types();
    flush_rewrite_rules();

    // Chat-Tabelle für den neuen Tab im Mailclient anlegen
    riict_chat_install();

    // Ordner-Struktur und automatische Seiten anlegen
    riict_folders_ensure_all();
    if ( riict_get_settings()['abt_pages'] ) {
        riict_abt_page_ensure_all();
    }
    if ( riict_user_pages_enabled() ) {
        riict_user_page_ensure_all();
    }

    update_option( 'riict_plugin_version', RIICT_VERSION );
} );

// Deaktivierung aufräumen
register_deactivation_hook( __FILE__, function() {
    wp_clear_scheduled_hook( 'riict_daily_snapshot' );
    wp_clear_scheduled_hook( 'riict_sync_cron' );
    wp_clear_scheduled_hook( 'riict_mail_vacation_cron' );
    wp_clear_scheduled_hook( 'riict_post_digest_cron' );
    flush_rewrite_rules();
} );

// Versions-Check für Permalink-Flush bei Updates
add_action( 'init', function() {
    if ( get_option( 'riict_plugin_version' ) !== RIICT_VERSION ) {
        riict_register_post_types();
        flush_rewrite_rules();

        // Selbstheilung nach einem Update
        riict_chat_install();
        riict_folders_ensure_all();
        if ( riict_get_settings()['abt_pages'] ) {
            riict_abt_page_ensure_all();
        }
        if ( riict_user_pages_enabled() ) {
            riict_user_page_ensure_all();
        }

        update_option( 'riict_plugin_version', RIICT_VERSION );
    }
}, 99 );