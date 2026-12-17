<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * SHORTCODE: BUILDER (Formular-Editor)
 * ================================================================== */

function riict_survey_builder_shortcode() {
    if ( ! riict_can_manage_surveys() ) {
        return ( '<p>' . esc_html__( 'No permission. Only administrators can edit forms.', 'riict-intranet' ) . '</p>' );
    }

    // Vorschau für Admins abfangen und "true" übergeben
    $preview_slug = riict_has_query( 'preview_survey' ) ? riict_query_text( 'preview_survey' ) : '';
    if ( $preview_slug ) {
        return riict_survey_render_fill( $preview_slug, true );
    }

    $edit_slug = riict_has_query( 'edit_survey' ) ? riict_query_text( 'edit_survey' ) : '';
    $new_form = riict_has_query( 'new_survey' );
    
    if ( $edit_slug ) {
        return riict_survey_render_builder_edit( $edit_slug );
    }
    if ( $new_form ) {
        return riict_survey_render_builder_new();
    }
    
    return riict_survey_render_builder_overview();
}
add_shortcode( 'riict_survey_builder', 'riict_survey_builder_shortcode' );

/* ==================================================================
 * RENDER: BUILDER ÜBERSICHT
 * ================================================================== */

function riict_survey_render_builder_overview() {
    ob_start();
    
    $forms = riict_survey_scanned_forms();
    $abt = riict_get_abteilungen();
    
    ?>
    <div class="riict-survey-container">
        <h2 class="riict-admin-heading"><?php esc_html_e( '📝 Form builder', 'riict-intranet' ); ?></h2>
        <p class="riict-admin-desc"><?php esc_html_e( 'Create and edit forms for your surveys.', 'riict-intranet' ); ?></p>
        
        <div style="margin: 20px 0;">
            <a href="<?php echo esc_url( add_query_arg( 'new_survey', '1', remove_query_arg( array( 'edit_survey', 'new_survey' ) ) ) ); ?>" class="riict-survey-btn riict-survey-btn-primary"><?php esc_html_e( '➕ Create new form', 'riict-intranet' ); ?></a>
            <a href="<?php echo esc_url( remove_query_arg( array( 'edit_survey', 'new_survey' ) ) ); ?>" class="riict-survey-btn riict-survey-btn-secondary"><?php esc_html_e( '← Back to overview', 'riict-intranet' ); ?></a>
        </div>
        
        <?php riict_survey_show_notice(); ?>
        
        <div style="margin-top: 20px;">
            <h3><?php esc_html_e( 'Existing forms', 'riict-intranet' ); ?></h3>
            
            <?php if ( empty( $forms ) ) : ?>
                <div class="riict-folders-empty"><?php esc_html_e( 'No forms yet. Create your first form!', 'riict-intranet' ); ?></div>
            <?php else : ?>
                <table class="riict-admin-table" style="width:100%; border-collapse:collapse;">
                    <thead>
                        <tr style="background:#f1f1f1;">
                            <th style="padding:10px; text-align:left;"><?php esc_html_e( 'Title', 'riict-intranet' ); ?></th>
                            <th style="padding:10px; text-align:left;"><?php esc_html_e( 'Folder', 'riict-intranet' ); ?></th>
                            <th style="padding:10px; text-align:center;"><?php esc_html_e( 'Questions', 'riict-intranet' ); ?></th>
                            <th style="padding:10px; text-align:center;"><?php esc_html_e( 'Answers', 'riict-intranet' ); ?></th>
                            <th style="padding:10px; text-align:center;"><?php esc_html_e( 'Actions', 'riict-intranet' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $forms as $slug => $f ) : 
                            $count = riict_survey_count_responses( $slug );
                            $edit_url = add_query_arg( 'edit_survey', $slug, remove_query_arg( array( 'new_survey', 'edit_survey' ) ) );
                        ?>
                            <tr>
                                <td style="padding:10px;"><strong><?php echo esc_html( $f['title'] ); ?></strong></td>
                                <td style="padding:10px;"><code><?php 
                                    $abt_names = riict_get_abteilungen(); 
                                    echo esc_html( $abt_names[ $f['folder'] ] ?? $f['folder'] ); 
                                ?></code></td>
                                <td style="padding:10px; text-align:center;"><?php echo intval( $f['fields'] ); ?></td>
                                <td style="padding:10px; text-align:center;"><?php echo intval( $count ); ?></td>
                                <td style="padding:10px; text-align:center;">
                                    <a href="<?php echo esc_url( $edit_url ); ?>" class="riict-survey-btn riict-survey-btn-small"><?php esc_html_e( '✏️ Edit', 'riict-intranet' ); ?></a>
                                    <form method="post" style="display:inline;" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Really delete? All answers will be deleted as well.', 'riict-intranet' ) ) ); ?>);">
                                        <input type="hidden" name="riict_survey_action" value="delete_form">
                                        <input type="hidden" name="form_slug" value="<?php echo esc_attr( $slug ); ?>">
                                        <?php wp_nonce_field( 'riict_survey', 'riict_survey_nonce' ); ?>
                                        <button type="submit" class="riict-survey-btn riict-survey-btn-danger riict-survey-btn-small"><?php esc_html_e( '🗑️ Delete', 'riict-intranet' ); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php
    
    return ob_get_clean();
}

/* ==================================================================
 * RENDER: BUILDER NEU
 * ================================================================== */

function riict_survey_render_builder_new() {
    $abt = riict_get_abteilungen();
    $default_folder = riict_has_query( 'folder' ) ? riict_query_key( 'folder' ) : 'umfragen';
    
    ob_start();
    ?>
    <div class="riict-survey-container">
        <h2 class="riict-admin-heading"><?php esc_html_e( '📝 Create new form', 'riict-intranet' ); ?></h2>
        
        <a href="<?php echo esc_url( remove_query_arg( 'new_survey' ) ); ?>" class="riict-survey-btn riict-survey-btn-secondary" style="margin-bottom:20px;"><?php esc_html_e( '← Back to overview', 'riict-intranet' ); ?></a>
        
        <?php riict_survey_show_notice(); ?>
        
        <form method="post" id="riict-survey-builder-form">
            <input type="hidden" name="riict_survey_action" value="save_form">
            <input type="hidden" name="form_id" value="">
            <?php wp_nonce_field( 'riict_survey', 'riict_survey_nonce' ); ?>
            
            <div class="riict-survey-builder-section">
                <h3><?php esc_html_e( 'Form settings', 'riict-intranet' ); ?></h3>
                
                <div class="riict-survey-builder-field">
                    <label for="form_title"><?php esc_html_e( 'Title', 'riict-intranet' ); ?> <span class="riict-survey-required">*</span></label>
                    <input type="text" name="form_title" id="form_title" class="riict-survey-input" required>
                </div>
                
                <div class="riict-survey-builder-field">
                    <label for="form_desc"><?php esc_html_e( 'Description', 'riict-intranet' ); ?></label>
                    <textarea name="form_desc" id="form_desc" rows="3" class="riict-survey-input"></textarea>
                </div>
                
                <div class="riict-survey-builder-field">
                    <label for="form_folder"><?php esc_html_e( 'Department / folder', 'riict-intranet' ); ?> <span class="riict-survey-required">*</span></label>
                        <select name="form_folder" id="form_folder" class="riict-survey-input" required>
                        <option value="" disabled selected><?php esc_html_e( '— Please select —', 'riict-intranet' ); ?></option>
                        <?php foreach ( $abt as $key => $name ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $default_folder, $key ); ?>>
                        <?php echo esc_html( $name ); ?>
                        </option>
                        <?php endforeach; ?>
                        </select>
                </div>            
            <div class="riict-survey-builder-section">
                <h3><?php esc_html_e( 'Questions', 'riict-intranet' ); ?> <span id="field-count" class="riict-survey-count-badge">(0)</span></h3>
                
                <div class="riict-survey-add-buttons">
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('text')"><?php esc_html_e( '➕ Text field', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('textarea')"><?php esc_html_e( '➕ Text area', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('number')"><?php esc_html_e( '➕ Number', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('email')"><?php esc_html_e( '➕ E-mail', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('date')"><?php esc_html_e( '➕ Date', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('select')"><?php esc_html_e( '➕ Dropdown', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('radio')"><?php esc_html_e( '➕ Single choice', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('checkbox')"><?php esc_html_e( '➕ Multiple choice', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('heading')"><?php esc_html_e( '➕ Heading', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('paragraph')"><?php esc_html_e( '➕ Info text', 'riict-intranet' ); ?></button>
                </div>
                
                <div id="fields-container" style="margin-top: 20px;">
                    <!-- Felder werden hier per JavaScript eingefügt -->
                </div>
                
                <input type="hidden" name="fields" id="fields-json" value="[]">
            </div>
            
            <div style="margin-top:20px;">
                <button type="submit" class="riict-survey-btn riict-survey-btn-primary"><?php esc_html_e( '💾 Save form', 'riict-intranet' ); ?></button>
                <a href="<?php echo esc_url( remove_query_arg( 'new_survey' ) ); ?>" class="riict-survey-btn riict-survey-btn-secondary"><?php esc_html_e( 'Cancel', 'riict-intranet' ); ?></a>
            </div>
        </form>
    </div>
    
    <?php riict_survey_print_js(); ?>
    <?php
    
    return ob_get_clean();
}

/* ==================================================================
 * RENDER: BUILDER EDIT
 * ================================================================== */

function riict_survey_render_builder_edit( $slug ) {
    $form = riict_survey_load_form( $slug );
    if ( ! $form ) {
        return ( '<p>' . esc_html__( 'Form not found.', 'riict-intranet' ) . '</p>' );
    }
    
    $parts = explode( '/', $slug );
    $folder = $parts[0];
    $form_id = $parts[1] ?? '';
    $abt = riict_get_abteilungen();
    
    // Vorschau-Link korrigiert (übergibt jetzt den Slug)
    $preview_url = add_query_arg( 'preview_survey', $slug, remove_query_arg( 'edit_survey' ) );
    
    ob_start();
    ?>
    <div class="riict-survey-container">
        <h2 class="riict-admin-heading"><?php esc_html_e( '✏️ Edit form:', 'riict-intranet' ); ?> <?php echo esc_html( $form['title'] ); ?></h2>
        
        <a href="<?php echo esc_url( remove_query_arg( 'edit_survey' ) ); ?>" class="riict-survey-btn riict-survey-btn-secondary" style="margin-bottom:20px;"><?php esc_html_e( '← Back to overview', 'riict-intranet' ); ?></a>
        <a href="<?php echo esc_url( $preview_url ); ?>" class="riict-survey-btn riict-survey-btn-primary" style="margin-bottom:20px;"><?php esc_html_e( '👁️ Preview', 'riict-intranet' ); ?></a>
        
        <?php riict_survey_show_notice(); ?>
        
        <form method="post" id="riict-survey-builder-form">
            <input type="hidden" name="riict_survey_action" value="save_form">
            <input type="hidden" name="form_id" value="<?php echo esc_attr( $form_id ); ?>">
            <?php wp_nonce_field( 'riict_survey', 'riict_survey_nonce' ); ?>
            
            <div class="riict-survey-builder-section">
                <h3><?php esc_html_e( 'Form settings', 'riict-intranet' ); ?></h3>
                
                <div class="riict-survey-builder-field">
                    <label for="form_title"><?php esc_html_e( 'Title', 'riict-intranet' ); ?> <span class="riict-survey-required">*</span></label>
                    <input type="text" name="form_title" id="form_title" class="riict-survey-input" value="<?php echo esc_attr( $form['title'] ); ?>" required>
                </div>
                
                <div class="riict-survey-builder-field">
                    <label for="form_desc"><?php esc_html_e( 'Description', 'riict-intranet' ); ?></label>
                    <textarea name="form_desc" id="form_desc" rows="3" class="riict-survey-input"><?php echo esc_textarea( $form['description'] ?? '' ); ?></textarea>
                </div>
                
                <div class="riict-survey-builder-field">
                    <label for="form_folder"><?php esc_html_e( 'Department / folder', 'riict-intranet' ); ?> <span class="riict-survey-required">*</span></label>
                    <select name="form_folder" id="form_folder" class="riict-survey-input" required>
                        <option value="" disabled><?php esc_html_e( '— Please select —', 'riict-intranet' ); ?></option>
                        <?php foreach ( $abt as $key => $name ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $folder, $key ); ?>>
                        <?php echo esc_html( $name ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="riict-survey-builder-section">
                <h3><?php esc_html_e( 'Questions', 'riict-intranet' ); ?> <span id="field-count" class="riict-survey-count-badge">(<?php echo count( $form['fields'] ?? array() ); ?>)</span></h3>
                
                <div class="riict-survey-add-buttons">
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('text')"><?php esc_html_e( '➕ Text field', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('textarea')"><?php esc_html_e( '➕ Text area', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('number')"><?php esc_html_e( '➕ Number', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('email')"><?php esc_html_e( '➕ E-mail', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('date')"><?php esc_html_e( '➕ Date', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('select')"><?php esc_html_e( '➕ Dropdown', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('radio')"><?php esc_html_e( '➕ Single choice', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('checkbox')"><?php esc_html_e( '➕ Multiple choice', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('heading')"><?php esc_html_e( '➕ Heading', 'riict-intranet' ); ?></button>
                    <button type="button" class="riict-survey-btn riict-survey-btn-small" onclick="riictAddField('paragraph')"><?php esc_html_e( '➕ Info text', 'riict-intranet' ); ?></button>
                </div>
                
                <div id="fields-container" style="margin-top: 20px;">
                    <?php
                    if ( ! empty( $form['fields'] ) ) {
                        foreach ( $form['fields'] as $field ) {
                            riict_echo_html( riict_survey_render_field_editor( $field ) );
                        }
                    }
                    ?>
                </div>
                
                <input type="hidden" name="fields" id="fields-json" value="<?php echo esc_attr( wp_json_encode( $form['fields'] ?? array() ) ); ?>">
            </div>
            
            <div style="margin-top:20px;">
                <button type="submit" class="riict-survey-btn riict-survey-btn-primary"><?php esc_html_e( '💾 Save form', 'riict-intranet' ); ?></button>
                <a href="<?php echo esc_url( remove_query_arg( 'edit_survey' ) ); ?>" class="riict-survey-btn riict-survey-btn-secondary"><?php esc_html_e( 'Cancel', 'riict-intranet' ); ?></a>
            </div>
        </form>
    </div>
    
    <?php riict_survey_print_js(); ?>
    <?php
    
    return ob_get_clean();
}

/* ==================================================================
 * RENDER: FIELD EDITOR (Einzelnes Feld im Editor)
 * ================================================================== */

function riict_survey_render_field_editor( $field, $index = null ) {
    $field_types = riict_survey_field_types();
    $type_label = $field_types[ $field['type'] ] ?? $field['type'];
    
    $field_id = $field['id'] ?? uniqid( 'field_' );
    $is_heading = $field['type'] === 'heading' || $field['type'] === 'paragraph';
    
    ob_start();
    ?>
    <div class="riict-survey-builder-field-item" data-id="<?php echo esc_attr( $field_id ); ?>">
        <input type="hidden" class="riict-survey-builder-field-id" value="<?php echo esc_attr( $field_id ); ?>">
        
        <div class="riict-survey-builder-field-header">
            <span class="riict-survey-builder-field-type"><?php echo esc_html( $type_label ); ?></span>
            <span class="riict-survey-builder-field-label-preview"><?php echo esc_html( $field['label'] ?? __( 'New field', 'riict-intranet' ) ); ?></span>
            <button type="button" class="riict-survey-btn riict-survey-btn-small riict-survey-btn-danger" onclick="riictRemoveField(this)"><?php esc_html_e( '🗑️ Delete', 'riict-intranet' ); ?></button>
        </div>
        
        <div class="riict-survey-builder-field-body">
            <div class="riict-survey-builder-field-row">
                <label><?php esc_html_e( 'Type', 'riict-intranet' ); ?></label>
                <select class="riict-survey-builder-field-type-select">
                    <?php foreach ( $field_types as $type => $label ) : ?>
                        <option value="<?php echo esc_attr( $type ); ?>" <?php selected( $field['type'], $type ); ?>>
                            <?php echo esc_html( $label ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="riict-survey-builder-field-row">
                <label><?php esc_html_e( 'Question/text', 'riict-intranet' ); ?> <span class="riict-survey-required">*</span></label>
                <input type="text" class="riict-survey-builder-field-label" value="<?php echo esc_attr( $field['label'] ?? '' ); ?>" required>
            </div>
            
            <?php if ( ! $is_heading ) : ?>
                <div class="riict-survey-builder-field-row">
                    <label><?php esc_html_e( 'Help text', 'riict-intranet' ); ?></label>
                    <input type="text" class="riict-survey-builder-field-help" value="<?php echo esc_attr( $field['help'] ?? '' ); ?>">
                </div>
                
                <div class="riict-survey-builder-field-row">
                    <label><?php esc_html_e( 'Placeholder', 'riict-intranet' ); ?></label>
                    <input type="text" class="riict-survey-builder-field-placeholder" value="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>">
                </div>
                
                <div class="riict-survey-builder-field-row row-inline">
                    <label>
                        <input type="checkbox" class="riict-survey-builder-field-required" <?php checked( ! empty( $field['required'] ) ); ?>>
                        <?php esc_html_e( 'Required', 'riict-intranet' ); ?>
                    </label>
                </div>
            <?php endif; ?>
            
            <?php if ( in_array( $field['type'], array( 'select', 'radio', 'checkbox' ) ) ) : ?>
                <div class="riict-survey-builder-field-row full-width">
                    <label><?php esc_html_e( 'Options (one per line)', 'riict-intranet' ); ?></label>
                    <textarea class="riict-survey-builder-field-options" rows="3"><?php echo esc_textarea( implode( "\n", $field['options'] ?? array() ) ); ?></textarea>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    
    return ob_get_clean();
}

/* ==================================================================
 * BUILDER JAVASCRIPT
 * ================================================================== */

/**
 * Loads the form builder script (assets/js/survey-builder.js).
 */
function riict_survey_print_js() {
    riict_enqueue_script( 'riict-survey-builder' );
}

/* ==================================================================
 * KONSTANTEN & HELPER
 * ================================================================== */

function riict_survey_base() {
    // Nutze den globalen RIICT-Ordner. Abteilungen liegen direkt darin.
    return riict_folders_base();
}

function riict_survey_files_base() {
    $path = riict_folders_base() . '/survey-dateien';
    if ( ! file_exists( $path ) ) wp_mkdir_p( $path );
    return $path;
}

function riict_survey_field_types() {
    return array(
        'heading'   => __( 'Heading', 'riict-intranet' ),
        'paragraph' => __( 'Info text', 'riict-intranet' ),
        'text'      => __( 'Text field', 'riict-intranet' ),
        'textarea'  => __( 'Text area', 'riict-intranet' ),
        'number'    => __( 'Number', 'riict-intranet' ),
        'email'     => 'E-Mail',
        'date'      => __( 'Date', 'riict-intranet' ),
        'select'    => __( 'Dropdown', 'riict-intranet' ),
        'radio'     => __( 'Single choice', 'riict-intranet' ),
        'checkbox'  => __( 'Multiple choice', 'riict-intranet' ),
    );
}

function riict_survey_scanned_forms() {
    $base     = riict_survey_base();
    $forms    = array();
    $abt_list = riict_get_abteilungen();
    if ( ! is_dir( $base ) ) return $forms;

    // Nur die Abteilungsordner (Ebene 1) durchsuchen – nicht rekursiv,
    // sonst würden auch Papierkorb und alle Sicherungen gelesen.
    $files = array();
    foreach ( array_keys( $abt_list ) as $abt_key ) {
        foreach ( (array) glob( $base . '/' . $abt_key . '/*.json' ) as $f ) {
            if ( $f ) $files[] = new SplFileInfo( $f );
        }
    }

    foreach ( $files as $file ) {
        if ( $file->getExtension() !== 'json' ) continue;

        $rel  = substr( $file->getPathname(), strlen( $base ) + 1 );
        $slug = substr( $rel, 0, -5 );

        $data = json_decode( file_get_contents( $file->getPathname() ), true );
        if ( ! $data ) continue;

        $parts  = explode( '/', $slug );
        $folder = $parts[0];

        // Nur Formulare in Abteilungsordnern (keine JSON-Dateien aus
        // persönlichen oder gemeinsamen Ablagen)
        if ( count( $parts ) !== 2 || ! isset( $abt_list[ $folder ] ) ) {
            continue;
        }
        if ( ! riict_user_in_abteilung( $folder ) ) {
            continue;
        }

        $forms[ $slug ] = array(
            'title'   => $data['title'] ?? __( 'Untitled', 'riict-intranet' ),
            'desc'    => $data['description'] ?? '',
            'path'    => $slug,
            'folder'  => $folder,
            'fields'  => count( $data['fields'] ?? array() ),
            'created' => $data['created_at'] ?? '',
            'author'  => $data['created_by'] ?? 0,
        );
    }

    return $forms;
}

/**
 * Formular-Slug absichern.
 * Nutzt dieselbe Pfad-Bereinigung wie die Dateiablage, damit kein
 * Verzeichniswechsel (../) möglich ist.
 */
/**
 * Sanitizes the field list sent by the form builder.
 *
 * @param mixed $fields Decoded JSON.
 * @return array
 */
function riict_survey_sanitize_fields( $fields ) {
    $out = array();
    if ( ! is_array( $fields ) ) {
        return $out;
    }
    $types = array_keys( riict_survey_field_types() );
    foreach ( $fields as $f ) {
        if ( ! is_array( $f ) || empty( $f['type'] ) || ! in_array( $f['type'], $types, true ) ) {
            continue;
        }
        $options = array();
        if ( ! empty( $f['options'] ) && is_array( $f['options'] ) ) {
            foreach ( $f['options'] as $o ) {
                if ( is_scalar( $o ) && '' !== trim( (string) $o ) ) {
                    $options[] = sanitize_text_field( (string) $o );
                }
            }
        }
        $out[] = array(
            'id'          => sanitize_key( isset( $f['id'] ) ? (string) $f['id'] : '' ),
            'type'        => $f['type'],
            'label'       => 'paragraph' === $f['type'] ? sanitize_textarea_field( isset( $f['label'] ) ? (string) $f['label'] : '' ) : sanitize_text_field( isset( $f['label'] ) ? (string) $f['label'] : '' ),
            'help'        => sanitize_text_field( isset( $f['help'] ) ? (string) $f['help'] : '' ),
            'placeholder' => sanitize_text_field( isset( $f['placeholder'] ) ? (string) $f['placeholder'] : '' ),
            'required'    => ! empty( $f['required'] ),
            'options'     => $options,
        );
    }
    return $out;
}

function riict_survey_sanitize_slug( $slug ) {
    return riict_sanitize_folder_path( $slug );
}

function riict_survey_form_file( $slug ) {
    $safe = riict_survey_sanitize_slug( $slug );
    if ( $safe === '' || strpos( $safe, '/' ) === false ) return '';
    return riict_survey_base() . '/' . $safe . '.json';
}

function riict_survey_load_form( $slug ) {
    $file = riict_survey_form_file( $slug );
    if ( ! $file || ! file_exists( $file ) ) return false;
    return json_decode( file_get_contents( $file ), true );
}

function riict_survey_save_form( $slug, $data ) {
    $file = riict_survey_form_file( $slug );
    if ( ! $file ) return false;
    $dir = dirname( $file );
    if ( ! file_exists( $dir ) ) wp_mkdir_p( $dir );
    // Atomar schreiben (neue Datei + umbenennen). Die nächtlichen Sicherungen
    // nutzen Hardlinks – ein Überschreiben "an Ort und Stelle" würde sonst
    // auch die gesicherte Version verändern.
    $tmp = $file . '.tmp-' . wp_generate_password( 8, false );
    if ( ! riict_fs_put( $tmp, wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) ) {
        riict_fs_delete( $tmp );
        return false;
    }
    if ( ! riict_fs_move( $tmp, $file ) ) {
        riict_fs_delete( $tmp );
        return false;
    }
    return true;
}

function riict_survey_delete_form( $slug ) {
    $file = riict_survey_form_file( $slug );
    if ( $file && file_exists( $file ) ) riict_fs_delete( $file );
}

function riict_survey_count_responses( $slug ) {
    $ids = get_posts( array(
        'post_type'      => 'riict_response',
        'posts_per_page' => -1,
        'meta_key'       => '_riict_form_path', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
        'meta_value'     => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
        'fields'         => 'ids',
    ));
    return count( $ids );
}

function riict_survey_get_responses( $slug ) {
    return get_posts( array(
        'post_type'      => 'riict_response',
        'posts_per_page' => -1,
        'meta_key'       => '_riict_form_path', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
        'meta_value'     => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
        'orderby'        => 'date',
        'order'          => 'ASC',
    ));
}

function riict_survey_slugify( $title ) {
    return sanitize_title( $title ) . '-' . substr( md5( $title . time() ), 0, 6 );
}

/* ==================================================================
 * AKTIONEN VERARBEITEN
 * ================================================================== */

function riict_survey_handle_actions() {
    if ( ! isset( $_POST['riict_survey_action'] ) ) return;
    if ( ! is_user_logged_in() ) return;
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_survey_nonce'] ?? '' ) ), 'riict_survey' ) ) {
        wp_die( esc_html__( 'Security check failed.', 'riict-intranet' ) );
    }

    $action = sanitize_key( $_POST['riict_survey_action'] );
    $msg    = '';
    $slug   = '';

    /* --- SPEICHERN --- */
    if ( $action === 'save_form' ) {
        if ( ! riict_can_manage_surveys() ) {
            $msg = 'no_access';
        } else {
            $form_id  = sanitize_key( $_POST['form_id'] ?? '' );
            $title    = sanitize_text_field( wp_unslash( $_POST['form_title'] ?? '' ) );
            $desc     = sanitize_textarea_field( wp_unslash( $_POST['form_desc'] ?? '' ) );
            $abt_list = riict_get_abteilungen();
            $folder   = sanitize_key( $_POST['form_folder'] ?? '' );

            // JSON from the form builder; every field is sanitized in riict_survey_sanitize_fields().
            $fields_raw = isset( $_POST['fields'] ) ? riict_survey_sanitize_fields( json_decode( wp_unslash( $_POST['fields'] ), true ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

            // WICHTIG: ohne diese Prüfung wurde das Formular trotz
            // fehlender Abteilung im Wurzelverzeichnis abgelegt.
            if ( empty( $folder ) || ! isset( $abt_list[ $folder ] ) ) {
                $msg = 'no_folder';
            } elseif ( empty( $title ) ) {
                $msg = 'empty_title';
            } else {
                if ( empty( $form_id ) ) {
                    $form_id = riict_survey_slugify( $title );
                }

                $slug = $folder . '/' . $form_id;

                $data = array(
                    'title'       => $title,
                    'description' => $desc,
                    'created_by'  => get_current_user_id(),
                    'created_at'  => current_time( 'mysql' ),
                    'fields'      => is_array( $fields_raw ) ? $fields_raw : array(),
                );

                riict_survey_save_form( $slug, $data );
                $msg = 'form_saved';
            }
        }
    }

    /* --- LÖSCHEN --- */
    elseif ( $action === 'delete_form' ) {
        if ( ! riict_can_manage_surveys() ) {
            $msg = 'no_access';
        } else {
            $slug = riict_survey_sanitize_slug( sanitize_text_field( wp_unslash( $_POST['form_slug'] ?? '' ) ) );
            if ( $slug ) {
                riict_survey_delete_form( $slug );
                $responses = riict_survey_get_responses( $slug );
                foreach ( $responses as $r ) {
                    wp_delete_post( $r->ID, true );
                }
                $msg = 'form_deleted';
            }
        }
    }

    /* --- ABSENDEN --- */
    elseif ( $action === 'submit_response' ) {
        $slug = riict_survey_sanitize_slug( sanitize_text_field( wp_unslash( $_POST['form_slug'] ?? '' ) ) );
        $form = riict_survey_load_form( $slug );

        if ( ! $form ) {
            $msg = 'form_not_found';
        } elseif ( ! riict_user_in_abteilung( riict_folder_root_of( $slug ) ) ) {
            $msg = 'no_access';
        } else {
            $answers = array();

            foreach ( $form['fields'] as $f ) {
                $fid = $f['id'];
                $val = '';

                if ( $f['type'] === 'checkbox' ) {
                    $val = isset( $_POST[ $fid ] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST[ $fid ] ) ) : array();
                } else {
                    $val = sanitize_text_field( wp_unslash( $_POST[ $fid ] ?? '' ) );
                }

                if ( ! empty( $f['required'] ) && empty( $val ) && ! is_array( $val ) ) {
                    $msg = 'required_field';
                    break;
                }

                $answers[ $fid ] = array(
                    'label' => $f['label'],
                    'type'  => $f['type'],
                    'value' => $val,
                );
            }

            if ( empty( $msg ) ) {
                $post_id = wp_insert_post( array(
                    'post_title'  => ( __( 'Answer:', 'riict-intranet' ) . ' ' ) . $form['title'],
                    'post_type'  => 'riict_response',
                    'post_status'=> 'publish',
                    'post_author'=> get_current_user_id(),
                ));

                if ( $post_id ) {
                    update_post_meta( $post_id, '_riict_form_path', $slug );
                    update_post_meta( $post_id, '_riict_form_title', $form['title'] );
                    update_post_meta( $post_id, '_riict_answers', $answers );
                    $msg = 'response_saved';
                }
            }
        }
    }

    /* --- CSV EXPORT --- */
    elseif ( $action === 'export_csv' ) {
        if ( ! riict_can_view_survey_results() ) {
            $msg = 'no_access';
        } else {
            $slug = riict_survey_sanitize_slug( sanitize_text_field( wp_unslash( $_POST['form_slug'] ?? '' ) ) );
            riict_survey_export_csv( $slug );
            exit;
        }
    }

    /* Weiterleitung */
    if ( $msg ) {
        $params = array( 'smsg' => $msg );
        if ( ! empty( $slug ) && $action !== 'save_form' ) {
            $params['survey'] = $slug;
        }
        wp_safe_redirect( add_query_arg( $params, remove_query_arg( array( 'smsg', 'survey_action' ) ) ) );
        exit;
    }
}
add_action( 'template_redirect', 'riict_survey_handle_actions' );

/* ==================================================================
 * CSV EXPORT
 * ================================================================== */

function riict_survey_export_csv( $slug ) {
    $form      = riict_survey_load_form( $slug );
    $responses = riict_survey_get_responses( $slug );

    if ( ! $form ) {
        wp_die( esc_html__( 'Form not found.', 'riict-intranet' ) );
    }

    $filename = sanitize_file_name( $form['title'] ) . '.csv';

    if ( ob_get_level() ) {
        @ob_end_clean();
    }
    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

    $fp = fopen( 'php://output', 'w' );
    fprintf( $fp, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

    $header = array( __( 'No.', 'riict-intranet' ), __( 'Date', 'riict-intranet' ), __( 'User', 'riict-intranet' ) );
    foreach ( $form['fields'] as $f ) {
        if ( in_array( $f['type'], array( 'heading', 'paragraph' ) ) ) continue;
        $header[] = $f['label'];
    }
    fputcsv( $fp, $header, ';' );

    $i = 1;
    foreach ( $responses as $resp ) {
        $answers = get_post_meta( $resp->ID, '_riict_answers', true );
        $user   = get_userdata( $resp->post_author );
        $row    = array( $i++, $resp->post_date, $user ? $user->display_name : __( 'Deleted', 'riict-intranet' ) );

        foreach ( $form['fields'] as $f ) {
            if ( in_array( $f['type'], array( 'heading', 'paragraph' ) ) ) continue;

            $a = $answers[ $f['id'] ]['value'] ?? '';
            if ( is_array( $a ) ) {
                $a = implode( ', ', $a );
            }
            $row[] = $a;
        }
        fputcsv( $fp, $row, ';' );
    }

    fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes php://output of the CSV export.
    exit;
}

/* ==================================================================
 * NACHRICHTEN
 * ================================================================== */

function riict_survey_show_notice() {
    $msgs = array(
        'form_saved'     => array( 'success', __( 'Form saved.', 'riict-intranet' ) ),
        'form_deleted'   => array( 'success', __( 'Form deleted.', 'riict-intranet' ) ),
        'response_saved' => array( 'success', __( 'Answer saved.', 'riict-intranet' ) ),
        'no_access'    => array( 'error', __( 'No permission.', 'riict-intranet' ) ),
        'empty_title'  => array( 'error', __( 'Please enter a title.', 'riict-intranet' ) ),
        'required_field'=> array( 'error', __( 'Please fill in all required fields.', 'riict-intranet' ) ),
        'form_not_found'=> array( 'error', __( 'Form not found.', 'riict-intranet' ) ),
        'no_folder'      => array( 'error', __( 'Please select a department.', 'riict-intranet' ) ),
    );

    if ( ! riict_has_query( 'smsg' ) ) return;
    if ( ! isset( $msgs[ riict_query_key( 'smsg' ) ] ) ) return;

    $m = $msgs[ riict_query_key( 'smsg' ) ];
    $class = $m[0] === 'success' ? 'riict-admin-success' : 'riict-admin-error';
    echo '<div class="riict-admin-notice ' . esc_attr( $class ) . '">' . esc_html( $m[1] ) . '</div>';
}

/* ==================================================================
 * SHORTCODE: LISTE
 * ================================================================== */

function riict_survey_list_shortcode() {
    if ( ! is_user_logged_in() ) return '';

    $fill_slug = riict_has_query( 'survey' ) ? riict_query_text( 'survey' ) : '';

    if ( $fill_slug && ! riict_has_query( 'results' ) ) {
        return riict_survey_render_fill( $fill_slug );
    }

    ob_start();
    riict_echo_html( riict_render_user_bar() );
    echo '<div class="riict-survey-container">';

    riict_survey_show_notice();

    $forms      = riict_survey_scanned_forms();
    $builder_url = riict_survey_page_url(); // Diese Funktion stammt aus settings.php

    ?>
    <h2 class="riict-survey-heading"><?php esc_html_e( '📋 Forms', 'riict-intranet' ); ?></h2>
    <p class="riict-survey-desc"><?php esc_html_e( 'Forms available to fill in.', 'riict-intranet' ); ?></p>

    <?php if ( empty( $forms ) ) : ?>
        <div class="riict-folders-empty"><?php esc_html_e( 'No forms yet.', 'riict-intranet' ); ?></div>
    <?php else : ?>
        <div class="riict-survey-list">
            <?php foreach ( $forms as $slug => $f ) :
                $count     = riict_survey_count_responses( $slug );
                $fill_url = add_query_arg( 'survey', $slug, remove_query_arg( array( 'survey', 'smsg', 'results', 'new_survey', 'edit_survey' ) ) );
                $share_url = add_query_arg( 'survey', $slug, home_url( '/' ) );
            ?>
                <div class="riict-survey-card">
                    <div class="riict-survey-card-icon">📋</div>
                    <div class="riict-survey-card-info">
                        <div class="riict-survey-card-title"><?php echo esc_html( $f['title'] ); ?></div>
                        <div class="riict-survey-card-meta">
                            <?php echo intval( $f['fields'] ); ?> <?php esc_html_e( 'questions ·', 'riict-intranet' ); ?>
                            <?php echo intval( $count ); ?> <?php esc_html_e( 'Answers', 'riict-intranet' ); ?>
                        </div>
                        <?php if ( $f['desc'] ) : ?>
                            <div class="riict-survey-card-desc"><?php echo esc_html( $f['desc'] ); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="riict-survey-card-actions">
                        <a href="<?php echo esc_url( $fill_url ); ?>" class="riict-survey-btn riict-survey-btn-fill"><?php esc_html_e( '✏️ Fill in', 'riict-intranet' ); ?></a>
                        <?php if ( riict_can_view_survey_results() ) : ?>
                            <a href="<?php echo esc_url( add_query_arg( array( 'survey' => $slug, 'results' => '1' ), remove_query_arg( array( 'survey', 'smsg', 'new_survey', 'edit_survey' ) ) ) ); ?>" class="riict-survey-btn riict-survey-btn-results"><?php esc_html_e( '📊 Results', 'riict-intranet' ); ?></a>
                            <button type="button" class="riict-survey-btn riict-survey-btn-copy" onclick="riictCopyLink(this, '<?php echo esc_url( $share_url ); ?>')" title="<?php esc_attr_e( 'Copy link', 'riict-intranet' ); ?>"><?php esc_html_e( '🔗 Share', 'riict-intranet' ); ?></button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ( riict_can_manage_surveys() && $builder_url ) : ?>
        <div style="margin-top:20px;">
            <a href="<?php echo esc_url( $builder_url ); ?>" class="riict-survey-btn riict-survey-btn-create"><?php esc_html_e( '➕ Create new form', 'riict-intranet' ); ?></a>
        </div>
    <?php endif; ?>

    </div>

    <?php riict_enqueue_script( 'riict-survey-list' ); ?>
    <?php
    return ob_get_clean();
}
add_shortcode( 'riict_survey_list', 'riict_survey_list_shortcode' );

/* ==================================================================
 * SHORTCODE: FILL
 * ================================================================== */

function riict_survey_fill_shortcode( $atts ) {
    if ( ! is_user_logged_in() ) return '';

    $slug = riict_has_query( 'survey' ) ? riict_query_text( 'survey' ) : ( $atts['id'] ?? '' );
    if ( empty( $slug ) ) return '';

    return riict_survey_render_fill( $slug );
}
add_shortcode( 'riict_survey_fill', 'riict_survey_fill_shortcode' );

/* ==================================================================
 * RENDER: FILL FORMULAR (Mit Vorschau-Modus)
 * ================================================================== */

function riict_survey_render_fill( $slug, $is_preview = false ) {
    $form = riict_survey_load_form( $slug );
    if ( ! $form ) {
        return ( '<p>' . esc_html__( 'This form does not exist or has been deleted.', 'riict-intranet' ) . '</p>' );
    }

    // Berechtigung prüfen (nur wenn es keine Admin-Vorschau ist)
    $parts  = explode( '/', $slug );
    $folder = $parts[0];
    if ( ! riict_user_in_abteilung( $folder ) ) {
        return ( '<p>' . esc_html__( 'No permission for this form.', 'riict-intranet' ) . '</p>' );
    }

    ob_start();
    
    // In der Vorschau zeigen wir die User-Bar nicht an
    if ( ! $is_preview ) {
        riict_echo_html( riict_render_user_bar() );
    }
    
    echo '<div class="riict-survey-container">';

    // Formular-Titel immer anzeigen!
    echo '<h2 class="riict-survey-heading">' . esc_html( $form['title'] ) . '</h2>';

    if ( ! $is_preview ) {
        riict_survey_show_notice();
    } else {
        echo ( '<div class="riict-admin-notice riict-admin-success" style="background:#e0f2fe; color:#0369a1; border-color:#bae6fd;">' . esc_html__( '👁️ Preview mode: you are viewing the form. Input is disabled.', 'riict-intranet' ) . '</div>' );
    }

    // Nur ein Formular generieren, wenn es KEINE Vorschau ist
    if ( ! $is_preview ) {
        echo '<form method="post" action="">';
        wp_nonce_field( 'riict_survey', 'riict_survey_nonce' );
        echo '<input type="hidden" name="riict_survey_action" value="submit_response">';
        echo '<input type="hidden" name="form_slug" value="' . esc_attr( $slug ) . '">';
    }

    if ( ! empty( $form['description'] ) ) {
        echo '<div class="riict-survey-intro">' . nl2br( esc_html( $form['description'] ) ) . '</div>';
    }

    foreach ( $form['fields'] as $f ) {
        $fid = $f['id'];
        $req = ! empty( $f['required'] ) ? ' required' : '';
        $dis = $is_preview ? ' disabled' : ''; // Felder in Vorschau deaktivieren

        if ( $f['type'] === 'heading' ) {
            echo '<h2 class="riict-survey-fill-heading">' . esc_html( $f['label'] ) . '</h2>';
            continue;
        }

        if ( $f['type'] === 'paragraph' ) {
            echo '<p class="riict-survey-field-paragraph">' . nl2br( esc_html( $f['label'] ) ) . '</p>';
            continue;
        }

        $label_html = esc_html( $f['label'] );
        if ( $req ) {
            $label_html .= ' <span class="riict-survey-required">*</span>';
        }
        $help_html = '';
        if ( ! empty( $f['help'] ) ) {
            $help_html = '<small class="riict-survey-help">' . esc_html( $f['help'] ) . '</small>';
        }

        echo '<div class="riict-survey-fill-field">';
        echo '<label for="' . esc_attr( $fid ) . '">' . wp_kses_post( $label_html ) . '</label>';
        echo wp_kses_post( $help_html );

        if ( $f['type'] === 'text' ) {
            echo '<input type="text" name="' . esc_attr( $fid ) . '" id="' . esc_attr( $fid ) . '" placeholder="' . esc_attr( $f['placeholder'] ?? '' ) . '" class="riict-survey-input"' . esc_attr( $req . $dis ) . '>';
        }
        elseif ( $f['type'] === 'textarea' ) {
            echo '<textarea name="' . esc_attr( $fid ) . '" id="' . esc_attr( $fid ) . '" rows="4" placeholder="' . esc_attr( $f['placeholder'] ?? '' ) . '" class="riict-survey-input"' . esc_attr( $req . $dis ) . '></textarea>';
        }
        elseif ( $f['type'] === 'number' ) {
            echo '<input type="number" name="' . esc_attr( $fid ) . '" id="' . esc_attr( $fid ) . '" class="riict-survey-input"' . esc_attr( $req . $dis ) . '>';
        }
        elseif ( $f['type'] === 'email' ) {
            echo '<input type="email" name="' . esc_attr( $fid ) . '" id="' . esc_attr( $fid ) . '" class="riict-survey-input"' . esc_attr( $req . $dis ) . '>';
        }
        elseif ( $f['type'] === 'date' ) {
            echo '<input type="date" name="' . esc_attr( $fid ) . '" id="' . esc_attr( $fid ) . '" class="riict-survey-input"' . esc_attr( $req . $dis ) . '>';
        }
        elseif ( $f['type'] === 'select' ) {
            echo '<select name="' . esc_attr( $fid ) . '" id="' . esc_attr( $fid ) . '" class="riict-survey-input"' . esc_attr( $req . $dis ) . '>';
            echo ( '<option value="">' . esc_html__( '— Please select —', 'riict-intranet' ) . '</option>' );
            if ( ! empty( $f['options'] ) ) {
                foreach ( $f['options'] as $opt ) {
                    echo '<option value="' . esc_attr( $opt ) . '">' . esc_html( $opt ) . '</option>';
                }
            }
            echo '</select>';
        }
        elseif ( $f['type'] === 'radio' ) {
            if ( ! empty( $f['options'] ) ) {
                foreach ( $f['options'] as $opt ) {
                    echo '<label class="riict-survey-radio">';
                    echo '<input type="radio" name="' . esc_attr( $fid ) . '" value="' . esc_attr( $opt ) . '"' . esc_attr( $req . $dis ) . '>';
                    echo esc_html( $opt );
                    echo '</label>';
                }
            }
        }
        elseif ( $f['type'] === 'checkbox' ) {
            if ( ! empty( $f['options'] ) ) {
                foreach ( $f['options'] as $opt ) {
                    echo '<label class="riict-survey-checkbox">';
                    echo '<input type="checkbox" name="' . esc_attr( $fid ) . '[]" value="' . esc_attr( $opt ) . '"' . esc_attr( $dis ) . '>';
                    echo esc_html( $opt );
                    echo '</label>';
                }
            }
        }

        echo '</div>';
    }

    echo '<div style="margin-top:20px;">';
    if ( $is_preview ) {
        // Vorschau: Button führt zurück in den Editor
        $edit_url = add_query_arg( 'edit_survey', $slug, remove_query_arg( 'preview_survey' ) );
        echo '<a href="' . esc_url( $edit_url ) . ( '" class="riict-survey-btn riict-survey-btn-primary">' . esc_html__( '← Back to editing', 'riict-intranet' ) . '</a>' );
    } else {
        // Echtbetrieb: Absenden und Übersicht
        echo ( '<button type="submit" class="riict-survey-btn riict-survey-btn-primary">' . esc_html__( '📤 Submit', 'riict-intranet' ) . '</button>' );
        echo '<div style="margin-top:15px;">';
        echo '<a href="' . esc_url( remove_query_arg( 'survey' ) ) . ( '" class="riict-survey-btn riict-survey-btn-secondary">' . esc_html__( '← Back to overview', 'riict-intranet' ) . '</a>' );
        echo '</div>';
    }
    echo '</div>';

    if ( ! $is_preview ) {
        echo '</form>';
    }

    echo '</div>';

    return ob_get_clean();
}

/* ==================================================================
 * ERGEBNISSE / REPORT
 * ================================================================== */

function riict_survey_results_shortcode() {
    if ( ! riict_can_view_survey_results() ) return '';

    $slug = riict_has_query( 'survey' ) ? riict_query_text( 'survey' ) : '';
    if ( empty( $slug ) ) return ( '<p>' . esc_html__( 'No form specified.', 'riict-intranet' ) . '</p>' );

    $form      = riict_survey_load_form( $slug );
    $responses = riict_survey_get_responses( $slug );

    if ( ! $form ) {
        return ( '<p>' . esc_html__( 'Form not found.', 'riict-intranet' ) . '</p>' );
    }

    ob_start();
    riict_echo_html( riict_render_user_bar() );
    echo '<div class="riict-survey-container">';
    riict_survey_show_notice();

    echo ( '<h2 class="riict-survey-heading">' . esc_html__( '📊 Results:', 'riict-intranet' ) . ' ' ) . esc_html( $form['title'] ) . '</h2>';
    echo '<p class="riict-survey-desc">' . intval( count( $responses ) ) . ( ' ' . esc_html__( 'Answers', 'riict-intranet' ) . '</p>' );

    echo '<form method="post" style="margin-bottom:25px; display:inline;">';
    echo '<input type="hidden" name="riict_survey_action" value="export_csv">';
    echo '<input type="hidden" name="form_slug" value="' . esc_attr( $slug ) . '">';
    wp_nonce_field( 'riict_survey', 'riict_survey_nonce' );
    echo ( '<button type="submit" class="riict-survey-btn">' . esc_html__( '📥 Export as CSV', 'riict-intranet' ) . '</button>' );
    echo '</form>';

    echo ( '<h3>' . esc_html__( 'Individual answers', 'riict-intranet' ) . '</h3>' );

    if ( empty( $responses ) ) {
        echo ( '<div class="riict-folders-empty">' . esc_html__( 'No answers yet.', 'riict-intranet' ) . '</div>' );
    } else {
        foreach ( $responses as $resp ) {
            $answers = get_post_meta( $resp->ID, '_riict_answers', true );
            $user   = get_userdata( $resp->post_author );

            echo '<div class="riict-survey-response">';
            echo '<div class="riict-survey-response-header">';
            echo '<strong>' . ( $user ? esc_html( $user->display_name ) : esc_html__( 'Deleted', 'riict-intranet' ) ) . '</strong>';
            echo '<span>' . esc_html( $resp->post_date ) . '</span>';
            echo '</div>';

            foreach ( $form['fields'] as $f ) {
                if ( in_array( $f['type'], array( 'heading', 'paragraph' ) ) ) continue;

                $a = $answers[ $f['id'] ]['value'] ?? '';
                if ( is_array( $a ) ) {
                    $a = implode( ', ', $a );
                }
                echo '<div class="riict-survey-response-row">';
                echo '<span class="riict-survey-response-label">' . esc_html( $f['label'] ) . '</span>';
                echo '<span class="riict-survey-response-value">' . esc_html( '' !== (string) $a ? $a : '—' ) . '</span>';
                echo '</div>';
            }

            echo '</div>';
        }
    }

    echo '</div>';
    return ob_get_clean();
}
add_shortcode( 'riict_survey_results', 'riict_survey_results_shortcode' );

/* ==================================================================
 * ADMIN-TAB: UMFRAGEN / FORMULARE
 * Wird vom Frontend-Admin-Panel ([riict_admin] → Tab "Umfragen")
 * aufgerufen. Fehlte bisher komplett und führte dort zu einem
 * Fatal Error.
 * ================================================================== */

function riict_survey_admin_tab() {
    $forms       = riict_survey_scanned_forms();
    $builder_url = riict_survey_page_url();
    $abteilungen = riict_get_abteilungen();
    ?>
    <h2 class="riict-admin-heading"><?php esc_html_e( 'Forms & surveys', 'riict-intranet' ); ?></h2>
    <p class="riict-admin-desc">
        <?php echo wp_kses_post( __( 'Forms are saved as JSON files in the folder of the file store (<code>/wp-content/uploads/riict/{folder}/{form}.json</code>) and appear automatically on the page of the department.', 'riict-intranet' ) ); ?>
    </p>

    <?php if ( $builder_url ) : ?>
        <p>
            <a href="<?php echo esc_url( $builder_url ); ?>" class="riict-admin-btn riict-admin-btn-primary"><?php esc_html_e( '➕ Open form editor', 'riict-intranet' ); ?></a>
        </p>
    <?php else : ?>
        <div class="riict-admin-notice riict-admin-error">
            <?php echo wp_kses_post( __( 'No forms page has been assigned yet. Please select a page with <code>[riict_survey_list]</code> or <code>[riict_survey_builder]</code> in the “Settings” tab.', 'riict-intranet' ) ); ?>
        </div>
    <?php endif; ?>

    <?php if ( empty( $forms ) ) : ?>
        <div class="riict-admin-empty"><?php esc_html_e( 'No forms yet.', 'riict-intranet' ); ?></div>
    <?php else : ?>
        <table class="riict-admin-table">
            <thead>
                <tr><th><?php esc_html_e( 'Form', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Folder', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Questions', 'riict-intranet' ); ?></th><th><?php esc_html_e( 'Answers', 'riict-intranet' ); ?></th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ( $forms as $slug => $f ) :
                $folder   = $f['folder'] ?? '';
                $abt_name = $abteilungen[ $folder ] ?? $folder;
                $count    = riict_survey_count_responses( $slug );
                $abt_url  = ( $folder && function_exists( 'riict_abt_page_url' ) ) ? riict_abt_page_url( $folder ) : '';
            ?>
                <tr>
                    <td>
                        <strong><?php echo esc_html( $f['title'] ); ?></strong><br>
                        <small><code><?php echo esc_html( $slug ); ?></code></small>
                    </td>
                    <td>
                        <?php if ( $abt_url ) : ?>
                            <a href="<?php echo esc_url( $abt_url ); ?>" target="_blank"><?php echo esc_html( $abt_name ); ?></a>
                        <?php else : ?>
                            <?php echo esc_html( $abt_name ); ?>
                        <?php endif; ?>
                    </td>
                    <td><?php echo intval( $f['fields'] ); ?></td>
                    <td><?php echo intval( $count ); ?></td>
                    <td>
                        <?php if ( $builder_url ) : ?>
                            <a class="riict-admin-btn riict-admin-btn-small"
                               href="<?php echo esc_url( add_query_arg( 'edit_survey', $slug, $builder_url ) ); ?>"><?php esc_html_e( '✏️ Edit', 'riict-intranet' ); ?></a>
                            <a class="riict-admin-btn riict-admin-btn-small"
                               href="<?php echo esc_url( add_query_arg( array( 'survey' => $slug, 'results' => '1' ), $builder_url ) ); ?>"><?php esc_html_e( '📊 Results', 'riict-intranet' ); ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <?php
}
