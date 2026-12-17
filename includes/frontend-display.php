<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ==================================================================
 * SHORTCODE: [intranet_dokumente]
 * ================================================================== */

function riict_show_documents_shortcode( $atts ) {
    $atts = shortcode_atts( array(
        'category'  => '',
        'kategorie' => '',
        'typ'       => '',
        'art'       => '',
        'abt'       => '',
    ), $atts, 'intranet_dokumente' );

    $abteilungen = riict_get_abteilungen();
    $arten       = riict_get_arten();
    $form_url    = riict_form_url();

    // Login-Schutz einrichten (?riict_2fa=setup auf der Dashboard-Seite)
    if ( function_exists( 'riict_2fa_setup_card' ) ) {
        $card_2fa = riict_2fa_setup_card();
        if ( '' !== $card_2fa ) {
            return $card_2fa;
        }
    }

    // GET-Parameter überschreiben Shortcode-Attribute
    $typ = riict_has_query( 'typ' ) ? riict_query_key( 'typ' ) : sanitize_key( $atts['typ'] );
    $art = riict_has_query( 'art' ) ? riict_query_key( 'art' ) : sanitize_key( $atts['art'] );
    $abt = riict_has_query( 'abt' ) ? riict_query_key( 'abt' ) : sanitize_key( $atts['abt'] );

    // Query aufbauen
    $args = array(
        'post_type'      => array( 'riict_document', 'riict_news' ),
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    );

    if ( in_array( $typ, array( 'riict_document', 'riict_news' ), true ) ) {
        $args['post_type'] = $typ;
    }

    $meta_query = array();
    if ( $art && isset( $arten[ $art ] ) ) {
        $meta_query[] = array( 'key' => '_riict_art', 'value' => $art );
    }
    if ( $abt && isset( $abteilungen[ $abt ] ) ) {
        $meta_query[] = array( 'key' => '_riict_abteilung', 'value' => $abt );
    }
    if ( ! empty( $meta_query ) ) {
        $meta_query['relation'] = 'AND';
        $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- filter of the dashboard.
    }

    // Kategorie-Filter
    $cat_slug = ! empty( $atts['kategorie'] ) ? $atts['kategorie'] : $atts['category'];
    if ( ! empty( $cat_slug ) ) {
        $args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- filter of the dashboard.
            array(
                'taxonomy' => 'riict_doc_cat',
                'field'    => 'slug',
                'terms'    => sanitize_title( $cat_slug ),
            ),
        );
    }

    $query = new WP_Query( $args );

    ob_start();


    echo '<div class="riict-intranet-container">';

    // Erfolgsmeldung
    if ( riict_has_query( 'riict_saved' ) ) {
        echo ( '<div class="riict-notice-success">' . esc_html__( '✅ Your post has been saved.', 'riict-intranet' ) . '</div>' );
    }


   // Buttons: Erstellen + Formular
    $survey_url = riict_survey_page_url();
        echo '<div class="riict-dashboard-buttons">';
    if ( $form_url ) {
        $new_url = ( $art && isset( $arten[ $art ] ) ) ? add_query_arg( 'riict_art', $art, $form_url ) : $form_url;
        echo '<a href="' . esc_url( $new_url ) . ( '" class="riict-new-post-btn">' . esc_html__( '+ Create new post / document', 'riict-intranet' ) . '</a>' );
    }
    if ( $survey_url ) {
        echo '<a href="' . esc_url( $survey_url ) . ( '" class="riict-new-post-btn riict-new-form-btn">' . esc_html__( '+ Create new form', 'riict-intranet' ) . '</a>' );
    }
    if ( $form_url && function_exists( 'riict_can_manage_templates' ) && riict_can_manage_templates() ) {
        echo '<a href="' . esc_url( riict_templates_page_url( array( 'riict_tpl_edit' => 'new' ) ) ) . '" class="riict-new-post-btn riict-new-tpl-btn">' . esc_html__( '+ Create new template', 'riict-intranet' ) . '</a>';
    }
    echo '</div>';

    // Link zur Verwaltung (nur Admins)
    if ( current_user_can( 'manage_options' ) ) {
        $settings  = riict_get_settings();
        $admin_url = ! empty( $settings['admin_page'] ) ? get_permalink( $settings['admin_page'] ) : '';
        if ( $admin_url && ! is_wp_error( $admin_url ) ) {
            echo '<a href="' . esc_url( $admin_url ) . ( '" class="riict-admin-link" title="Verwaltung">' . esc_html__( '⚙️ Administration', 'riict-intranet' ) . '</a>' );
        }
    }
    // Vorlagen dieser Art (auf der Seite einer Art)
    if ( $art && isset( $arten[ $art ] ) && $form_url && function_exists( 'riict_get_templates' ) ) {
        $art_templates = riict_get_templates( true, $art );
        if ( $art_templates ) {
            echo '<div class="riict-art-templates"><div class="riict-art-templates-title">' . esc_html__( '📑 Templates', 'riict-intranet' ) . '</div>';
            foreach ( $art_templates as $tpl ) {
                $use = add_query_arg( array( 'riict_tpl' => $tpl->ID, 'riict_art' => $art ), $form_url );
                echo '<a class="riict-doc-download-btn" href="' . esc_url( $use ) . '">' . esc_html( $tpl->post_title ) . '</a> ';
            }
            echo '</div>';
        }
    }

    // Beiträge anzeigen
    if ( $query->have_posts() ) {
        echo '<div class="riict-doc-grid">';

        while ( $query->have_posts() ) {
            $query->the_post();
            $post_id = get_the_ID();

            // Zugriff prüfen
            if ( ! riict_user_can_view( $post_id ) ) {
                continue;
            }

            $post_type  = get_post_type();
            $file_url   = ( $post_type === 'riict_document' ) ? get_post_meta( $post_id, '_riict_doc_file_url', true ) : '';
            $tax        = ( $post_type === 'riict_document' ) ? 'riict_doc_cat' : 'riict_news_cat';
            $categories = get_the_terms( $post_id, $tax );
            $art_key    = get_post_meta( $post_id, '_riict_art', true );
            $abt_key    = get_post_meta( $post_id, '_riict_abteilung', true );
            $zugriff    = get_post_meta( $post_id, '_riict_zugriff', true ) ?: 'alle';
            $restricted = $zugriff === 'abteilung';
            $author_name = get_the_author_meta( 'display_name' );
            $date       = get_the_date( 'd.m.Y' );
            $is_author  = riict_can_edit_intranet_post( $post_id );

            // Icon bestimmen
            $icon = '📰';
            if ( $post_type === 'riict_document' ) {
                $icon = '📄';
                if ( $file_url ) {
                    $ext = strtolower( pathinfo( wp_parse_url( $file_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
                    if ( $ext === 'pdf' ) $icon = '📕';
                    if ( in_array( $ext, array( 'doc', 'docx' ) ) ) $icon = '📘';
                    if ( in_array( $ext, array( 'xls', 'xlsx' ) ) ) $icon = '📗';
                }
            }

            echo '<div class="riict-doc-card">';
            echo '<div>';

            // Icon
            echo '<div class="riict-doc-icon">' . esc_html( $icon ) . '</div>';

            // Tags
            if ( $categories && ! is_wp_error( $categories ) ) {
                foreach ( $categories as $cat ) {
                    echo '<span class="riict-doc-category">' . esc_html( $cat->name ) . '</span> ';
                }
            }
            if ( $art_key && isset( $arten[ $art_key ] ) ) {
                echo '<span class="riict-doc-art">' . esc_html( $arten[ $art_key ] ) . '</span> ';
            }
            // Sichtbarkeit-Icon
            if ( $zugriff === 'oeffentlich' ) {
            echo '<span class="riict-doc-visibility riict-doc-vis-public" title="' . esc_attr__( 'Public', 'riict-intranet' ) . '">🌐</span>';
                } elseif ( $zugriff === 'privat' ) {
            echo '<span class="riict-doc-visibility riict-doc-vis-private" title="' . esc_attr__( 'Private – only visible to you', 'riict-intranet' ) . '">🔒</span>';
                } elseif ( $restricted ) {
            echo '<span class="riict-doc-visibility riict-doc-vis-abt" title="' . esc_attr__( 'Only visible to this department', 'riict-intranet' ) . '">🏢</span>';
            }
            if ( $restricted ) {
                echo '<span class="riict-doc-abt" title="' . esc_attr__( 'Only visible to this department', 'riict-intranet' ) . '">🔒</span>';
            }

            // Titel
            echo '<h3 class="riict-doc-title"><a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a></h3>';

            // Auszug
            if ( has_excerpt() ) {
                echo '<p class="riict-doc-excerpt">' . wp_kses_post( get_the_excerpt() ) . '</p>';
            } else {
                echo '<p class="riict-doc-excerpt">' . esc_html( riict_content_excerpt( get_post_field( 'post_content', $post_id ), 20, '...' ) ) . '</p>';
            }

            echo '</div>';

            // Meta
            echo ( '<div class="riict-doc-meta">' . esc_html__( 'Created by', 'riict-intranet' ) . ' ' ) . esc_html( $author_name ) . ' am ' . esc_html( $date ) . '</div>';

            // Buttons
            echo '<div class="riict-btn-group">';
            if ( $post_type === 'riict_document' && $file_url ) {
                echo '<a href="' . esc_url( $file_url ) . ( '" target="_blank" class="riict-doc-download-btn">' . esc_html__( '⬇️ Download', 'riict-intranet' ) . '</a>' );
            } else {
                echo '<a href="' . esc_url( get_permalink() ) . ( '" class="riict-doc-download-btn">' . esc_html__( '📖 Read', 'riict-intranet' ) . '</a>' );
            }
            echo '<a href="' . esc_url( add_query_arg( 'riict_print', '1', get_permalink() ) ) . '" class="riict-edit-btn riict-print-link" title="' . esc_attr__( 'Print preview', 'riict-intranet' ) . '">🖨️</a>';

            if ( $is_author && $form_url ) {
                $edit_url = add_query_arg( array( 'edit_id' => $post_id ), $form_url );
                echo '<a href="' . esc_url( $edit_url ) . ( '" class="riict-edit-btn">' . esc_html__( '✏️ Edit', 'riict-intranet' ) . '</a>' );
                echo '<a href="' . esc_url( get_delete_post_link( $post_id ) ) . '" class="riict-delete-btn" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Really delete?', 'riict-intranet' ) ) ) . ')">🗑️</a>';
            }
            echo '</div>';

            echo '</div>'; // .riict-doc-card
        }

        echo '</div>'; // .riict-doc-grid
        wp_reset_postdata();

    } else {
        echo ( '<p>' . esc_html__( 'No posts found.', 'riict-intranet' ) . '</p>' );
    }

    echo '</div>'; // .riict-intranet-container

    return ob_get_clean();
}
add_shortcode( 'intranet_dokumente', 'riict_show_documents_shortcode' );