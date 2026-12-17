<?php
/**
 * Pages for the types of posts ("Arten": report, article, …).
 *
 * For every type a page with [intranet_dokumente art="{slug}"] is created
 * automatically (below the dashboard page) and added to the navigation
 * menus of the theme, so every type can be linked directly. The page is
 * moved to the trash when the type is deleted. Works for types created in
 * the frontend admin panel, in the backend and by the synchronisation.
 *
 * @package RIICT_Intranet
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Are type pages enabled?
 *
 * @return bool
 */
function riict_art_pages_enabled() {
	$settings = riict_get_settings();
	return ! isset( $settings['art_pages'] ) || ! empty( $settings['art_pages'] );
}

/**
 * Page ID of a type – creates the page if needed.
 *
 * @param string $key    Slug of the type.
 * @param string $name   Name of the type.
 * @param bool   $create Create the page if it does not exist.
 * @return int
 */
function riict_art_page_get( $key, $name = '', $create = true ) {
	$key = sanitize_key( $key );
	if ( '' === $key ) {
		return 0;
	}
	$existing = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_riict_art_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
			'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
			'no_found_rows'  => true,
		)
	);
	if ( ! empty( $existing ) ) {
		return (int) $existing[0];
	}
	if ( ! $create ) {
		return 0;
	}
	$nav = riict_arten_for_nav();
	if ( ! isset( $nav[ $key ] ) ) {
		return 0; // same name as "Templates" / "Forms"
	}
	if ( '' === $name ) {
		$arten = riict_get_arten();
		$name  = isset( $arten[ $key ] ) ? $arten[ $key ] : $key;
	}
	$settings = riict_get_settings();
	$parent   = ! empty( $settings['dashboard_page'] ) && 'publish' === get_post_status( (int) $settings['dashboard_page'] ) ? (int) $settings['dashboard_page'] : 0;

	$page_id = wp_insert_post(
		array(
			'post_title'   => $name,
			'post_name'    => sanitize_title( $name ),
			'post_content' => '[intranet_dokumente art="' . $key . '"]',
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_parent'  => $parent,
			'menu_order'   => 10,
		)
	);
	if ( is_wp_error( $page_id ) || ! $page_id ) {
		return 0;
	}
	update_post_meta( $page_id, '_riict_art_page', $key );
	riict_art_menu_add( (int) $page_id );
	return (int) $page_id;
}

/**
 * URL of the page of a type ('' if there is none).
 *
 * @param string $key Slug of the type.
 * @return string
 */
function riict_art_page_url( $key ) {
	$id = riict_art_page_get( $key, '', riict_art_pages_enabled() );
	if ( ! $id ) {
		return '';
	}
	$url = get_permalink( $id );
	return ( $url && ! is_wp_error( $url ) ) ? $url : '';
}

/**
 * Makes sure every type has a page.
 */
function riict_art_page_ensure_all() {
	if ( ! riict_art_pages_enabled() ) {
		return;
	}
	$nav = riict_arten_for_nav();
	foreach ( riict_get_arten() as $key => $name ) {
		if ( isset( $nav[ $key ] ) ) {
			riict_art_page_get( $key, $name );
		} else {
			riict_art_page_remove( $key ); // same name as "Templates" / "Forms": no second menu entry
		}
	}
}

/**
 * Adds a page to the menus of the theme (classic menus).
 *
 * Block themes show new pages automatically when their navigation uses
 * the "Page list" block; the type pages appear below the dashboard.
 *
 * @param int $page_id Page.
 */
function riict_art_menu_add( $page_id ) {
	$settings = riict_get_settings();
	if ( isset( $settings['art_menu'] ) && empty( $settings['art_menu'] ) ) {
		return;
	}
	$locations = get_nav_menu_locations();
	if ( empty( $locations ) ) {
		return;
	}
	$dashboard = ! empty( $settings['dashboard_page'] ) ? (int) $settings['dashboard_page'] : 0;
	foreach ( array_unique( array_filter( array_map( 'intval', $locations ) ) ) as $menu_id ) {
		$items     = wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) );
		$parent_id = 0;
		$exists    = false;
		foreach ( (array) $items as $item ) {
			if ( 'post_type' !== $item->type ) {
				continue;
			}
			if ( (int) $item->object_id === $page_id ) {
				$exists = true;
			}
			if ( $dashboard && (int) $item->object_id === $dashboard && ! (int) $item->menu_item_parent ) {
				$parent_id = (int) $item->ID;
			}
		}
		if ( $exists ) {
			continue;
		}
		wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-object-id' => $page_id,
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => $parent_id,
			)
		);
	}
}

/**
 * Removes the page of a deleted type (trash) and its menu items.
 *
 * @param string $key Slug of the type.
 */
function riict_art_page_remove( $key ) {
	$pages = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_riict_art_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, indexed lookup.
			'meta_value'     => sanitize_key( $key ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small, indexed lookup.
		)
	);
	foreach ( $pages as $pid ) {
		foreach ( wp_get_associated_nav_menu_items( $pid, 'post_type', 'page' ) as $item_id ) {
			wp_delete_post( $item_id, true );
		}
		wp_trash_post( $pid );
	}
}

/**
 * Keeps the pages in step with the list of types, whoever changes it
 * (frontend admin panel, backend settings, synchronisation).
 *
 * @param mixed $old Old list.
 * @param mixed $new New list.
 */
function riict_art_pages_on_change( $old, $new ) {
	$old = is_array( $old ) ? $old : array();
	$new = is_array( $new ) ? $new : array();
	foreach ( array_diff_key( $old, $new ) as $key => $name ) {
		riict_art_page_remove( $key );
	}
	if ( ! riict_art_pages_enabled() ) {
		return;
	}
	$nav = riict_arten_for_nav();
	foreach ( $new as $key => $name ) {
		if ( ! isset( $nav[ $key ] ) ) {
			riict_art_page_remove( $key );
		} elseif ( ! isset( $old[ $key ] ) ) {
			riict_art_page_get( $key, $name );
		} elseif ( $old[ $key ] !== $name ) {
			$pid = riict_art_page_get( $key, $name, false );
			if ( $pid ) {
				wp_update_post( array( 'ID' => $pid, 'post_title' => $name ) );
			}
		}
	}
}
add_action(
	'update_option_riict_arten',
	function ( $old, $new ) {
		riict_art_pages_on_change( $old, $new );
	},
	10,
	2
);
add_action(
	'add_option_riict_arten',
	function ( $option, $value ) {
		riict_art_pages_on_change( array(), $value );
	},
	10,
	2
);

/**
 * Navigation with all types, forms and templates:
 * [riict_arten_nav] – for a sidebar or a page.
 *
 * @return string
 */
function riict_arten_nav_shortcode() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	$links = riict_art_links();
	if ( empty( $links ) ) {
		return '';
	}
	$current = get_queried_object_id();
	$out     = '<nav class="riict-arten-nav"><ul>';
	foreach ( $links as $link ) {
		$active = ( $link['id'] && (int) $link['id'] === (int) $current ) ? ' class="riict-arten-active"' : '';
		$out   .= '<li' . $active . '><a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['label'] ) . '</a></li>';
	}
	$out .= '</ul></nav>';
	return $out;
}
add_shortcode( 'riict_arten_nav', 'riict_arten_nav_shortcode' );

/**
 * Links to all posts, the types, forms and templates.
 *
 * @param bool $with_types Include one link per type.
 * @return array[] Each with label, url, id (page ID or 0), key.
 */
function riict_art_links( $with_types = true ) {
	$links = array();
	$dash  = riict_dashboard_url();
	$links[] = array( 'key' => 'all', 'label' => __( '📄 All posts', 'riict-intranet' ), 'url' => $dash, 'id' => (int) riict_get_settings()['dashboard_page'] );
	if ( $with_types ) {
		foreach ( riict_arten_for_nav() as $key => $name ) {
			$pid = riict_art_page_get( $key, $name, riict_art_pages_enabled() );
			$url = $pid ? get_permalink( $pid ) : add_query_arg( 'art', $key, $dash );
			$links[] = array( 'key' => 'art-' . $key, 'label' => $name, 'url' => $url, 'id' => $pid, 'sub' => true );
		}
	}
	$survey = riict_survey_page_url();
	if ( $survey ) {
		$links[] = array( 'key' => 'forms', 'label' => __( '📋 Forms', 'riict-intranet' ), 'url' => $survey, 'id' => (int) riict_get_settings()['survey_page'] );
	}
	$tpl = function_exists( 'riict_templates_page_url' ) ? riict_templates_page_url() : '';
	if ( $tpl ) {
		$links[] = array( 'key' => 'templates', 'label' => __( '📑 Templates', 'riict-intranet' ), 'url' => $tpl, 'id' => 0 );
	}
	return $links;
}

/**
 * Types for navigation: sorted by name, without types that have the same
 * name as a fixed entry (a type "Templates" next to the templates link,
 * "Forms" next to the forms link …).
 *
 * @return array slug => name
 */
function riict_arten_for_nav() {
	$fixed = array();
	foreach ( array( __( 'Templates', 'riict-intranet' ), __( 'Forms', 'riict-intranet' ), __( 'All posts', 'riict-intranet' ), 'Vorlagen', 'Vorlage', 'Formulare', 'Formular', 'Templates', 'Template', 'Forms', 'Form' ) as $label ) {
		$fixed[ riict_nav_label_key( $label ) ] = true;
	}
	$out = array();
	foreach ( riict_get_arten() as $key => $name ) {
		if ( ! isset( $fixed[ riict_nav_label_key( $name ) ] ) ) {
			$out[ $key ] = $name;
		}
	}
	uasort( $out, 'strnatcasecmp' );
	return $out;
}

/**
 * Comparable form of a label (lower case, without emoji and spaces).
 *
 * @param string $label Label.
 * @return string
 */
function riict_nav_label_key( $label ) {
	$label = preg_replace( '/[^\p{L}\p{N}]+/u', '', (string) $label );
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label );
}

/**
 * After an update: create the pages for types that existed before 4.7.
 */
function riict_art_pages_upgrade() {
	if ( '2' === (string) get_option( 'riict_art_pages_v', '' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	update_option( 'riict_art_pages_v', '2', false );
	riict_art_page_ensure_all();
}
add_action( 'admin_init', 'riict_art_pages_upgrade' );
add_action( 'template_redirect', 'riict_art_pages_upgrade' );
