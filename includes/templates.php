<?php
/**
 * Document templates.
 *
 * A template is a frame for new documents created with the drag-and-drop
 * editor. Placeholders are written as {{Name}} in the text. When a document
 * is created from a template, {{Datum}}, {{Benutzer}}, {{Abteilung}} and
 * {{Titel}} are filled in automatically; all other placeholders are asked
 * for in a short form.
 *
 * Everybody who may edit posts (edit_posts) can create templates; changing or
 * deleting a template follows the normal post permissions (edit_post).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Post type for templates (not public, managed in the front end).
 */
function riict_templates_register() {
    register_post_type(
        'riict_template',
        array(
            'labels'              => array(
                'name'          => __( 'Document templates', 'riict-intranet' ),
                'singular_name' => __( 'Document template', 'riict-intranet' ),
                'all_items'     => __( 'Document templates', 'riict-intranet' ),
                'edit_item'     => __( 'Edit template', 'riict-intranet' ),
            ),
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => 'edit.php?post_type=riict_document',
            'show_in_rest'        => false,
            'exclude_from_search' => true,
            'supports'            => array( 'title', 'editor', 'author' ),
            'capability_type'     => 'post',
            'map_meta_cap'        => true,
            'delete_with_user'    => false,
        )
    );
}
add_action( 'init', 'riict_templates_register' );

/**
 * May the current user create templates?
 *
 * @return bool
 */
function riict_can_manage_templates() {
    return is_user_logged_in() && current_user_can( 'edit_posts' );
}

/**
 * Templates, sorted by title.
 *
 * @param bool   $only_visible Only templates the current user may see.
 * @param string $art          Only templates of this type ('' = all).
 * @return WP_Post[]
 */
function riict_get_templates( $only_visible = true, $art = '' ) {
    $list = get_posts(
        array(
            'post_type'      => 'riict_template',
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'orderby'        => 'title',
            'order'          => 'ASC',
        )
    );
    return array_values(
        array_filter(
            $list,
            function ( $tpl ) use ( $only_visible, $art ) {
                if ( $art && get_post_meta( $tpl->ID, '_riict_art', true ) !== $art ) {
                    return false;
                }
                return ! $only_visible || riict_template_can_view( $tpl->ID );
            }
        )
    );
}

/**
 * May the current user see (and use) a template?
 * Same rules as for documents: all employees, one department or private.
 *
 * @param int $id Template ID.
 * @return bool
 */
function riict_template_can_view( $id ) {
    if ( ! is_user_logged_in() ) {
        return false;
    }
    $tpl = get_post( $id );
    if ( ! $tpl || 'riict_template' !== $tpl->post_type ) {
        return false;
    }
    if ( (int) $tpl->post_author === get_current_user_id() || current_user_can( 'edit_post', $id ) && 'privat' !== get_post_meta( $id, '_riict_zugriff', true ) ) {
        return true;
    }
    return riict_user_can_view( $id );
}

/**
 * Type, department and visibility of a template from the submitted form.
 * The caller has checked the nonce.
 *
 * @return array art, abteilung, zugriff
 */
function riict_template_meta_from_post() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by the caller.
    $arten = riict_get_arten();
    $abts  = riict_get_abteilungen();
    $art   = isset( $_POST['riict_art'] ) ? sanitize_key( wp_unslash( $_POST['riict_art'] ) ) : '';
    $abt   = isset( $_POST['riict_abteilung'] ) ? sanitize_key( wp_unslash( $_POST['riict_abteilung'] ) ) : '';
    $zug   = isset( $_POST['riict_zugriff'] ) ? sanitize_key( wp_unslash( $_POST['riict_zugriff'] ) ) : 'alle';
    // phpcs:enable
    if ( ! in_array( $zug, array( 'alle', 'abteilung', 'privat' ), true ) ) {
        $zug = 'alle';
    }
    if ( 'abteilung' === $zug && ! isset( $abts[ $abt ] ) ) {
        $zug = 'alle';
    }
    return array(
        'art'       => isset( $arten[ $art ] ) ? $art : '',
        'abteilung' => isset( $abts[ $abt ] ) ? $abt : '',
        'zugriff'   => $zug,
    );
}

/**
 * Saves type, department and visibility of a template.
 *
 * @param int   $id   Template ID.
 * @param array $meta From riict_template_meta_from_post().
 */
function riict_template_save_meta( $id, $meta ) {
    update_post_meta( $id, '_riict_art', $meta['art'] );
    update_post_meta( $id, '_riict_abteilung', $meta['abteilung'] );
    update_post_meta( $id, '_riict_zugriff', $meta['zugriff'] );
}

/**
 * Fields for type, department and visibility in the template form.
 *
 * @param WP_Post|null $tpl Template or null for a new one.
 */
function riict_template_meta_fields( $tpl ) {
    $art = $tpl ? get_post_meta( $tpl->ID, '_riict_art', true ) : riict_query_key( 'riict_art' );
    $abt = $tpl ? get_post_meta( $tpl->ID, '_riict_abteilung', true ) : riict_get_user_abteilung();
    $zug = $tpl ? ( get_post_meta( $tpl->ID, '_riict_zugriff', true ) ?: 'alle' ) : 'alle';
    echo '<div class="riict-template-meta">';
    echo '<p><label for="riict_art">' . esc_html__( 'Type', 'riict-intranet' ) . '</label><br>';
    echo '<select name="riict_art" id="riict_art" style="width:100%; padding:10px;">';
    echo '<option value="">' . esc_html__( '-- None --', 'riict-intranet' ) . '</option>';
    foreach ( riict_get_arten() as $key => $name ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( $art, $key, false ) . '>' . esc_html( $name ) . '</option>';
    }
    echo '</select></p>';
    echo '<p><label for="riict_abteilung">' . esc_html__( 'Department', 'riict-intranet' ) . '</label><br>';
    echo '<select name="riict_abteilung" id="riict_abteilung" style="width:100%; padding:10px;">';
    echo '<option value="">' . esc_html__( '-- None --', 'riict-intranet' ) . '</option>';
    foreach ( riict_get_abteilungen() as $key => $name ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( $abt, $key, false ) . '>' . esc_html( $name ) . '</option>';
    }
    echo '</select></p>';
    echo '<p><label for="riict_zugriff">' . esc_html__( 'Who may use this template?', 'riict-intranet' ) . '</label><br>';
    echo '<select name="riict_zugriff" id="riict_zugriff" style="width:100%; padding:10px;">';
    echo '<option value="alle"' . selected( $zug, 'alle', false ) . '>' . esc_html__( '👥 All employees', 'riict-intranet' ) . '</option>';
    echo '<option value="abteilung"' . selected( $zug, 'abteilung', false ) . '>' . esc_html__( '🏢 Only members of the selected department', 'riict-intranet' ) . '</option>';
    echo '<option value="privat"' . selected( $zug, 'privat', false ) . '>' . esc_html__( '🔒 Private (only visible to me)', 'riict-intranet' ) . '</option>';
    echo '</select></p>';
    echo '</div>';
}

/**
 * Short label of the visibility of a template.
 *
 * @param int $id Template ID.
 * @return string
 */
function riict_template_visibility_label( $id ) {
    $zug = get_post_meta( $id, '_riict_zugriff', true ) ?: 'alle';
    if ( 'privat' === $zug ) {
        return __( '🔒 Private', 'riict-intranet' );
    }
    if ( 'abteilung' === $zug ) {
        $abts = riict_get_abteilungen();
        $abt  = get_post_meta( $id, '_riict_abteilung', true );
        return '🏢 ' . ( isset( $abts[ $abt ] ) ? $abts[ $abt ] : $abt );
    }
    return __( '👥 All employees', 'riict-intranet' );
}

/**
 * URL of the document form with the given arguments.
 *
 * @param array $args Query arguments.
 * @return string
 */
function riict_templates_url( $args = array() ) {
    $base = remove_query_arg( array( 'riict_templates', 'riict_tpl_edit', 'riict_tpl', 'riict_tpl_msg', 'edit_id', 'riict_saved' ) );
    return add_query_arg( $args, $base );
}

/**
 * URL of the template pages on the document form page (from anywhere).
 *
 * @param array $args Query arguments, e.g. array( 'riict_tpl_edit' => 'new' ).
 * @return string '' if no form page is set.
 */
function riict_templates_page_url( $args = array( 'riict_templates' => 1 ) ) {
    $form = riict_form_url();
    return $form ? add_query_arg( $args, $form ) : '';
}

/* ==================================================================
 * Placeholders
 * ================================================================== */

/**
 * Automatic placeholders (lower case name => value).
 *
 * @param string $title Document title.
 * @return array
 */
function riict_templates_auto_values( $title ) {
    $user = wp_get_current_user();
    $abts = $user && $user->exists() ? array_values( riict_get_user_abts( $user ) ) : array();
    $date = date_i18n( get_option( 'date_format' ) );
    $name = $user && $user->exists() ? $user->display_name : '';
    $abt  = implode( ', ', $abts );
    return array(
        'datum'      => $date,
        'date'       => $date,
        'benutzer'   => $name,
        'user'       => $name,
        'abteilung'  => $abt,
        'department' => $abt,
        'titel'      => $title,
        'title'      => $title,
    );
}

/**
 * Names of the placeholders that have to be filled in by the user.
 *
 * @param string $content Template content.
 * @return string[]
 */
function riict_templates_custom_placeholders( $content ) {
    $auto = riict_templates_auto_values( '' );
    $out  = array();
    if ( preg_match_all( '/\{\{\s*([^{}<>]{1,40}?)\s*\}\}/u', wp_strip_all_tags( (string) $content ), $m ) ) {
        foreach ( $m[1] as $name ) {
            $key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
            if ( ! isset( $auto[ $key ] ) && ! in_array( $name, $out, true ) ) {
                $out[] = $name;
            }
        }
    }
    return $out;
}

/**
 * Replaces all placeholders in the template content.
 *
 * @param string $content Template content (HTML).
 * @param string $title   Document title.
 * @param array  $values  Placeholder name => value entered by the user.
 * @return string
 */
function riict_templates_fill( $content, $title, $values ) {
    $auto = riict_templates_auto_values( $title );
    return preg_replace_callback(
        '/\{\{\s*([^{}<>]{1,40}?)\s*\}\}/u',
        function ( $m ) use ( $auto, $values ) {
            $name = $m[1];
            $key  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
            if ( isset( $values[ $name ] ) ) {
                return nl2br( esc_html( $values[ $name ] ) );
            }
            if ( isset( $auto[ $key ] ) ) {
                return esc_html( $auto[ $key ] );
            }
            return $m[0];
        },
        (string) $content
    );
}

/* ==================================================================
 * Saving and deleting
 * ================================================================== */

/**
 * Handles "save template", "delete template" and "save as template".
 */
function riict_templates_handle_actions() {
    if ( ! isset( $_POST['riict_tpl_action'] ) || ! is_user_logged_in() ) {
        return;
    }
    if ( ! isset( $_POST['riict_tpl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_tpl_nonce'] ) ), 'riict_template' ) ) {
        wp_die( esc_html__( 'Security check failed.', 'riict-intranet' ) );
    }
    $action = sanitize_key( $_POST['riict_tpl_action'] );
    $id     = isset( $_POST['riict_tpl_id'] ) ? absint( $_POST['riict_tpl_id'] ) : 0;

    if ( 'delete' === $action ) {
        $tpl = $id ? get_post( $id ) : null;
        if ( ! $tpl || 'riict_template' !== $tpl->post_type || ! current_user_can( 'delete_post', $id ) ) {
            wp_die( esc_html__( 'You are not allowed to change this template.', 'riict-intranet' ) );
        }
        wp_trash_post( $id );
        wp_safe_redirect( riict_templates_url( array( 'riict_templates' => 1, 'riict_tpl_msg' => 'deleted' ) ) );
        exit;
    }

    if ( 'save' !== $action ) {
        return;
    }

    if ( $id ) {
        $tpl = get_post( $id );
        if ( ! $tpl || 'riict_template' !== $tpl->post_type || ! current_user_can( 'edit_post', $id ) ) {
            wp_die( esc_html__( 'You are not allowed to change this template.', 'riict-intranet' ) );
        }
    } elseif ( ! riict_can_manage_templates() ) {
        wp_die( esc_html__( 'You are not allowed to create templates.', 'riict-intranet' ) );
    }

    $title = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
    $doc_header = isset( $_POST['riict_header'] ) ? wp_unslash( $_POST['riict_header'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in riict_doc_parts_save().
    $doc_footer = isset( $_POST['riict_footer'] ) ? wp_unslash( $_POST['riict_footer'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in riict_doc_parts_save().
    if ( '' === $title ) {
        wp_die( esc_html__( 'Please enter a title.', 'riict-intranet' ) );
    }
    // Same sanitizer as for documents (wp_kses with the editor's allow list).
    $content = riict_sanitize_post_content( isset( $_POST['post_content'] ) ? wp_unslash( $_POST['post_content'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by riict_sanitize_post_content().

    $data = array(
        'post_type'    => 'riict_template',
        'post_status'  => 'publish',
        'post_title'   => $title,
        'post_content' => $content,
    );
    // The content has been filtered above; the core filters would remove
    // the embedded images (data URLs).
    kses_remove_filters();
    if ( $id ) {
        $data['ID'] = $id;
        $result     = wp_update_post( wp_slash( $data ), true );
    } else {
        $data['post_author'] = get_current_user_id();
        $result              = wp_insert_post( wp_slash( $data ), true );
    }
    kses_init();

    if ( is_wp_error( $result ) ) {
        wp_die( esc_html( $result->get_error_message() ) );
    }
    riict_doc_parts_save( $result, $doc_header, $doc_footer );
    riict_template_save_meta( $result, riict_template_meta_from_post() );
    wp_safe_redirect( riict_templates_url( array( 'riict_templates' => 1, 'riict_tpl_msg' => 'saved' ) ) );
    exit;
}
add_action( 'template_redirect', 'riict_templates_handle_actions', 5 );

/* ==================================================================
 * Front end (shown by [riict_form])
 * ================================================================== */

/**
 * List of templates with edit/delete buttons.
 *
 * @return string
 */
function riict_templates_render_list() {
    $msgs = array(
        'saved'   => __( 'Template saved.', 'riict-intranet' ),
        'deleted' => __( 'Template deleted.', 'riict-intranet' ),
        'samples' => __( 'Sample templates created: letter, invoice and memo.', 'riict-intranet' ),
    );
    $msg = riict_query_key( 'riict_tpl_msg' );

    ob_start();
    echo '<div class="riict-intranet-container riict-templates">';
    echo '<h2>' . esc_html__( '📄 Document templates', 'riict-intranet' ) . '</h2>';
    if ( isset( $msgs[ $msg ] ) ) {
        echo '<div class="riict-notice-success">' . esc_html( $msgs[ $msg ] ) . '</div>';
    }
    echo '<p class="riict-templates-help">' . esc_html__( 'Templates are frames for new documents. Write placeholders as {{Name}} – for example {{Customer}} or {{Project number}}. {{Datum}}, {{Benutzer}}, {{Abteilung}} and {{Titel}} are filled in automatically.', 'riict-intranet' ) . '</p>';

    echo '<p class="riict-templates-actions">';
    if ( riict_can_manage_templates() ) {
        echo '<a class="riict-doc-download-btn" href="' . esc_url( riict_templates_url( array( 'riict_tpl_edit' => 'new' ) ) ) . '">' . esc_html__( '➕ New template', 'riict-intranet' ) . '</a> ';
        echo '<form method="post" class="riict-inline-form">';
        wp_nonce_field( 'riict_template', 'riict_tpl_nonce' );
        echo '<button type="submit" name="riict_tpl_samples" value="1" class="riict-doc-download-btn riict-btn-secondary">' . esc_html__( '✨ Create sample templates (letter, invoice, memo)', 'riict-intranet' ) . '</button>';
        echo '</form> ';
    }
    echo '<a class="riict-doc-download-btn riict-btn-secondary" href="' . esc_url( riict_templates_url() ) . '">' . esc_html__( '← Back to the form', 'riict-intranet' ) . '</a>';
    echo '</p>';

    $arten      = riict_get_arten();
    $filter_art = riict_query_key( 'riict_art' );
    if ( ! isset( $arten[ $filter_art ] ) ) {
        $filter_art = '';
    }
    if ( $arten ) {
        echo '<p class="riict-templates-filter">';
        echo '<a class="' . ( '' === $filter_art ? 'riict-tpl-filter-on' : '' ) . '" href="' . esc_url( remove_query_arg( 'riict_art' ) ) . '">' . esc_html__( 'All', 'riict-intranet' ) . '</a>';
        $nav = function_exists( 'riict_arten_for_nav' ) ? riict_arten_for_nav() : $arten;
        foreach ( $arten as $key => $name ) {
            if ( ! isset( $nav[ $key ] ) && ! riict_get_templates( true, $key ) ) {
                continue;
            }
            echo ' · <a class="' . ( $key === $filter_art ? 'riict-tpl-filter-on' : '' ) . '" href="' . esc_url( add_query_arg( 'riict_art', $key ) ) . '">' . esc_html( $name ) . '</a>';
        }
        echo '</p>';
    }

    $templates = riict_get_templates( true, $filter_art );
    if ( ! $templates ) {
        echo '<p class="riict-templates-empty">' . esc_html__( 'No templates yet.', 'riict-intranet' ) . '</p>';
    } else {
        echo '<table class="riict-templates-table"><thead><tr>';
        echo '<th>' . esc_html__( 'Template', 'riict-intranet' ) . '</th>';
        echo '<th>' . esc_html__( 'Type', 'riict-intranet' ) . '</th>';
        echo '<th>' . esc_html__( 'Visible for', 'riict-intranet' ) . '</th>';
        echo '<th>' . esc_html__( 'Placeholders', 'riict-intranet' ) . '</th>';
        echo '<th>' . esc_html__( 'Author', 'riict-intranet' ) . '</th>';
        echo '<th></th></tr></thead><tbody>';
        foreach ( $templates as $tpl ) {
            $author = get_userdata( $tpl->post_author );
            $tp     = riict_doc_parts_get( $tpl->ID );
            $ph     = riict_templates_custom_placeholders( $tp['header'] . ' ' . $tpl->post_content . ' ' . $tp['footer'] );
            echo '<tr>';
            $tpl_art = get_post_meta( $tpl->ID, '_riict_art', true );
            echo '<td><strong>' . esc_html( $tpl->post_title ) . '</strong></td>';
            echo '<td>' . esc_html( isset( $arten[ $tpl_art ] ) ? $arten[ $tpl_art ] : '—' ) . '</td>';
            echo '<td>' . esc_html( riict_template_visibility_label( $tpl->ID ) ) . '</td>';
            echo '<td>' . esc_html( $ph ? implode( ', ', $ph ) : '—' ) . '</td>';
            echo '<td>' . esc_html( $author ? $author->display_name : '—' ) . '</td>';
            echo '<td class="riict-templates-row-actions">';
            echo '<a class="riict-doc-download-btn" href="' . esc_url( riict_templates_url( array( 'riict_tpl' => $tpl->ID ) ) ) . '">' . esc_html__( '📝 Use', 'riict-intranet' ) . '</a> ';
            if ( current_user_can( 'edit_post', $tpl->ID ) ) {
                echo '<a class="riict-edit-btn" href="' . esc_url( riict_templates_url( array( 'riict_tpl_edit' => $tpl->ID ) ) ) . '">' . esc_html__( '✏️ Edit', 'riict-intranet' ) . '</a> ';
            }
            if ( current_user_can( 'delete_post', $tpl->ID ) ) {
                echo '<form method="post" class="riict-inline-form" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Delete this template?', 'riict-intranet' ) ) ) . ');">';
                wp_nonce_field( 'riict_template', 'riict_tpl_nonce' );
                echo '<input type="hidden" name="riict_tpl_action" value="delete">';
                echo '<input type="hidden" name="riict_tpl_id" value="' . esc_attr( $tpl->ID ) . '">';
                echo '<button type="submit" class="riict-delete-btn">' . esc_html__( '🗑️ Delete', 'riict-intranet' ) . '</button>';
                echo '</form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
    return ob_get_clean();
}

/**
 * Form for creating or changing a template.
 *
 * @param string $which "new" or a template ID.
 * @return string
 */
function riict_templates_render_edit( $which ) {
    $tpl = null;
    if ( 'new' !== $which ) {
        $tpl = get_post( absint( $which ) );
        if ( ! $tpl || 'riict_template' !== $tpl->post_type || ! current_user_can( 'edit_post', $tpl->ID ) ) {
            return '<p>' . esc_html__( 'You are not allowed to change this template.', 'riict-intranet' ) . '</p>';
        }
    } elseif ( ! riict_can_manage_templates() ) {
        return '<p>' . esc_html__( 'You are not allowed to create templates.', 'riict-intranet' ) . '</p>';
    }

    riict_print_assets();

    ob_start();
    echo '<div class="riict-intranet-container riict-templates">';
    echo '<h2>' . ( $tpl ? esc_html__( 'Edit template', 'riict-intranet' ) : esc_html__( 'New template', 'riict-intranet' ) ) . '</h2>';
    echo '<p class="riict-templates-help">' . esc_html__( 'Placeholders: write {{Name}} in the text. {{Datum}}, {{Benutzer}}, {{Abteilung}} and {{Titel}} are filled in automatically, all others are asked for when a document is created.', 'riict-intranet' ) . '</p>';
    echo '<form method="post" class="riict-frontend-form">';
    wp_nonce_field( 'riict_template', 'riict_tpl_nonce' );
    echo '<input type="hidden" name="riict_tpl_action" value="save">';
    echo '<input type="hidden" name="riict_tpl_id" value="' . esc_attr( $tpl ? $tpl->ID : 0 ) . '">';
    echo '<p><label for="post_title">' . esc_html__( 'Name of the template *', 'riict-intranet' ) . '</label><br>';
    echo '<input type="text" name="post_title" id="post_title" required value="' . esc_attr( $tpl ? $tpl->post_title : '' ) . '" style="width:100%; padding:10px;"></p>';
    riict_template_meta_fields( $tpl );
    $parts = $tpl ? riict_doc_parts_get( $tpl->ID ) : array( 'header' => '', 'footer' => '' );
    riict_doc_part_editor( 'header', $parts['header'] );
    echo '<div class="riict-form-content">';
    echo '<label for="post_content">' . esc_html__( 'Content', 'riict-intranet' ) . '</label>';
    riict_render_content_editor( $tpl ? $tpl->post_content : '', 'post_content' );
    echo '</div>';
    riict_doc_part_editor( 'footer', $parts['footer'] );
    echo '<p>';
    echo '<button type="submit" class="riict-doc-download-btn" style="width:auto;">' . esc_html__( '💾 Save template', 'riict-intranet' ) . '</button> ';
    riict_print_button( 'editor' );
    echo ' <a href="' . esc_url( riict_templates_url( array( 'riict_templates' => 1 ) ) ) . '" class="riict-doc-download-btn riict-btn-secondary" style="width:auto;">' . esc_html__( 'Cancel', 'riict-intranet' ) . '</a>';
    echo '</p>';
    echo '</form></div>';
    return ob_get_clean();
}

/**
 * Template chooser shown above the form for new documents.
 *
 * @param int $current Selected template ID.
 * @return string
 */
function riict_templates_render_chooser( $current = 0 ) {
    $templates = riict_get_templates();
    ob_start();
    echo '<div class="riict-template-chooser">';
    if ( $templates ) {
        echo '<form method="get" class="riict-template-chooser-form">';
        // Keep the other query arguments of the page (e.g. page_id).
        foreach ( riict_query_all() as $k => $v ) {
            if ( in_array( $k, array( 'riict_tpl', 'riict_saved', 'riict_tpl_msg' ), true ) ) {
                continue;
            }
            echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
        }
        echo '<label for="riict_tpl">' . esc_html__( 'Start from a template:', 'riict-intranet' ) . '</label> ';
        echo '<select name="riict_tpl" id="riict_tpl">';
        echo '<option value="0">' . esc_html__( '— Empty document —', 'riict-intranet' ) . '</option>';
        $arten  = riict_get_arten();
        $prefer = riict_query_key( 'riict_art' );
        $groups = array();
        foreach ( $templates as $tpl ) {
            $a              = get_post_meta( $tpl->ID, '_riict_art', true );
            $a              = isset( $arten[ $a ] ) ? $a : '';
            $groups[ $a ][] = $tpl;
        }
        uksort(
            $groups,
            function ( $x, $y ) use ( $prefer, $arten ) {
                if ( '' !== $prefer && $x === $prefer ) {
                    return -1;
                }
                if ( '' !== $prefer && $y === $prefer ) {
                    return 1;
                }
                if ( '' === $x ) {
                    return 1;
                }
                if ( '' === $y ) {
                    return -1;
                }
                return strnatcasecmp( $arten[ $x ], $arten[ $y ] );
            }
        );
        foreach ( $groups as $a => $list ) {
            echo '<optgroup label="' . esc_attr( '' === $a ? __( 'Without type', 'riict-intranet' ) : $arten[ $a ] ) . '">';
            foreach ( $list as $tpl ) {
                echo '<option value="' . esc_attr( $tpl->ID ) . '"' . selected( $current, $tpl->ID, false ) . '>' . esc_html( $tpl->post_title ) . '</option>';
            }
            echo '</optgroup>';
        }
        echo '</select> ';
        echo '<button type="submit" class="riict-edit-btn">' . esc_html__( 'Use', 'riict-intranet' ) . '</button>';
        echo '</form>';
    }
    echo '<a class="riict-template-manage" href="' . esc_url( riict_templates_url( array( 'riict_templates' => 1 ) ) ) . '">' . esc_html__( '📄 Manage templates', 'riict-intranet' ) . '</a>';
    echo '</div>';
    return ob_get_clean();
}

/**
 * Prepares a new document from a template.
 *
 * Returns array( 'html' => form to fill in placeholders, or '' ) or
 * array( 'title' => ..., 'content' => ... ) once everything is filled in.
 *
 * @param int $tpl_id Template ID.
 * @return array|null
 */
function riict_templates_prepare( $tpl_id ) {
    $tpl = get_post( $tpl_id );
    if ( ! $tpl || 'riict_template' !== $tpl->post_type || 'publish' !== $tpl->post_status || ! riict_template_can_view( $tpl->ID ) ) {
        return null;
    }
    $parts  = riict_doc_parts_get( $tpl->ID );
    $custom = riict_templates_custom_placeholders( $parts['header'] . ' ' . $tpl->post_content . ' ' . $parts['footer'] );

    // Placeholder form submitted?
    if ( isset( $_POST['riict_tpl_fill_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_tpl_fill_nonce'] ) ), 'riict_tpl_fill_' . $tpl->ID ) ) {
        $title  = isset( $_POST['riict_doc_title'] ) ? sanitize_text_field( wp_unslash( $_POST['riict_doc_title'] ) ) : '';
        $values = array();
        $posted = isset( $_POST['riict_ph'] ) && is_array( $_POST['riict_ph'] ) ? array_map( 'sanitize_textarea_field', wp_unslash( $_POST['riict_ph'] ) ) : array();
        foreach ( $custom as $name ) {
            $k               = md5( $name );
            $values[ $name ] = isset( $posted[ $k ] ) ? $posted[ $k ] : '';
        }
        return array(
            'title'   => $title,
            'content' => riict_templates_fill( $tpl->post_content, $title, $values ),
            'header'  => riict_templates_fill( $parts['header'], $title, $values ),
            'footer'  => riict_templates_fill( $parts['footer'], $title, $values ),
            'art'     => get_post_meta( $tpl->ID, '_riict_art', true ),
            'abteilung' => get_post_meta( $tpl->ID, '_riict_abteilung', true ),
            'zugriff' => get_post_meta( $tpl->ID, '_riict_zugriff', true ),
        );
    }

    ob_start();
    echo '<div class="riict-intranet-container riict-templates">';
    echo '<h2>' . esc_html( sprintf( /* translators: %s: template name */ __( 'New document from “%s”', 'riict-intranet' ), $tpl->post_title ) ) . '</h2>';
    echo '<form method="post" class="riict-frontend-form riict-template-fill">';
    wp_nonce_field( 'riict_tpl_fill_' . $tpl->ID, 'riict_tpl_fill_nonce' );
    echo '<p><label for="riict_doc_title">' . esc_html__( 'Title *', 'riict-intranet' ) . '</label><br>';
    echo '<input type="text" name="riict_doc_title" id="riict_doc_title" required style="width:100%; padding:10px;"></p>';
    foreach ( $custom as $i => $name ) {
        $fid = 'riict_ph_' . $i;
        echo '<p><label for="' . esc_attr( $fid ) . '">' . esc_html( $name ) . '</label><br>';
        echo '<input type="text" name="riict_ph[' . esc_attr( md5( $name ) ) . ']" id="' . esc_attr( $fid ) . '" style="width:100%; padding:10px;"></p>';
    }
    echo '<p class="riict-templates-help">' . esc_html__( 'Date, user, department and title are filled in automatically.', 'riict-intranet' ) . '</p>';
    echo '<p><button type="submit" class="riict-doc-download-btn" style="width:auto;">' . esc_html__( 'Create document', 'riict-intranet' ) . '</button> ';
    echo '<a class="riict-doc-download-btn riict-btn-secondary" style="width:auto;" href="' . esc_url( riict_templates_url() ) . '">' . esc_html__( 'Cancel', 'riict-intranet' ) . '</a></p>';
    echo '</form></div>';
    return array( 'html' => ob_get_clean() );
}

/* ==================================================================
 * Sample templates: letter, invoice, memo
 * ================================================================== */

/**
 * Text widget of the editor.
 *
 * @param string $blocks Paragraph HTML.
 * @param string $style  Style of the text element.
 * @return string
 */
function riict_tpl_text( $blocks, $style = 'font-size:11pt;color:#1c1d21;text-align:left' ) {
    return '<div class="fpb-widget" data-type="text" data-id="' . esc_attr( 'w' . wp_generate_password( 8, false ) ) . '"><div class="fpb-widget-content">'
        . '<div class="fpb-w-text fpb-widget-editable" style="' . esc_attr( $style ) . '">' . $blocks . '</div></div></div>';
}

/**
 * Paragraph with tab stops.
 *
 * @param string $html  Content, \t marks a tab.
 * @param string $tabs  Tab stops, e.g. "R:170".
 * @param string $style Paragraph style.
 * @return string
 */
function riict_tpl_p( $html, $tabs = '', $style = 'margin:0 0 3pt' ) {
    $html = str_replace( "\t", '<span class="fpb-tab" style="width:10mm">' . "\t" . '</span>', $html );
    return '<p' . ( $tabs ? ' data-tabs="' . esc_attr( $tabs ) . '"' : '' ) . ' style="' . esc_attr( $style ) . '">' . $html . '</p>';
}

/**
 * Table widget.
 *
 * @param array $rows First row = header.
 * @return string
 */
function riict_tpl_table( $rows ) {
    $html = '<div class="fpb-w-table-wrap"><table class="fpb-w-table fpb-tbl-lines"><thead><tr>';
    foreach ( array_shift( $rows ) as $i => $h ) {
        $html .= '<th class="fpb-widget-editable"' . ( $i >= 2 ? ' style="text-align:right"' : '' ) . '>' . esc_html( $h ) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ( $rows as $row ) {
        $html .= '<tr>';
        foreach ( $row as $i => $c ) {
            $html .= '<td class="fpb-widget-editable"' . ( $i >= 2 ? ' style="text-align:right"' : '' ) . '>' . esc_html( $c ) . '</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div>';
    return '<div class="fpb-widget" data-type="table" data-id="' . esc_attr( 'w' . wp_generate_password( 8, false ) ) . '"><div class="fpb-widget-content">' . $html . '</div></div>';
}

/**
 * Definitions of the sample templates.
 *
 * @return array[] title, header, content, footer
 */
function riict_templates_samples() {
    $company = esc_html__( 'Your Company Ltd', 'riict-intranet' );
    $address = esc_html__( 'Sample Street 1 · 8000 Zurich', 'riict-intranet' );
    $contact = esc_html__( 'Phone +41 00 000 00 00 · info@example.com · www.example.com', 'riict-intranet' );
    $ph      = function ( $name ) {
        return '{{' . esc_html( $name ) . '}}';
    };
    $small   = 'font-size:8.5pt;color:#475569;text-align:center';

    $letter_header = riict_tpl_text( riict_tpl_p( '<strong>' . $company . '</strong><br>' . $address, '', 'margin:0;text-align:right' ) );
    $letter = riict_tpl_text(
        riict_tpl_p( '<u>' . $company . ' · ' . $address . '</u>', '', 'margin:0 0 4pt;font-size:7.5pt' )
        . riict_tpl_p( $ph( __( 'Recipient', 'riict-intranet' ) ) . '<br>' . $ph( __( 'Street', 'riict-intranet' ) ) . '<br>' . $ph( __( 'Postcode and town', 'riict-intranet' ) ), '', 'margin:0 0 16mm' )
        . riict_tpl_p( "\t" . $ph( __( 'Place', 'riict-intranet' ) ) . ', {{' . esc_html__( 'Date', 'riict-intranet' ) . '}}', 'R:170', 'margin:0 0 10mm' )
        . riict_tpl_p( '<strong>' . $ph( __( 'Subject', 'riict-intranet' ) ) . '</strong>', '', 'margin:0 0 8mm' )
        . riict_tpl_p( esc_html__( 'Dear Sir or Madam', 'riict-intranet' ), '', 'margin:0 0 8pt' )
        . riict_tpl_p( esc_html__( 'Write your text here.', 'riict-intranet' ), '', 'margin:0 0 8pt' )
        . riict_tpl_p( esc_html__( 'Kind regards', 'riict-intranet' ), '', 'margin:8pt 0 14mm' )
        . riict_tpl_p( '{{' . esc_html__( 'User', 'riict-intranet' ) . '}}<br>' . $company, '', 'margin:0' )
    );
    $letter_footer = riict_tpl_text( riict_tpl_p( $company . ' · ' . $address . '<br>' . $contact, '', 'margin:0' ), $small );

    $invoice_header = riict_tpl_text( riict_tpl_p( '<span style="font-size:16pt"><strong>' . $company . '</strong></span><br>' . $address, '', 'margin:0;text-align:right' ) );
    $invoice = riict_tpl_text(
        riict_tpl_p( $ph( __( 'Customer', 'riict-intranet' ) ) . '<br>' . $ph( __( 'Street', 'riict-intranet' ) ) . '<br>' . $ph( __( 'Postcode and town', 'riict-intranet' ) ), '', 'margin:0 0 14mm' )
        . '<h2 style="margin:0 0 6mm">' . esc_html__( 'Invoice', 'riict-intranet' ) . '</h2>'
        . riict_tpl_p( esc_html__( 'Invoice number:', 'riict-intranet' ) . "\t" . $ph( __( 'Invoice number', 'riict-intranet' ) ), 'L:45' )
        . riict_tpl_p( esc_html__( 'Invoice date:', 'riict-intranet' ) . "\t{{" . esc_html__( 'Date', 'riict-intranet' ) . '}}', 'L:45' )
        . riict_tpl_p( esc_html__( 'Customer number:', 'riict-intranet' ) . "\t" . $ph( __( 'Customer number', 'riict-intranet' ) ), 'L:45' )
        . riict_tpl_p( esc_html__( 'Payable by:', 'riict-intranet' ) . "\t" . $ph( __( 'Due date', 'riict-intranet' ) ), 'L:45', 'margin:0 0 8mm' )
    )
    . riict_tpl_table(
        array(
            array( __( 'Item', 'riict-intranet' ), __( 'Description', 'riict-intranet' ), __( 'Quantity', 'riict-intranet' ), __( 'Price', 'riict-intranet' ), __( 'Amount', 'riict-intranet' ) ),
            array( '1', '', '1', '0.00', '0.00' ),
            array( '2', '', '1', '0.00', '0.00' ),
            array( '3', '', '1', '0.00', '0.00' ),
        )
    )
    . riict_tpl_text(
        riict_tpl_p( esc_html__( 'Subtotal', 'riict-intranet' ) . "\tCHF 0.00", 'R:170', 'margin:6mm 0 3pt' )
        . riict_tpl_p( esc_html__( 'VAT 8.1 %', 'riict-intranet' ) . "\tCHF 0.00", 'R:170' )
        . riict_tpl_p( '<strong>' . esc_html__( 'Total', 'riict-intranet' ) . "\tCHF 0.00</strong>", 'R:170', 'margin:3pt 0 10mm;border-top:1px solid #1c1d21;padding-top:3pt' )
        . riict_tpl_p( esc_html__( 'Payable within 30 days without deduction. Thank you for your order.', 'riict-intranet' ) )
    );
    $invoice_footer = riict_tpl_text( riict_tpl_p( $company . ' · ' . $address . '<br>' . esc_html__( 'IBAN CH00 0000 0000 0000 0000 0 · VAT no. CHE-000.000.000', 'riict-intranet' ), '', 'margin:0' ), $small );

    $memo = riict_tpl_text(
        '<h1 style="margin:0 0 6mm">' . esc_html__( 'Memo', 'riict-intranet' ) . '</h1>'
        . riict_tpl_p( esc_html__( 'Date:', 'riict-intranet' ) . "\t{{" . esc_html__( 'Date', 'riict-intranet' ) . '}}', 'L:40' )
        . riict_tpl_p( esc_html__( 'Written by:', 'riict-intranet' ) . "\t{{" . esc_html__( 'User', 'riict-intranet' ) . '}}', 'L:40' )
        . riict_tpl_p( esc_html__( 'Department:', 'riict-intranet' ) . "\t{{" . esc_html__( 'Department', 'riict-intranet' ) . '}}', 'L:40' )
        . riict_tpl_p( esc_html__( 'Participants:', 'riict-intranet' ) . "\t" . $ph( __( 'Participants', 'riict-intranet' ) ), 'L:40' )
        . riict_tpl_p( '<strong>' . esc_html__( 'Subject:', 'riict-intranet' ) . "\t" . $ph( __( 'Subject', 'riict-intranet' ) ) . '</strong>', 'L:40', 'margin:0 0 8mm' )
        . riict_tpl_p( esc_html__( 'Write your text here.', 'riict-intranet' ) )
    );
    $memo_footer = riict_tpl_text( riict_tpl_p( esc_html__( 'Internal', 'riict-intranet' ) . ' · ' . $company, '', 'margin:0' ), $small );

    return array(
        array( __( 'Letter', 'riict-intranet' ), $letter_header, $letter, $letter_footer ),
        array( __( 'Invoice', 'riict-intranet' ), $invoice_header, $invoice, $invoice_footer ),
        array( __( 'Memo', 'riict-intranet' ), '', $memo, $memo_footer ),
    );
}

/**
 * Creates the sample templates (button in the template list).
 */
function riict_templates_handle_samples() {
    if ( ! isset( $_POST['riict_tpl_samples'] ) || ! is_user_logged_in() ) {
        return;
    }
    if ( ! isset( $_POST['riict_tpl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_tpl_nonce'] ) ), 'riict_template' ) ) {
        wp_die( esc_html__( 'Security check failed.', 'riict-intranet' ) );
    }
    if ( ! riict_can_manage_templates() ) {
        wp_die( esc_html__( 'You are not allowed to create templates.', 'riict-intranet' ) );
    }
    $existing = array();
    foreach ( riict_get_templates( false ) as $tpl ) {
        $existing[ $tpl->post_title ] = true;
    }
    foreach ( riict_templates_samples() as $s ) {
        if ( isset( $existing[ $s[0] ] ) ) {
            continue; // created before – clicking twice creates no duplicates
        }
        kses_remove_filters(); // the markup is built and escaped above
        $id = wp_insert_post( wp_slash( array(
            'post_type'    => 'riict_template',
            'post_status'  => 'publish',
            'post_title'   => $s[0],
            'post_content' => riict_sanitize_post_content( $s[2] ),
            'post_author'  => get_current_user_id(),
        ) ), true );
        kses_init();
        if ( ! is_wp_error( $id ) ) {
            riict_doc_parts_save( $id, $s[1], $s[3] );
        }
    }
    wp_safe_redirect( riict_templates_url( array( 'riict_templates' => 1, 'riict_tpl_msg' => 'samples' ) ) );
    exit;
}
add_action( 'template_redirect', 'riict_templates_handle_samples', 5 );
