<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function riict_register_post_types() {
    // Dokumente
    register_post_type( 'riict_document', array(
        'labels' => array(
            'name'               => __( 'Documents', 'riict-intranet' ),
            'singular_name'      => __( 'Document', 'riict-intranet' ),
            'menu_name'          => __( 'RIICT Intranet', 'riict-intranet' ),
            'add_new'            => __( 'New document', 'riict-intranet' ),
            'add_new_item'       => __( 'Create new document', 'riict-intranet' ),
            'edit_item'          => __( 'Edit document', 'riict-intranet' ),
            'all_items'          => __( 'Documents', 'riict-intranet' ),
            'view_item'          => __( 'View document', 'riict-intranet' ),
        ),
        'public'              => true,
        'show_ui'             => true,
        'menu_icon'           => 'dashicons-media-document',
        'hierarchical'        => false,
        'has_archive'         => true,
        'supports'            => array( 'title', 'editor', 'excerpt', 'author' ),
        'rewrite'             => array( 'slug' => 'riict-dokumente' ),
        'exclude_from_search' => false,
        // Dokumente NICHT mitloeschen, wenn ein Benutzer entfernt wird
        'delete_with_user'    => false,
    ));

    register_taxonomy( 'riict_doc_cat', 'riict_document', array(
        'label'           => __( 'Document categories', 'riict-intranet' ),
        'hierarchical'    => true,
        'show_admin_column' => true,
        'rewrite'         => array( 'slug' => 'dokument-kategorie' ),
    ));

    // News & Berichte
    register_post_type( 'riict_news', array(
        'labels' => array(
            'name'               => __( 'News & reports', 'riict-intranet' ),
            'singular_name'      => __( 'Post', 'riict-intranet' ),
            'menu_name'          => __( 'News & reports', 'riict-intranet' ),
            'add_new'            => __( 'New post', 'riict-intranet' ),
            'add_new_item'       => __( 'Create new post', 'riict-intranet' ),
            'edit_item'          => __( 'Edit post', 'riict-intranet' ),
            'all_items'          => __( 'News & reports', 'riict-intranet' ),
            'view_item'          => __( 'View post', 'riict-intranet' ),
        ),
        'public'              => true,
        'show_ui'             => true,
        // Kein eigener Hauptmenüpunkt mehr – erscheint unter "RIICT Intranet"
        'show_in_menu'        => 'edit.php?post_type=riict_document',
        'menu_icon'           => 'dashicons-megaphone',
        'hierarchical'        => false,
        'has_archive'         => true,
        'supports'            => array( 'title', 'editor', 'excerpt', 'author', 'thumbnail' ),
        'rewrite'             => array( 'slug' => 'riict-news' ),
        'exclude_from_search' => false,
        'delete_with_user'    => false,
    ));

    register_taxonomy( 'riict_news_cat', 'riict_news', array(
        'label'           => __( 'News categories', 'riict-intranet' ),
        'hierarchical'    => true,
        'show_admin_column' => true,
        'rewrite'         => array( 'slug' => 'news-kategorie' ),
    ));

    // Umfrage-Antworten
    register_post_type( 'riict_response', array(
        'labels' => array(
            'name' => __( 'Form answers', 'riict-intranet' ),
            'singular_name' => __( 'Answer', 'riict-intranet' ),
        ),
        'public'              => false,
        'show_ui'             => false,
        'exclude_from_search' => true,
        'supports'            => array( 'title' ),
        'rewrite'             => false,
        'delete_with_user'    => false,
    ));
}
add_action( 'init', 'riict_register_post_types' );


/* ==================================================================
 * BACKEND-MENÜ: alles unter "RIICT Intranet"
 *
 *   RIICT Intranet
 *   ├── Dokumente / Neues Dokument / Dokument-Kategorien
 *   ├── News & Berichte / Neuer News-Beitrag / News-Kategorien
 *   ├── Benutzer
 *   ├── Einstellungen & Dokumentation
 *   └── Öffentliche Seiten
 * ================================================================== */

function riict_admin_menu_news() {
    $parent = 'edit.php?post_type=riict_document';
    add_submenu_page( $parent, __( 'New news post', 'riict-intranet' ), __( 'New news post', 'riict-intranet' ), 'edit_posts', 'post-new.php?post_type=riict_news' );
    add_submenu_page( $parent, __( 'News categories', 'riict-intranet' ), __( 'News categories', 'riict-intranet' ), 'manage_categories', 'edit-tags.php?taxonomy=riict_news_cat&post_type=riict_news' );
}
add_action( 'admin_menu', 'riict_admin_menu_news', 9 );

/**
 * Richtigen Menüpunkt hervorheben (News-Kategorien, Neuer News-Beitrag).
 */
function riict_admin_parent_file( $parent_file ) {
    global $current_screen;
    if ( $current_screen && $current_screen->post_type === 'riict_news' ) {
        return 'edit.php?post_type=riict_document';
    }
    return $parent_file;
}
add_filter( 'parent_file', 'riict_admin_parent_file' );

function riict_admin_submenu_file( $submenu_file ) {
    global $current_screen;
    if ( ! $current_screen ) return $submenu_file;
    if ( $current_screen->taxonomy === 'riict_news_cat' ) {
        return 'edit-tags.php?taxonomy=riict_news_cat&post_type=riict_news';
    }
    if ( $current_screen->post_type === 'riict_news' && $current_screen->base === 'post' && $current_screen->action === 'add' ) {
        return 'post-new.php?post_type=riict_news';
    }
    return $submenu_file;
}
add_filter( 'submenu_file', 'riict_admin_submenu_file' );