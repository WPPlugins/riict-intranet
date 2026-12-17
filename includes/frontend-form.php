<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * FORMULAR-HANDLER (Speichern nach Absenden)
 * ================================================================== */

/**
 * May the current user edit this document or news post in the front end?
 *
 * Authors may always edit their own posts – also employees whose role has
 * no edit_posts capability (they can create posts with the form, so they
 * must be able to correct them as well).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function riict_can_edit_intranet_post( $post_id ) {
    $p = get_post( $post_id );
    if ( ! $p || ! in_array( $p->post_type, array( 'riict_document', 'riict_news' ), true ) || ! is_user_logged_in() ) {
        return false;
    }
    return current_user_can( 'edit_post', $p->ID ) || (int) $p->post_author === get_current_user_id();
}

function riict_handle_frontend_submission() {
    if ( ! isset( $_POST['riict_action'] ) || $_POST['riict_action'] !== 'save_intranet_post' ) {
        return;
    }
    if ( ! is_user_logged_in() ) {
        return;
    }

    // Nonce prüfen
    if ( ! isset( $_POST['riict_frontend_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_frontend_nonce'] ) ), 'riict_save_post' ) ) {
        wp_die( esc_html__( 'Security check failed.', 'riict-intranet' ) );
    }

    // Pflichtfeld: Titel
    $title = sanitize_text_field( wp_unslash( $_POST['post_title'] ?? '' ) );
    if ( empty( $title ) ) {
        wp_die( esc_html__( 'Please enter a title.', 'riict-intranet' ) );
    }

    // Post-Typ
    $post_type = isset( $_POST['riict_post_type'] ) ? sanitize_key( $_POST['riict_post_type'] ) : 'riict_document';
    if ( ! in_array( $post_type, array( 'riict_document', 'riict_news' ), true ) ) {
        $post_type = 'riict_document';
    }

    // Bearbeiten oder neu?
    $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
    if ( $post_id > 0 && ! riict_can_edit_intranet_post( $post_id ) ) {
        wp_die( esc_html__( 'You are not allowed to edit this post.', 'riict-intranet' ) );
    }

    // Inhalt
    // Page-Builder-Inhalte brauchen class/style/data-* – siehe editor.php
    $content = riict_sanitize_post_content( wp_unslash( $_POST['post_content'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized with wp_kses_post() / the page builder sanitizer.

    // Kopf- und Fusszeile (werden in riict_doc_parts_save() bereinigt)
    $doc_header = isset( $_POST['riict_header'] ) ? wp_unslash( $_POST['riict_header'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in riict_doc_parts_save().
    $doc_footer = isset( $_POST['riict_footer'] ) ? wp_unslash( $_POST['riict_footer'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in riict_doc_parts_save().

    // "Als Vorlage speichern": Inhalt als neue Dokumentvorlage ablegen
    if ( isset( $_POST['riict_save_as_template'] ) ) {
        if ( ! function_exists( 'riict_can_manage_templates' ) || ! riict_can_manage_templates() ) {
            wp_die( esc_html__( 'You are not allowed to create templates.', 'riict-intranet' ) );
        }
        kses_remove_filters(); // content was filtered above (keeps embedded images)
        $tpl_id = wp_insert_post( wp_slash( array(
            'post_type'    => 'riict_template',
            'post_status'  => 'publish',
            'post_title'   => $title,
            'post_content' => $content,
            'post_author'  => get_current_user_id(),
        ) ), true );
        kses_init();
        if ( is_wp_error( $tpl_id ) ) {
            wp_die( esc_html( $tpl_id->get_error_message() ) );
        }
        riict_doc_parts_save( $tpl_id, $doc_header, $doc_footer );
        riict_template_save_meta( $tpl_id, riict_template_meta_from_post() );
        wp_safe_redirect( riict_templates_url( array( 'riict_tpl_edit' => $tpl_id ) ) );
        exit;
    }

    // Kategorie
    $tax_name = ( $post_type === 'riict_document' ) ? 'riict_doc_cat' : 'riict_news_cat';
    $term_id = isset( $_POST['post_cat'] ) ? absint( $_POST['post_cat'] ) : 0;

    // Art validieren
    $arten = riict_get_arten();
    $art = '';
    if ( isset( $_POST['riict_art'] ) ) {
        $key = sanitize_key( $_POST['riict_art'] );
        if ( isset( $arten[ $key ] ) ) {
            $art = $key;
        }
    }

    // Abteilung validieren
    $abteilungen = riict_get_abteilungen();
    $abt = '';
    if ( isset( $_POST['riict_abteilung'] ) ) {
        $key = sanitize_key( $_POST['riict_abteilung'] );
        if ( isset( $abteilungen[ $key ] ) ) {
            $abt = $key;
        }
    }

    // Zugriff
     $allowed_zugriff = array( 'oeffentlich', 'alle', 'abteilung', 'privat' );
    $zugriff_raw = isset( $_POST['riict_zugriff'] ) ? sanitize_key( wp_unslash( $_POST['riict_zugriff'] ) ) : '';
    $zugriff = in_array( $zugriff_raw, $allowed_zugriff, true ) ? $zugriff_raw : 'alle';

    if ( $zugriff === 'abteilung' && ! $abt ) {
    $zugriff = 'alle';
    }

    // Speichern
    $post_data = array(
        'post_title'   => $title,
        'post_content' => $content,
        'post_type'    => $post_type,
        'post_status'  => 'publish',
    );

    if ( $post_id > 0 ) {
        // Beim Bearbeiten den urspruenglichen Autor behalten - sonst
        // uebernimmt ein Administrator die Autorenschaft fremder Beitraege.
        $existing = get_post( $post_id );
        if ( ! $existing || $existing->post_type !== $post_type ) {
            wp_die( esc_html__( 'Post not found.', 'riict-intranet' ) );
        }
        $post_data['ID'] = $post_id;
        // The content has been filtered above; the core filters would remove
        // images that are embedded in the content (data URLs).
        kses_remove_filters();
        $post_id = wp_update_post( wp_slash( $post_data ), true );
        kses_init();
    } else {
        $post_data['post_author'] = get_current_user_id();
        kses_remove_filters();
        $post_id = wp_insert_post( wp_slash( $post_data ), true );
        kses_init();
    }

    // Fehler beim Speichern?
    if ( is_wp_error( $post_id ) ) {
        wp_die( ( esc_html__( 'Error while saving:', 'riict-intranet' ) . ' ' ) . esc_html( $post_id->get_error_message() ) );
    }

    // Kategorie zuweisen
    if ( $term_id > 0 ) {
        wp_set_post_terms( $post_id, array( $term_id ), $tax_name );
    }

    // Meta-Daten speichern
    riict_doc_parts_save( $post_id, $doc_header, $doc_footer );
    update_post_meta( $post_id, '_riict_art', $art );
    update_post_meta( $post_id, '_riict_abteilung', $abt );
    update_post_meta( $post_id, '_riict_zugriff', $zugriff );

    // Datei-Upload (nur Dokumente)
    if ( $post_type === 'riict_document' && ! empty( $_FILES['riict_file']['name'] ) ) {
        if ( ! function_exists( 'media_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $attachment_id = media_handle_upload( 'riict_file', $post_id );
        if ( ! is_wp_error( $attachment_id ) ) {
            $file_url = wp_get_attachment_url( $attachment_id );
            update_post_meta( $post_id, '_riict_doc_file_url', $file_url );
        }
    }

    // Weiterleitung
    $redirect = riict_dashboard_url();
    $redirect = add_query_arg( 'riict_saved', '1', $redirect );
    wp_safe_redirect( $redirect );
    exit;
}
add_action( 'template_redirect', 'riict_handle_frontend_submission' );


/* ==================================================================
 * SHORTCODE: [riict_form]
 * ================================================================== */

function riict_frontend_form_shortcode( $atts ) {
    if ( ! is_user_logged_in() ) {
        return ( '<p>' . esc_html__( 'Please log in.', 'riict-intranet' ) . '</p>' );
    }

    $atts = shortcode_atts( array(
        'type' => 'riict_document',
    ), $atts, 'riict_form' );

    // Dokumentvorlagen
    if ( riict_has_query( 'riict_templates' ) ) {
        return riict_templates_render_list();
    }
    if ( riict_has_query( 'riict_tpl_edit' ) ) {
        return riict_templates_render_edit( riict_query_text( 'riict_tpl_edit' ) );
    }

    $post_type = sanitize_key( $atts['type'] );
    if ( ! in_array( $post_type, array( 'riict_document', 'riict_news' ), true ) ) {
        $post_type = 'riict_document';
    }

    // Bearbeiten-Modus?
    $is_edit = false;
    $post    = null;

    if ( riict_query_int( 'edit_id' ) > 0 ) {
        $edit_id = riict_query_int( 'edit_id' );
        $post = get_post( $edit_id );
        // Typ des bestehenden Beitrags übernehmen – so lassen sich News
        // auch über die (Dokument-)Formularseite bearbeiten.
        if ( $post && in_array( $post->post_type, array( 'riict_document', 'riict_news' ), true )
            && riict_can_edit_intranet_post( $edit_id ) ) {
            $post_type = $post->post_type;
            $is_edit   = true;
        }
    }

    // Daten laden
    $tax_name      = ( $post_type === 'riict_document' ) ? 'riict_doc_cat' : 'riict_news_cat';
    $terms         = get_terms( array( 'taxonomy' => $tax_name, 'hide_empty' => false ) );
    $current_cat   = $is_edit ? wp_get_post_terms( $post->ID, $tax_name, array( 'fields' => 'ids' ) ) : array();
    $current_cat_id = ! empty( $current_cat ) ? $current_cat[0] : 0;
    $file_url      = $is_edit ? get_post_meta( $post->ID, '_riict_doc_file_url', true ) : '';
    $current_art   = $is_edit ? get_post_meta( $post->ID, '_riict_art', true ) : ( riict_has_query( 'riict_art' ) ? riict_query_key( 'riict_art' ) : '' );
    $current_abt   = $is_edit ? get_post_meta( $post->ID, '_riict_abteilung', true ) : riict_get_user_abteilung();
    $current_zugriff = $is_edit ? ( get_post_meta( $post->ID, '_riict_zugriff', true ) ?: 'alle' ) : 'alle';

    // Neues Dokument aus einer Vorlage?
    $prefill_title   = '';
    $prefill_content = '';
    $prefill_parts   = array( 'header' => '', 'footer' => '' );
    $tpl_id          = $is_edit ? 0 : riict_query_int( 'riict_tpl' );
    if ( $tpl_id ) {
        $prep = riict_templates_prepare( $tpl_id );
        if ( is_array( $prep ) && isset( $prep['html'] ) ) {
            return $prep['html'];
        }
        if ( is_array( $prep ) ) {
            $prefill_title   = $prep['title'];
            $prefill_content = $prep['content'];
            $prefill_parts   = array( 'header' => $prep['header'], 'footer' => $prep['footer'] );
            if ( ! empty( $prep['art'] ) ) {
                $current_art = $prep['art'];
            }
            if ( ! empty( $prep['abteilung'] ) ) {
                $current_abt = $prep['abteilung'];
            }
            if ( ! empty( $prep['zugriff'] ) ) {
                $current_zugriff = $prep['zugriff'];
            }
        }
    }
    riict_print_assets();

    ob_start();

    echo '<div class="riict-intranet-container">';

    // Erfolgsmeldung
    if ( riict_has_query( 'riict_saved' ) ) {
        echo ( '<div class="riict-notice-success">' . esc_html__( '✅ Your post has been saved.', 'riict-intranet' ) . '</div>' );
    }

    echo '<h2>' . ( $is_edit ? esc_html__( 'Edit post', 'riict-intranet' ) : esc_html__( 'Create new', 'riict-intranet' ) ) . '</h2>';
    if ( ! $is_edit && ! $prefill_content ) {
        riict_echo_html( riict_templates_render_chooser( $tpl_id ) );
    }

    echo '<form method="post" enctype="multipart/form-data" class="riict-frontend-form">';
    wp_nonce_field( 'riict_save_post', 'riict_frontend_nonce' );
    echo '<input type="hidden" name="riict_action" value="save_intranet_post">';
    // Not "post_type": WordPress would read that as a query variable and answer the request with a 404.
    echo '<input type="hidden" name="riict_post_type" value="' . esc_attr( $post_type ) . '">';
    if ( $is_edit ) {
        echo '<input type="hidden" name="post_id" value="' . esc_attr( $post->ID ) . '">';
    }

    // Titel
    echo '<p>';
    echo ( '<label for="post_title">' . esc_html__( 'Title *', 'riict-intranet' ) . '</label><br>' );
    echo '<input type="text" name="post_title" id="post_title" required value="' . esc_attr( $is_edit ? $post->post_title : $prefill_title ) . '" style="width:100%; padding:10px;">';
    echo '</p>';

    // Inhalt
    // <div> statt <p>: der Page Builder enthält Block-Elemente
    $doc_parts = $is_edit ? riict_doc_parts_get( $post->ID ) : $prefill_parts;
    riict_doc_part_editor( 'header', $doc_parts['header'] );
    echo '<div class="riict-form-content">';
    echo ( '<label for="post_content">' . esc_html__( 'Description / content', 'riict-intranet' ) . '</label>' );
    riict_render_content_editor( $is_edit ? $post->post_content : $prefill_content, 'post_content' );
    echo '</div>';
    riict_doc_part_editor( 'footer', $doc_parts['footer'] );

    // Kategorie
    echo '<p>';
    echo ( '<label for="post_cat">' . esc_html__( 'Category', 'riict-intranet' ) . '</label><br>' );
    echo '<select name="post_cat" id="post_cat" style="width:100%; padding:10px;">';
    echo ( '<option value="0">' . esc_html__( '-- None --', 'riict-intranet' ) . '</option>' );
    if ( ! is_wp_error( $terms ) ) {
        foreach ( $terms as $term ) {
            echo '<option value="' . esc_attr( $term->term_id ) . '" ' . selected( $current_cat_id, $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
        }
    }
    echo '</select>';
    echo '</p>';

    // Art
    echo '<p>';
    echo ( '<label for="riict_art">' . esc_html__( 'Type', 'riict-intranet' ) . '</label><br>' );
    echo '<select name="riict_art" id="riict_art" style="width:100%; padding:10px;">';
    echo ( '<option value="">' . esc_html__( '-- None --', 'riict-intranet' ) . '</option>' );
    foreach ( riict_get_arten() as $key => $name ) {
        echo '<option value="' . esc_attr( $key ) . '" ' . selected( $current_art, $key, false ) . '>' . esc_html( $name ) . '</option>';
    }
    echo '</select>';
    echo '</p>';

    // Abteilung
    echo '<p>';
    echo ( '<label for="riict_abteilung">' . esc_html__( 'Department', 'riict-intranet' ) . '</label><br>' );
    echo '<select name="riict_abteilung" id="riict_abteilung" style="width:100%; padding:10px;">';
    echo ( '<option value="">' . esc_html__( '-- None --', 'riict-intranet' ) . '</option>' );
    foreach ( riict_get_abteilungen() as $key => $name ) {
        echo '<option value="' . esc_attr( $key ) . '" ' . selected( $current_abt, $key, false ) . '>' . esc_html( $name ) . '</option>';
    }
    echo '</select>';
    echo '</p>';

    // Zugriff
    echo ( '<p><label for="riict_zugriff">' . esc_html__( 'Visibility', 'riict-intranet' ) . '</label><br><select name="riict_zugriff" id="riict_zugriff" style="width:100%; padding:10px;">' );
    echo '<option value="oeffentlich" ' . selected( $current_zugriff, 'oeffentlich', false ) . ( '>' . esc_html__( '🌐 Public (visible to everyone)', 'riict-intranet' ) . '</option>' );
    echo '<option value="alle" ' . selected( $current_zugriff, 'alle', false ) . ( '>' . esc_html__( '👥 All employees', 'riict-intranet' ) . '</option>' );
    echo '<option value="abteilung" ' . selected( $current_zugriff, 'abteilung', false ) . ( '>' . esc_html__( '🏢 Only members of the selected department', 'riict-intranet' ) . '</option>' );
    echo '<option value="privat" ' . selected( $current_zugriff, 'privat', false ) . ( '>' . esc_html__( '🔒 Private (only visible to me)', 'riict-intranet' ) . '</option>' );
    echo '</select></p>';

    // Datei-Upload (nur Dokumente)
    if ( $post_type === 'riict_document' ) {
        echo '<p>';
        echo ( '<label for="riict_file">' . esc_html__( 'Upload file', 'riict-intranet' ) . '</label><br>' );
        echo '<input type="file" name="riict_file" id="riict_file" style="padding:10px;">';
        echo '</p>';
        if ( $is_edit && $file_url ) {
            echo ( '<p>' . esc_html__( 'Current file:', 'riict-intranet' ) . ' <a href="' ) . esc_url( $file_url ) . ( '" target="_blank">' . esc_html__( 'View', 'riict-intranet' ) . '</a><br>' );
            echo ( '<small>' . esc_html__( 'Select a new file to replace the old one.', 'riict-intranet' ) . '</small></p>' );
        }
    }

    // Buttons
    echo '<p>';
    echo '<button type="submit" class="riict-doc-download-btn" style="width:auto;">';
    echo $is_edit ? esc_html__( 'Save changes', 'riict-intranet' ) : esc_html__( 'Publish', 'riict-intranet' );
    echo '</button>';
    echo ' ';
    riict_print_button( 'editor' );
    if ( function_exists( 'riict_can_manage_templates' ) && riict_can_manage_templates() ) {
        echo ' <button type="submit" name="riict_save_as_template" value="1" class="riict-doc-download-btn riict-btn-secondary" style="width:auto;">' . esc_html__( '📄 Save as template', 'riict-intranet' ) . '</button>';
    }

    if ( $is_edit ) {
        echo ' <a href="' . esc_url( riict_dashboard_url() ) . ( '" class="riict-doc-download-btn" style="background:#94a3b8; width:auto; text-decoration:none;">' . esc_html__( 'Cancel', 'riict-intranet' ) . '</a>' );
    }
    echo '</p>';

    echo '</form>';
    echo '</div>';

    return ob_get_clean();
}
add_shortcode( 'riict_form', 'riict_frontend_form_shortcode' );