<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * META-BOX: ZUGEHÖRIGE DATEI (nur Dokumente)
 * ================================================================== */

function riict_doc_file_meta_box() {
    add_meta_box(
        'riict_doc_file_url',
        __( 'Attached file', 'riict-intranet' ),
        'riict_doc_file_callback',
        'riict_document',
        'side',
        'high'
    );
}
add_action( 'add_meta_boxes', 'riict_doc_file_meta_box' );

function riict_doc_file_callback( $post ) {
    wp_nonce_field( 'riict_save_doc_file', 'riict_doc_file_nonce' );
    $value = get_post_meta( $post->ID, '_riict_doc_file_url', true );

    echo '<input type="text" id="riict_doc_file_url" name="riict_doc_file_url" value="' . esc_attr( $value ) . '" style="width:100%; margin-bottom:10px;" placeholder="' . esc_attr__( 'No file selected', 'riict-intranet' ) . '" />';
    echo ( '<button type="button" class="button button-primary" id="upload_riict_doc_button">' . esc_html__( 'Choose file from media library', 'riict-intranet' ) . '</button>' );
    ?>
    <?php riict_enqueue_script( 'riict-admin-doc-file' ); ?>
    <?php
}

function riict_save_doc_file( $post_id ) {
    if ( ! isset( $_POST['riict_doc_file_nonce'] ) ) {
        return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_doc_file_nonce'] ) ), 'riict_save_doc_file' ) ) {
        return;
    }
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }
    if ( isset( $_POST['riict_doc_file_url'] ) ) {
        update_post_meta( $post_id, '_riict_doc_file_url', esc_url_raw( wp_unslash( $_POST['riict_doc_file_url'] ) ) );
    }
}
add_action( 'save_post_riict_document', 'riict_save_doc_file' );


/* ==================================================================
 * META-BOX: EINORDNUNG (Art & Abteilung & Zugriff)
 * ================================================================== */

function riict_einordnung_meta_box() {
    add_meta_box(
        'riict_einordnung',
        __( 'Classification (type & department)', 'riict-intranet' ),
        'riict_einordnung_callback',
        array( 'riict_document', 'riict_news' ),
        'side',
        'default'
    );
}
add_action( 'add_meta_boxes', 'riict_einordnung_meta_box' );

function riict_einordnung_callback( $post ) {
    wp_nonce_field( 'riict_save_einordnung', 'riict_einordnung_nonce' );

    $art     = get_post_meta( $post->ID, '_riict_art', true );
    $abt     = get_post_meta( $post->ID, '_riict_abteilung', true );
    $zugriff = get_post_meta( $post->ID, '_riict_zugriff', true ) ?: 'alle';
    $arten   = riict_get_arten();
    $abteilungen = riict_get_abteilungen();
    ?>
    <p>
        <label for="riict_be_art"><strong><?php esc_html_e( 'Type', 'riict-intranet' ); ?></strong></label><br>
        <select name="riict_be_art" id="riict_be_art" style="width:100%;">
            <option value=""><?php esc_html_e( '-- None --', 'riict-intranet' ); ?></option>
            <?php foreach ( $arten as $key => $name ) : ?>
                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $art, $key ); ?>>
                    <?php echo esc_html( $name ); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>

    <p>
        <label for="riict_be_abt"><strong><?php esc_html_e( 'Department', 'riict-intranet' ); ?></strong></label><br>
        <select name="riict_be_abt" id="riict_be_abt" style="width:100%;">
            <option value=""><?php esc_html_e( '-- None --', 'riict-intranet' ); ?></option>
            <?php foreach ( $abteilungen as $key => $name ) : ?>
                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $abt, $key ); ?>>
                    <?php echo esc_html( $name ); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>

    <p><label for="riict_be_zugriff"><strong><?php esc_html_e( 'Visibility', 'riict-intranet' ); ?></strong></label><br>
    <select name="riict_be_zugriff" id="riict_be_zugriff" style="width:100%;">
        <option value="oeffentlich" <?php selected( $zugriff, 'oeffentlich' ); ?>><?php esc_html_e( '🌐 Public (visible to everyone)', 'riict-intranet' ); ?></option>
        <option value="alle" <?php selected( $zugriff, 'alle' ); ?>><?php esc_html_e( '👥 All employees', 'riict-intranet' ); ?></option>
        <option value="abteilung" <?php selected( $zugriff, 'abteilung' ); ?>><?php esc_html_e( '🏢 Only members of the selected department', 'riict-intranet' ); ?></option>
        <option value="privat" <?php selected( $zugriff, 'privat' ); ?>><?php esc_html_e( '🔒 Private (only visible to me)', 'riict-intranet' ); ?></option>
    </select></p>
    <?php
}

function riict_save_einordnung( $post_id ) {
    if ( ! isset( $_POST['riict_einordnung_nonce'] ) ) {
        return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['riict_einordnung_nonce'] ) ), 'riict_save_einordnung' ) ) {
        return;
    }
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    // Art validieren
    $arten = riict_get_arten();
    $art = '';
    if ( isset( $_POST['riict_be_art'] ) ) {
        $key = sanitize_key( wp_unslash( $_POST['riict_be_art'] ) );
        if ( isset( $arten[ $key ] ) ) {
            $art = $key;
        }
    }

    // Abteilung validieren
    $abteilungen = riict_get_abteilungen();
    $abt = '';
    if ( isset( $_POST['riict_be_abt'] ) ) {
        $key = sanitize_key( wp_unslash( $_POST['riict_be_abt'] ) );
        if ( isset( $abteilungen[ $key ] ) ) {
            $abt = $key;
        }
    }

    // Zugriff: "abteilung" nur wenn auch eine Abteilung gewählt
     $allowed_zugriff = array( 'oeffentlich', 'alle', 'abteilung', 'privat' );
    $zugriff_raw = isset( $_POST['riict_be_zugriff'] ) ? sanitize_key( wp_unslash( $_POST['riict_be_zugriff'] ) ) : '';
    $zugriff = in_array( $zugriff_raw, $allowed_zugriff, true ) ? $zugriff_raw : 'alle';

    // "abteilung" nur wenn auch eine Abteilung gewählt
    if ( $zugriff === 'abteilung' && ! $abt ) {
    $zugriff = 'alle';
    }

    update_post_meta( $post_id, '_riict_art', $art );
    update_post_meta( $post_id, '_riict_abteilung', $abt );
    update_post_meta( $post_id, '_riict_zugriff', $zugriff );
}
add_action( 'save_post_riict_document', 'riict_save_einordnung' );
add_action( 'save_post_riict_news', 'riict_save_einordnung' );