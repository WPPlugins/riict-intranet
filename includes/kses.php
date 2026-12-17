<?php
/**
 * Allowed HTML for markup that the plugin builds itself and prints later.
 *
 * All values inside this markup are escaped when it is built; the lists
 * below are used for late escaping with wp_kses() when it is printed.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Allowed tags for intranet markup: post content plus form elements and
 * data attributes.
 *
 * @return array
 */
function riict_kses_allowed() {
    static $allowed = null;
    if ( null !== $allowed ) {
        return $allowed;
    }
    $allowed = wp_kses_allowed_html( 'post' );
    $common  = array(
        'class'       => true,
        'id'          => true,
        'style'       => true,
        'title'       => true,
        'role'        => true,
        'hidden'      => true,
        'tabindex'    => true,
        'aria-label'  => true,
        'aria-hidden' => true,
        'data-*'      => true,
    );
    $form = array(
        'form'     => array( 'method' => true, 'action' => true, 'enctype' => true, 'onsubmit' => true, 'target' => true ),
        'input'    => array( 'type' => true, 'name' => true, 'value' => true, 'placeholder' => true, 'checked' => true, 'disabled' => true, 'readonly' => true, 'required' => true, 'min' => true, 'max' => true, 'step' => true, 'size' => true, 'multiple' => true, 'accept' => true, 'autocomplete' => true, 'onchange' => true ),
        'select'   => array( 'name' => true, 'multiple' => true, 'disabled' => true, 'required' => true, 'onchange' => true ),
        'option'   => array( 'value' => true, 'selected' => true, 'disabled' => true ),
        'optgroup' => array( 'label' => true ),
        'textarea' => array( 'name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true, 'disabled' => true, 'readonly' => true, 'required' => true ),
        'button'   => array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true, 'onclick' => true ),
        'label'    => array( 'for' => true ),
        'fieldset' => array(),
        'legend'   => array(),
        'a'        => array( 'href' => true, 'target' => true, 'rel' => true, 'download' => true, 'onclick' => true ),
    );
    foreach ( $form as $tag => $attrs ) {
        $allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), $attrs );
    }
    foreach ( $allowed as $tag => $attrs ) {
        $allowed[ $tag ] = array_merge( is_array( $attrs ) ? $attrs : array(), $common );
    }
    return $allowed;
}

/**
 * Prints intranet markup with late escaping.
 *
 * @param string $html Markup built by the plugin.
 */
function riict_echo_html( $html ) {
    echo wp_kses( (string) $html, riict_kses_allowed() );
}

/**
 * Allowed markup of widget wrappers (before_widget, before_title, ...).
 *
 * @param string $html Wrapper markup supplied by the theme.
 */
function riict_echo_widget_wrap( $html ) {
    echo wp_kses( (string) $html, riict_kses_allowed() );
}
