<?php
/**
 * Print preview (A4).
 *
 * A button opens the document in an A4 preview inside the page; "Print"
 * prints only this preview (assets/js/print.js, assets/css/print.css).
 * Available in the document form (current editor content), in the template
 * form and on the page of a document or news post.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Loads script and style of the print preview.
 */
function riict_print_assets() {
    riict_enqueue_script( 'riict-print' );
    wp_enqueue_style( 'riict-print' );
    if ( function_exists( 'riict_fpb_enqueue_content_css' ) ) {
        riict_fpb_enqueue_content_css();
    }
}

/**
 * Prints the "Print preview" button.
 *
 * @param string $source "editor" (content of the editor in the same form) or "content" (the surrounding .riict-print-source).
 */
function riict_print_button( $source = 'content' ) {
    riict_print_assets();
    echo '<button type="button" class="riict-print-btn riict-doc-download-btn riict-btn-secondary" style="width:auto;" data-riict-print="' . esc_attr( 'editor' === $source ? 'editor' : 'content' ) . '">' . esc_html__( '🖨️ Print preview', 'riict-intranet' ) . '</button>';
}

/**
 * Data for assets/js/print.js (window.RIICT_PRINT_DATA).
 *
 * @return array
 */
function riict_print_script_data() {
    return array(
        'title'   => __( 'Print preview (A4)', 'riict-intranet' ),
        'print'   => __( '🖨️ Print', 'riict-intranet' ),
        'close'   => __( 'Close', 'riict-intranet' ),
        'empty'   => __( 'There is no content to print yet.', 'riict-intranet' ),
        'untitled' => __( 'Document', 'riict-intranet' ),
        'withTitle' => __( 'Print title', 'riict-intranet' ),
        'present'   => __( 'Presentation', 'riict-intranet' ),
        'prev'      => __( 'Previous slide', 'riict-intranet' ),
        'next'      => __( 'Next slide', 'riict-intranet' ),
        'end'       => __( 'End presentation (Esc)', 'riict-intranet' ),
    );
}

/**
 * Adds the print button to the page of a document or news post.
 *
 * @param string $content Post content (already rendered).
 * @return string
 */
function riict_print_wrap_content( $content ) {
    if ( ! is_singular( array( 'riict_document', 'riict_news' ) ) || (int) get_the_ID() !== (int) get_queried_object_id() ) {
        return $content;
    }
    riict_print_assets();
    $present = false !== strpos( $content, 'fpb-w-slide' )
        ? ' <button type="button" class="riict-present-btn">' . esc_html__( '▶ Present', 'riict-intranet' ) . '</button>'
        : '';
    $button  = '<p class="riict-print-actions"><button type="button" class="riict-print-btn" data-riict-print="content">' . esc_html__( '🖨️ Print preview', 'riict-intranet' ) . '</button>' . $present . '</p>';
    $parts  = riict_doc_parts_get( get_the_ID() );
    return $button . '<div class="riict-print-source" data-riict-title="' . esc_attr( get_the_title() ) . '">'
        . riict_doc_part_html( $parts['header'], 'header' )
        . '<div class="riict-doc-body">' . $content . '</div>'
        . riict_doc_part_html( $parts['footer'], 'footer' )
        . '</div>';
}
add_filter( 'the_content', 'riict_print_wrap_content', 9998 );
