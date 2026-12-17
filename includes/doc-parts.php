<?php
/**
 * Header and footer of documents, news posts and templates.
 *
 * Stored as post meta (_riict_header, _riict_footer), edited with the same
 * drag-and-drop editor as the content, shown above/below the document and
 * repeated on every printed page.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Header and footer of a post.
 *
 * @param int $post_id Post ID.
 * @return array { header: string, footer: string }
 */
function riict_doc_parts_get( $post_id ) {
    return array(
        'header' => (string) get_post_meta( $post_id, '_riict_header', true ),
        'footer' => (string) get_post_meta( $post_id, '_riict_footer', true ),
    );
}

/**
 * Saves header and footer (values are sanitized here).
 *
 * @param int    $post_id Post ID.
 * @param string $header  Header HTML from the editor.
 * @param string $footer  Footer HTML from the editor.
 */
function riict_doc_parts_save( $post_id, $header, $footer ) {
    foreach ( array( '_riict_header' => $header, '_riict_footer' => $footer ) as $key => $html ) {
        $clean = riict_sanitize_post_content( (string) $html );
        if ( '' === trim( wp_strip_all_tags( $clean ) ) && false === strpos( $clean, '<img' ) ) {
            delete_post_meta( $post_id, $key );
        } else {
            update_post_meta( $post_id, $key, wp_slash( $clean ) );
        }
    }
}

/**
 * Collapsible editor for the header or footer (inside a document form).
 *
 * @param string $part "header" or "footer".
 * @param string $html Current content.
 */
function riict_doc_part_editor( $part, $html ) {
    $label = 'header' === $part ? __( '📄 Header', 'riict-intranet' ) : __( '📄 Footer', 'riict-intranet' );
    $hint  = 'header' === $part
        ? __( 'Letterhead, logo, sender – printed at the top of every page.', 'riict-intranet' )
        : __( 'Address, bank details, page footer – printed at the bottom of every page.', 'riict-intranet' );
    $open  = '' !== trim( wp_strip_all_tags( (string) $html ) ) || false !== strpos( (string) $html, '<img' );
    echo '<details class="riict-doc-part riict-doc-part-' . esc_attr( $part ) . '"' . ( $open ? ' open' : '' ) . '>';
    echo '<summary>' . esc_html( $label ) . ' <small>' . esc_html( $hint ) . '</small></summary>';
    riict_render_content_editor( (string) $html, 'riict_' . $part, $part );
    echo '</details>';
}

/**
 * Header/footer HTML for the page of a document (sanitized).
 *
 * @param string $html Stored HTML.
 * @param string $part "header" or "footer".
 * @return string
 */
function riict_doc_part_html( $html, $part ) {
    if ( '' === trim( (string) $html ) ) {
        return '';
    }
    $inner = function_exists( 'riict_fpb_render' ) && riict_is_fpb_content( $html ) ? riict_fpb_render( $html, false ) : wpautop( $html );
    return '<div class="riict-doc-' . esc_attr( $part ) . '">' . riict_fpb_kses( $inner ) . '</div>';
}
