<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * FRONTEND PAGE BUILDER (Drag-&-Drop-Editor)
 *
 * Das Intranet nutzt den Frontend Page Builder für das Erstellen und
 * Bearbeiten von Dokumenten und News im Frontend.
 *
 *  - Der Editor liegt in includes/fpb-editor.php (Präfix riict_fpb_).
 *  - Ist der Editor in den Einstellungen abgeschaltet, kommt wie
 *    bisher der klassische WordPress-Editor zum Einsatz.
 *
 * Gespeichert wird normales HTML im post_content – es geht also nichts
 * verloren, wenn der Editor später deaktiviert wird.
 * ================================================================== */

require_once RIICT_PLUGIN_DIR . 'includes/fpb-editor.php';

/**
 * Wird der Drag-&-Drop-Editor verwendet?
 */
function riict_use_fpb() {
    return ! empty( riict_get_settings()['use_fpb'] ) && function_exists( 'riict_fpb_editor' );
}

/**
 * Stammt der Inhalt aus dem Page Builder?
 */
function riict_is_fpb_content( $content ) {
    return is_string( $content ) && strpos( $content, 'fpb-widget' ) !== false;
}

/**
 * Bestehende Inhalte (aus dem klassischen Editor) in einen Textblock
 * des Page Builders verpacken, damit sie im neuen Editor bearbeitbar
 * sind und nicht als lose HTML-Fragmente erscheinen.
 */
function riict_fpb_prepare_content( $content ) {
    $content = (string) $content;
    if ( trim( $content ) === '' || riict_is_fpb_content( $content ) ) {
        return $content;
    }
    return '<div class="fpb-widget" data-type="text" data-id="legacy">'
         . '<div class="fpb-widget-content">'
         . '<div class="fpb-w-text fpb-widget-editable" style="text-align:left;">'
         . wpautop( $content )
         . '</div></div></div>';
}

/**
 * Inhalt beim Speichern bereinigen.
 */
function riict_sanitize_post_content( $raw ) {
    $raw = (string) $raw;
    if ( function_exists( 'riict_fpb_sanitize_content' ) && riict_is_fpb_content( $raw ) ) {
        return riict_fpb_sanitize_content( $raw );
    }
    return wp_kses_post( $raw );
}

/**
 * Editor-Feld ausgeben (Page Builder oder klassischer Editor).
 */
function riict_render_content_editor( $content, $field_name = 'post_content', $role = 'content' ) {
    if ( riict_use_fpb() ) {
        riict_fpb_editor( riict_fpb_prepare_content( $content ), 'riict_' . $field_name, array(
            'textarea_name' => $field_name,
            'height'        => 'content' === $role ? '640px' : '300px',
            // A4 text width (178 mm) plus the editor's inner spacing: line
            // breaks and tab stops look the same as in the print.
            'content_width' => '189mm',
            'role'          => $role,
        ) );
        return;
    }

    wp_editor( $content, $field_name, array(
        'textarea_name' => $field_name,
        'media_buttons' => false,
        'textarea_rows' => 8,
    ) );
}

/**
 * Kurztext für Karten/Listen – ohne Editor-Bestandteile wie
 * "+ Punkt hinzufügen".
 */
function riict_content_excerpt( $content, $words = 20, $more = '…' ) {
    $content = strip_shortcodes( (string) $content );
    if ( riict_is_fpb_content( $content ) && function_exists( 'riict_fpb_strip_editor_markup' ) ) {
        $content = riict_fpb_strip_editor_markup( $content );
    }
    // Blöcke durch Leerzeichen trennen, damit Wörter nicht zusammenkleben
    $content = preg_replace( '#</(p|div|li|h[1-6]|td|th|blockquote)>#i', ' ', $content );
    return wp_trim_words( wp_strip_all_tags( $content ), $words, $more );
}


/* ==================================================================
 * AUSGABE: Einzelansicht von Dokumenten und News
 *
 * wpautop würde in das Page-Builder-Markup zusätzliche <p>/<br>
 * einfügen und das Layout zerstören. Für Page-Builder-Inhalte wird
 * es deshalb nur für diesen einen Aufruf abgeschaltet und der Inhalt
 * über riict_fpb_render() ausgegeben (bereinigt, inkl. Inhalts-Styles).
 * ================================================================== */

function riict_fpb_the_content( $content ) {
    if ( ! riict_is_fpb_content( $content ) || ! function_exists( 'riict_fpb_render' ) ) {
        return $content;
    }
    if ( ! in_array( get_post_type(), array( 'riict_document', 'riict_news' ), true ) ) {
        return $content;
    }

    $prio = has_filter( 'the_content', 'wpautop' );
    if ( $prio !== false ) {
        remove_filter( 'the_content', 'wpautop', $prio );
        $GLOBALS['riict_fpb_autop_prio'] = $prio;
        add_filter( 'the_content', 'riict_fpb_restore_autop', 9999 );
    }

    // Sanitized again on output (late escaping).
    return riict_fpb_kses( riict_fpb_render( $content, false ) );
}
add_filter( 'the_content', 'riict_fpb_the_content', 1 );

function riict_fpb_restore_autop( $content ) {
    remove_filter( 'the_content', 'riict_fpb_restore_autop', 9999 );
    $prio = $GLOBALS['riict_fpb_autop_prio'] ?? 10;
    add_filter( 'the_content', 'wpautop', $prio );
    return $content;
}


/* ==================================================================
 * BACKEND: Page-Builder-Inhalte nicht mit TinyMCE öffnen
 *
 * Der klassische Editor würde das Markup beim Speichern umbauen.
 * Bei solchen Inhalten wird nur die Text-Ansicht angeboten und ein
 * Hinweis eingeblendet, den Beitrag im Frontend zu bearbeiten.
 * ================================================================== */

function riict_fpb_disable_richedit( $can ) {
    global $post;
    if ( is_admin() && $post && in_array( $post->post_type, array( 'riict_document', 'riict_news' ), true )
        && riict_is_fpb_content( $post->post_content ) ) {
        return false;
    }
    return $can;
}
add_filter( 'user_can_richedit', 'riict_fpb_disable_richedit' );

function riict_fpb_backend_notice( $post ) {
    if ( ! in_array( $post->post_type, array( 'riict_document', 'riict_news' ), true ) ) return;
    if ( ! riict_is_fpb_content( $post->post_content ) ) return;

    $form = riict_form_url();
    echo '<div class="notice notice-info inline" style="margin:12px 0;"><p>';
    echo esc_html__( 'This content was created with the drag-and-drop editor. Please edit it in the frontend to keep the layout.', 'riict-intranet' );
    if ( $form ) {
        $url = add_query_arg( 'edit_id', $post->ID, $form );
        echo ' <a href="' . esc_url( $url ) . ( '" class="button button-small" target="_blank">' . esc_html__( 'Edit in the frontend', 'riict-intranet' ) . '</a>' );
    }
    echo '</p></div>';
}
add_action( 'edit_form_after_title', 'riict_fpb_backend_notice' );
