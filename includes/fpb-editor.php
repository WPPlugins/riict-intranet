<?php
/**
 * Drag-and-drop content editor for documents and news (front end).
 *
 * Based on the author's "Frontend Page Builder" (GPLv2 or later),
 * integrated into RIICT Intranet with the riict_fpb_ prefix.
 * Scripts and styles: assets/fpb/ (enqueued, see riict_fpb_print_assets_once()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Kein direkter Zugriff.
}

/**
 * ------------------------------------------------------------------
 *  Sanitizing – von deinem eigenen Save-Handler aufzurufen, bevor du
 *  den übermittelten Feldwert in die Datenbank schreibst:
 *
 *      $clean = riict_fpb_sanitize_content( $_POST['ticket_description'] );
 *      update_post_meta( $post_id, 'ticket_description', $clean );
 * ------------------------------------------------------------------
 */

/*
 * Additional inline-style properties are allowed through the local
 * riict_fpb_safe_style_css() filter around wp_kses() only (see below).
 * A global filter here would change wp_kses() for the whole site.
 */

function riict_fpb_allowed_html() {
	$allowed = wp_kses_allowed_html( 'post' );

	foreach ( $allowed as $tag => $attrs ) {
		$allowed[ $tag ]['class']            = true;
		$allowed[ $tag ]['style']            = true;
		$allowed[ $tag ]['data-type']        = true;
		$allowed[ $tag ]['data-id']          = true;
		$allowed[ $tag ]['data-role']        = true;
		$allowed[ $tag ]['data-href']        = true;
		$allowed[ $tag ]['data-icon']        = true;
		$allowed[ $tag ]['data-value']       = true;
		$allowed[ $tag ]['data-placeholder'] = true;
		$allowed[ $tag ]['data-tabs']        = true;
		$allowed[ $tag ]['data-f']           = true; // formula of a table cell (=SUM(B2:B5))
		$allowed[ $tag ]['data-nf']          = true; // number format of a table cell
		$allowed[ $tag ]['data-layout']      = true; // slide layout
		$allowed[ $tag ]['contenteditable']  = true;
		$allowed[ $tag ]['spellcheck']       = true;
	}

	$svg_attrs = array(
		'width' => true, 'height' => true, 'viewbox' => true, 'fill' => true,
		'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true,
		'stroke-linejoin' => true, 'class' => true, 'style' => true, 'd' => true,
		'cx' => true, 'cy' => true, 'r' => true, 'x' => true, 'y' => true,
		'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'points' => true, 'rx' => true,
	);
	foreach ( array( 'svg', 'path', 'circle', 'line', 'rect', 'polyline' ) as $svg_tag ) {
		$allowed[ $svg_tag ] = $svg_attrs;
	}

	return $allowed;
}

/**
 * CSS properties the editor content needs in addition to the WordPress
 * defaults: slides position their text boxes and pictures absolutely and
 * scale with their width (container query units).
 *
 * @param string[] $props Allowed properties.
 * @return string[]
 */
function riict_fpb_safe_style_css( $props ) {
	return array_unique(
		array_merge(
			(array) $props,
			array( 'position', 'top', 'left', 'right', 'bottom', 'z-index', 'aspect-ratio', 'container-type', 'overflow', 'display', 'flex-direction', 'justify-content', 'align-items', 'object-fit', 'box-sizing', 'border-radius', 'opacity', 'rotate', 'white-space', 'vertical-align', 'gap', 'text-align', 'stroke' )
		)
	);
}

/**
 * Bereinigt vom Editor gelieferten HTML-Inhalt. Immer aufrufen, bevor du
 * den POST-Wert speicherst oder irgendwo ausgibst.
 */
function riict_fpb_sanitize_content( $html ) {
	return riict_fpb_kses( $html );
}

/**
 * wp_kses() for editor content that keeps embedded images.
 *
 * Images inserted from the computer are stored in the content as data URLs.
 * wp_kses() removes the data: protocol everywhere, so only <img src> values
 * that are strictly a base64 PNG, JPEG, GIF or WebP image are taken out
 * before filtering and put back afterwards (never SVG, never in links).
 *
 * @param string $html Content.
 * @return string
 */
function riict_fpb_kses( $html ) {
	$images = array();
	$prefix = 'riict-data-image-' . wp_generate_password( 12, false ) . '-';
	$html   = preg_replace_callback(
		'#(<img\b[^>]*?\ssrc=)(["\'])(data:image/(?:png|jpe?g|gif|webp);base64,[A-Za-z0-9+/]++={0,2})\2#i',
		function ( $m ) use ( &$images, $prefix ) {
			$key            = $prefix . count( $images );
			$images[ $key ] = $m[3];
			return $m[1] . $m[2] . $key . $m[2];
		},
		(string) $html
	);
	add_filter( 'safe_style_css', 'riict_fpb_safe_style_css' );
	$html = wp_kses( (string) $html, riict_fpb_allowed_html() );
	remove_filter( 'safe_style_css', 'riict_fpb_safe_style_css' );
	if ( $images ) {
		$html = str_replace( array_keys( $images ), array_values( $images ), $html );
	}
	return $html;
}

/**
 * ------------------------------------------------------------------
 *  Ausgabe (2.6.0) – gespeicherten Inhalt so anzeigen, wie er im Editor
 *  aussah:
 *
 *      <?php riict_fpb_render( $ticket->description ); ?>
 *
 *  Bereinigt den Inhalt, entfernt reine Editor-Bestandteile (z. B. „+ Punkt
 *  hinzufügen“, Bild-Platzhalter, contenteditable) und stellt sicher, dass
 *  die Inhalts-Styles geladen sind. Mit $echo = false wird der HTML-Code
 *  zurückgegeben statt ausgegeben.
 * ------------------------------------------------------------------
 */
function riict_fpb_render( $html, $echo = true ) {
	$html = riict_fpb_strip_editor_markup( riict_fpb_sanitize_content( $html ) );
	riict_fpb_enqueue_content_css();
	$out = riict_fpb_kses( '<div class="fpb-content">' . $html . '</div>' );

	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filtered with wp_kses() in riict_fpb_kses().
	}
	return $out;
}

/**
 * Entfernt Bestandteile, die nur im Editor gebraucht werden.
 */
function riict_fpb_strip_editor_markup( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return '';
	}

	if ( class_exists( 'DOMDocument' ) ) {
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$ok   = $doc->loadHTML( '<?xml encoding="utf-8"?><div id="fpb-strip-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		if ( $ok ) {
			$xp      = new DOMXPath( $doc );
			$classes = array( 'fpb-w-group-add', 'fpb-w-group-del', 'fpb-w-image-placeholder', 'fpb-widget-toolbar', 'fpb-table-bar', 'fpb-img-handle', 'fpb-ed-only' );
			foreach ( $classes as $cls ) {
				$nodes = $xp->query( '//*[contains(concat(" ", normalize-space(@class), " "), " ' . $cls . ' ")]' );
				foreach ( iterator_to_array( $nodes ) as $n ) {
					$n->parentNode->removeChild( $n );
				}
			}
			foreach ( iterator_to_array( $xp->query( '//*[@contenteditable or @spellcheck or @data-placeholder]' ) ) as $n ) {
				$n->removeAttribute( 'contenteditable' );
				$n->removeAttribute( 'spellcheck' );
				$n->removeAttribute( 'data-placeholder' );
			}
			$root = $xp->query( '//div[@id="fpb-strip-root"]' )->item( 0 );
			if ( $root ) {
				$out = '';
				foreach ( $root->childNodes as $child ) {
					$out .= $doc->saveHTML( $child );
				}
				return $out;
			}
		}
	}

	// Rückfall ohne DOM-Erweiterung: wenigstens die Attribute entfernen.
	return preg_replace( '/\s(contenteditable|spellcheck|data-placeholder)="[^"]*"/i', '', $html );
}

/**
 * Inhalts-Styles überall laden, wo gespeicherter Inhalt erscheinen kann –
 * auch wenn ein Plugin ihn ohne riict_fpb_render() ausgibt. Abschaltbar über
 * add_filter( 'riict_fpb_load_content_css', '__return_false' ).
 */
function riict_fpb_enqueue_content_css() {
	if ( ! apply_filters( 'riict_fpb_load_content_css', true ) ) {
		return;
	}
	wp_enqueue_style( 'riict-fpb-content', riict_fpb_asset_url( 'fpb-content.css' ), array(), RIICT_VERSION );
}
add_action( 'wp_enqueue_scripts', 'riict_fpb_enqueue_content_css' );
add_action( 'admin_enqueue_scripts', 'riict_fpb_enqueue_content_css' );

/**
 * ------------------------------------------------------------------
 *  riict_fpb_editor() – das eigentliche Einbinde-Werkzeug, analog zu wp_editor().
 *
 *  Ruf es INNERHALB deines eigenen <form>-Tags auf, z.B. im Ticket- oder
 *  Projekt-Formular. Es erzeugt den visuellen Editor plus ein verstecktes
 *  <textarea>, das bei jeder Änderung automatisch mit dem aktuellen Inhalt
 *  synchronisiert wird – wenn dein Formular abgeschickt wird, kommt der
 *  Inhalt ganz normal über $_POST[$textarea_name] bei dir an, genau wie
 *  bei TinyMCE.
 *
 *  Beispiel:
 *
 *      <form method="post">
 *          <?php riict_fpb_editor( $ticket->description, 'ticket_description' ); ?>
 *          <button type="submit" name="save_ticket">Ticket speichern</button>
 *      </form>
 *
 *      // im Save-Handler:
 *      if ( isset( $_POST['save_ticket'] ) ) {
 *          $clean = riict_fpb_sanitize_content( $_POST['ticket_description'] );
 *          update_post_meta( $ticket_id, 'description', $clean );
 *      }
 *
 *  @param string $content    Bisheriger (bereits gespeicherter) HTML-Inhalt.
 *  @param string $editor_id  Eindeutige ID für dieses Editor-Vorkommen auf der Seite.
 *  @param array  $settings   'textarea_name' (Default: $editor_id), 'height' (Default: 500px).
 * ------------------------------------------------------------------
 */
function riict_fpb_editor( $content, $editor_id, $settings = array() ) {
	static $instance_counter = 0;
	$instance_counter++;

	$defaults = array(
		'textarea_name' => $editor_id,
		'height'        => '500px',
		// Breite der Inhaltsfläche – idealerweise so breit wie der Bereich,
		// in dem der Inhalt später ausgegeben wird (WYSIWYG).
		'content_width' => '820px',
		// content | header | footer (Kopf-/Fusszeile eines Dokuments)
		'role'          => 'content',
	);
	$settings = wp_parse_args( $settings, $defaults );

	$editor_id = sanitize_html_class( $editor_id );
	$root_id   = 'fpb-root-' . $editor_id . '-' . $instance_counter;
	$field_id  = 'fpb-field-' . $editor_id . '-' . $instance_counter;

	// Der übergebene Inhalt gilt als bereits vertrauenswürdig (du hast ihn selbst gespeichert,
	// idealerweise über riict_fpb_sanitize_content() beim letzten Speichern). Trotzdem: falls hier
	// unsicherer Inhalt reinkäme, sicherheitshalber nochmal filtern.
	$content = riict_fpb_sanitize_content( $content );
	?>
	<div class="fpb-field-wrap">
		<div id="<?php echo esc_attr( $root_id ); ?>" class="fpb-app fpb-mode-edit" data-fpb-field="<?php echo esc_attr( $field_id ); ?>" data-fpb-role="<?php echo esc_attr( sanitize_key( $settings['role'] ) ); ?>"
		     style="--fpb-height:<?php echo esc_attr( $settings['height'] ); ?>;--fpb-content-width:<?php echo esc_attr( $settings['content_width'] ); ?>;">

			<div class="fpb-topbar">
				<button class="fpb-tb-btn fpb-toggle-panel" title="<?php echo esc_attr__( 'Show/hide elements', 'riict-intranet' ); ?>"
				        type="button" aria-expanded="false">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="9" y1="4" x2="9" y2="20"/></svg>
					<span class="fpb-tb-label"><?php echo esc_html__( 'Elements', 'riict-intranet' ); ?></span>
				</button>
				<span class="fpb-tb-title"><?php echo esc_html__( 'Edit content', 'riict-intranet' ); ?></span>
				<div class="fpb-tb-spacer"></div>
				<span class="fpb-tb-status"></span>
			</div>

			<div class="fpb-panel-backdrop" hidden></div>

			<div class="fpb-leftpanel">
				<div class="fpb-panel-grip" aria-hidden="true"></div>
				<div class="fpb-elementsview">
					<div class="fpb-panel-head">
						<span class="fpb-panel-head-title"><?php echo esc_html__( 'Elements', 'riict-intranet' ); ?></span>
						<button class="fpb-panel-close" type="button" title="<?php echo esc_attr__( 'Close', 'riict-intranet' ); ?>" aria-label="<?php echo esc_attr__( 'Close', 'riict-intranet' ); ?>">
							<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>
						</button>
					</div>
					<input class="fpb-panel-search" placeholder="<?php echo esc_attr__( 'Search elements…', 'riict-intranet' ); ?>">
					<div class="fpb-elgroup-label"><?php echo esc_html__( 'Basic', 'riict-intranet' ); ?></div>
					<div class="fpb-elgrid" data-group="basis"></div>
					<div class="fpb-elgroup-label"><?php echo esc_html__( 'Layout', 'riict-intranet' ); ?></div>
					<div class="fpb-elgrid" data-group="layout"></div>
					<div class="fpb-elgroup-label"><?php echo esc_html__( 'Media', 'riict-intranet' ); ?></div>
					<div class="fpb-elgrid" data-group="medien"></div>
					<div class="fpb-elgroup-label"><?php echo esc_html__( 'Presentation', 'riict-intranet' ); ?></div>
					<div class="fpb-elgrid" data-group="praesentation"></div>
				</div>
				<div class="fpb-settingsview">
					<div class="fpb-panel-head">
						<div class="fpb-back-row fpb-back">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
							<span class="fpb-panel-head-title fpb-settings-title"><?php echo esc_html__( 'Element', 'riict-intranet' ); ?></span>
						</div>
						<button class="fpb-panel-close" type="button" title="<?php echo esc_attr__( 'Close', 'riict-intranet' ); ?>" aria-label="<?php echo esc_attr__( 'Close', 'riict-intranet' ); ?>">
							<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>
						</button>
					</div>
					<div class="fpb-settings-tabs">
						<div class="fpb-settings-tab fpb-active" data-tab="content"><?php echo esc_html__( 'Content', 'riict-intranet' ); ?></div>
						<div class="fpb-settings-tab" data-tab="style"><?php echo esc_html__( 'Style', 'riict-intranet' ); ?></div>
					</div>
					<div class="fpb-settings-body"></div>
				</div>
			</div>

			<div class="fpb-canvas-wrap">
				<div class="fpb-page fpb-content">
					<div class="fpb-empty-hint" style="display:none;">
						<b><?php echo esc_html__( 'No content yet', 'riict-intranet' ); ?></b>
						<?php echo esc_html__( 'Open the elements and choose one — tap to insert it, or drag it onto the page with the mouse.', 'riict-intranet' ); ?>
					</div>
					<?php if ( ! empty( $content ) ) : ?>
						<?php echo riict_fpb_kses( $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filtered with wp_kses() in riict_fpb_kses(). ?>
					<?php else : ?>
						<div class="fpb-widget" data-type="text" data-id="starter">
							<div class="fpb-widget-content"><div class="fpb-w-text fpb-widget-editable" contenteditable="true" data-placeholder="<?php echo esc_attr__( 'Enter text…', 'riict-intranet' ); ?>" style="text-align:left;color:#4a4d52;"></div></div>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<textarea name="<?php echo esc_attr( $settings['textarea_name'] ); ?>"
		          id="<?php echo esc_attr( $field_id ); ?>"
		          style="display:none;"><?php echo esc_textarea( $content ); ?></textarea>
	</div>

	<?php
	riict_fpb_print_assets_once();
}

/**
 * ------------------------------------------------------------------
 *  Assets (CSS + gemeinsames JS FPB_init) – nur einmal pro Seitenaufruf
 * ------------------------------------------------------------------
 */
function riict_fpb_print_assets_once() {
	riict_fpb_enqueue_content_css();
	wp_enqueue_style( 'riict-fpb-editor', riict_fpb_asset_url( 'fpb-editor.css' ), array( 'riict-fpb-content' ), RIICT_VERSION );
	if ( ! wp_script_is( 'riict-fpb-word', 'registered' ) ) {
		wp_register_script( 'riict-fpb-word', riict_fpb_asset_url( 'fpb-word.js' ), array(), RIICT_VERSION, array( 'in_footer' => false, 'strategy' => 'defer' ) );
		$inline  = 'var RIICT_FPB_CFG = ' . wp_json_encode( array( 'jszip' => RIICT_PLUGIN_URL . 'assets/vendor/office/jszip.js?ver=' . RIICT_VERSION ) ) . ';';
		$inline .= 'var RIICT_FPB_I18N = ' . wp_json_encode( riict_fpb_i18n_strings() ) . ';';
		wp_add_inline_script( 'riict-fpb-word', $inline, 'before' );
	}
	if ( ! wp_script_is( 'riict-fpb-office', 'registered' ) ) {
		wp_register_script( 'riict-fpb-office', riict_fpb_asset_url( 'fpb-office.js' ), array( 'riict-fpb-word' ), RIICT_VERSION, array( 'in_footer' => false, 'strategy' => 'defer' ) );
	}
	wp_enqueue_script( 'riict-fpb-editor', riict_fpb_asset_url( 'fpb-editor.js' ), array( 'riict-fpb-word', 'riict-fpb-office' ), RIICT_VERSION, array( 'in_footer' => false, 'strategy' => 'defer' ) );
	// presentation mode (full screen) lives in the print script
	if ( function_exists( 'riict_print_assets' ) ) {
		riict_print_assets();
	}
}

/**
 * URL of a file in assets/fpb/.
 *
 * @param string $file File name.
 * @return string
 */
function riict_fpb_asset_url( $file ) {
	return RIICT_PLUGIN_URL . 'assets/fpb/' . $file;
}



