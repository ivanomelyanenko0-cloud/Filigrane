<?php
/**
 * Moving over from another watermark plugin: Image Watermark, Easy Watermark
 * or Ultimate Watermark. Reads their saved settings (their own options and
 * posts, nothing else), shows what would be imported, and on request turns
 * them into Filigrane's text and logo layers.
 *
 * Those plugins write the watermark into the image files themselves. Images
 * they already processed would get a second watermark from Filigrane, so the
 * import can mark them "Do not watermark", and the page says how to get the
 * clean files back where the other plugin kept backups.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugins Filigrane can import from.
 *
 * @return array<string, array{name: string, file: string, marker: string, backup_dir: string}>
 */
function wmguru_migration_plugins() {
	return array(
		'image-watermark'    => array(
			'name'       => 'Image Watermark',
			'file'       => 'image-watermark/image-watermark.php',
			'marker'     => 'iw-is-watermarked',
			'backup_dir' => 'iw-backup',
		),
		'easy-watermark'     => array(
			'name'       => 'Easy Watermark',
			'file'       => 'easy-watermark/easy-watermark.php',
			'marker'     => '_ew_applied_watermarks',
			'backup_dir' => 'ew-backup',
		),
		'ultimate-watermark' => array(
			'name'       => 'Ultimate Watermark',
			'file'       => 'ultimate-watermark/ultimate-watermark.php',
			'marker'     => '_ulwm_watermark_history',
			'backup_dir' => 'ulwm-backup',
		),
	);
}

/**
 * Turns any of the position names those plugins use (top_left, top-left,
 * center-left, bottom, center…) into Filigrane's nine-cell grid key.
 *
 * @param string $name Position name.
 * @return string
 */
function wmguru_migration_position( $name ) {
	$name = strtolower( (string) $name );
	$row  = false !== strpos( $name, 'top' ) ? 't' : ( false !== strpos( $name, 'bottom' ) ? 'b' : 'm' );
	$col  = false !== strpos( $name, 'left' ) ? 'l' : ( false !== strpos( $name, 'right' ) ? 'r' : 'c' );
	return $row . $col;
}

/**
 * A margin in pixels or percent as Filigrane's margin (percent of the
 * shorter side). Pixels are read against a 1000 px image, the size most
 * watermarked images are shown at.
 *
 * @param float  $value Offset.
 * @param string $unit  'px', 'pixels', '%', 'percentage' or 'percentages'.
 * @return float
 */
function wmguru_migration_margin( $value, $unit ) {
	$value   = abs( (float) $value );
	$percent = in_array( (string) $unit, array( '%', 'percentage', 'percentages' ), true ) ? $value : $value / 10;
	return round( min( 30.0, max( 0.0, $percent ) ), 1 );
}

/**
 * A text layer from a fixed font size in pixels, or from a width as a share
 * of the image (text is roughly 0.55 em wide per character).
 *
 * @param array $src text, color, px (fixed font size) or width_pct, position, opacity, margin, rotation.
 * @return array Filigrane text layer.
 */
function wmguru_migration_text_layer( array $src ) {
	$layer = wmguru_default_layer( 'text' );

	$layer['enabled']  = true;
	$layer['text']     = mb_substr( sanitize_text_field( (string) $src['text'] ), 0, 200 );
	$layer['color']    = sanitize_hex_color( (string) $src['color'] ) ? sanitize_hex_color( (string) $src['color'] ) : '#ffffff';
	$layer['position'] = wmguru_migration_position( $src['position'] );
	$layer['opacity']  = min( 100, max( 1, (int) $src['opacity'] ) );
	$layer['margin']   = (float) $src['margin'];
	$layer['rotation'] = min( 180, max( -180, (int) $src['rotation'] ) );

	if ( ! empty( $src['width_pct'] ) ) {
		$chars          = max( 1, mb_strlen( $layer['text'] ) );
		$layer['size']  = round( min( 100.0, max( 0.5, (float) $src['width_pct'] / ( 0.55 * $chars ) ) ), 1 );
		$layer['min_px'] = 12;
		$layer['max_px'] = 400;
	} else {
		$px              = min( 4000, max( 4, (int) $src['px'] ) );
		$layer['size']   = 100.0;
		$layer['min_px'] = $px;
		$layer['max_px'] = $px;
	}
	return $layer;
}

/**
 * An image layer from a width as a share of the image, a fixed width, or the
 * logo's own width.
 *
 * @param array $src attachment_id, mode ('percent', 'fixed', 'natural'), value, position, opacity, margin, rotation.
 * @return array Filigrane image layer.
 */
function wmguru_migration_image_layer( array $src ) {
	$layer = wmguru_default_layer( 'image' );

	$layer['enabled']       = true;
	$layer['attachment_id'] = absint( $src['attachment_id'] );
	$layer['position']      = wmguru_migration_position( $src['position'] );
	$layer['opacity']       = min( 100, max( 1, (int) $src['opacity'] ) );
	$layer['margin']        = (float) $src['margin'];
	$layer['rotation']      = min( 180, max( -180, (int) $src['rotation'] ) );

	if ( 'percent' === $src['mode'] ) {
		$layer['size']   = round( min( 100.0, max( 0.5, (float) $src['value'] ) ), 1 );
		$layer['min_px'] = 24;
		$layer['max_px'] = 4000;
		return $layer;
	}

	$px = 'fixed' === $src['mode'] ? (int) $src['value'] : 0;
	if ( $px < 1 ) {
		$meta = wp_get_attachment_metadata( $layer['attachment_id'] );
		$px   = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 200;
	}
	$px              = min( 4000, max( 1, $px ) );
	$layer['size']   = 100.0;
	$layer['min_px'] = $px;
	$layer['max_px'] = $px;
	return $layer;
}

/**
 * Image Watermark (option image_watermark_options).
 *
 * @return array|null Normalized source, null when nothing was saved.
 */
function wmguru_migration_read_image_watermark() {
	$options = get_option( 'image_watermark_options' );
	if ( ! is_array( $options ) || empty( $options['watermark_image'] ) || ! is_array( $options['watermark_image'] ) ) {
		return null;
	}
	$w      = $options['watermark_image'];
	$margin = wmguru_migration_margin( max( (float) ( $w['offset_width'] ?? 0 ), (float) ( $w['offset_height'] ?? 0 ), 10.0 ), (string) ( $w['offset_unit'] ?? 'pixels' ) );
	$mode   = (int) ( $w['watermark_size_type'] ?? 2 );
	$common = array(
		'position' => (string) ( $w['position'] ?? 'bottom_right' ),
		'opacity'  => (int) ( $w['transparent'] ?? 50 ),
		'margin'   => $margin,
		'rotation' => (int) ( $w['rotation'] ?? 0 ),
	);

	$layers = array();
	if ( 'text' === ( $w['type'] ?? 'image' ) ) {
		if ( '' !== trim( (string) ( $w['text_string'] ?? '' ) ) ) {
			$layers[] = wmguru_migration_text_layer(
				$common + array(
					'text'      => (string) $w['text_string'],
					'color'     => (string) ( $w['text_color'] ?? '#000000' ),
					'px'        => 1 === $mode && ! empty( $w['absolute_height'] ) ? (int) $w['absolute_height'] : (int) ( $w['text_size'] ?? 24 ),
					'width_pct' => 2 === $mode ? (float) ( $w['width'] ?? 0 ) : 0,
				)
			);
		}
	} elseif ( ! empty( $w['url'] ) && wp_attachment_is_image( (int) $w['url'] ) ) {
		$layers[] = wmguru_migration_image_layer(
			$common + array(
				'attachment_id' => (int) $w['url'],
				'mode'          => 2 === $mode ? 'percent' : ( 1 === $mode ? 'fixed' : 'natural' ),
				'value'         => 2 === $mode ? (float) ( $w['width'] ?? 80 ) : (int) ( $w['absolute_width'] ?? 0 ),
			)
		);
	}

	$sizes = array();
	foreach ( isset( $options['watermark_on'] ) && is_array( $options['watermark_on'] ) ? $options['watermark_on'] : array() as $size => $on ) {
		if ( (int) $on ) {
			$sizes[] = (string) $size;
		}
	}

	return array(
		'layers'     => $layers,
		'sizes'      => $sizes,
		'min_width'  => ! empty( $w['skip_small_images'] ) ? (int) ( $w['min_image_width'] ?? 0 ) : null,
		'min_height' => ! empty( $w['skip_small_images'] ) ? (int) ( $w['min_image_height'] ?? 0 ) : null,
		'quality'    => isset( $w['quality'] ) ? (int) $w['quality'] : null,
	);
}

/**
 * Easy Watermark (published posts of type "watermark", settings as JSON).
 *
 * @return array|null
 */
function wmguru_migration_read_easy_watermark() {
	$posts = get_posts(
		array(
			'post_type'   => 'watermark',
			'post_status' => 'publish',
			'numberposts' => 5,
		)
	);
	if ( ! $posts ) {
		return null;
	}

	$layers = array();
	$sizes  = array();
	foreach ( $posts as $post ) {
		$p = json_decode( (string) $post->post_content, true );
		if ( ! is_array( $p ) || empty( $p['type'] ) ) {
			continue;
		}
		$offset = isset( $p['offset'] ) && is_array( $p['offset'] ) ? $p['offset'] : array();
		$ox     = isset( $offset['x'] ) && is_array( $offset['x'] ) ? $offset['x'] : array();
		$oy     = isset( $offset['y'] ) && is_array( $offset['y'] ) ? $offset['y'] : array();
		$common = array(
			'position' => (string) ( $p['alignment'] ?? 'center' ),
			'opacity'  => (int) ( $p['opacity'] ?? 100 ),
			'margin'   => max( wmguru_migration_margin( $ox['value'] ?? 0, $ox['unit'] ?? 'px' ), wmguru_migration_margin( $oy['value'] ?? 0, $oy['unit'] ?? 'px' ) ),
			'rotation' => (int) ( $p['text_angle'] ?? 0 ),
		);

		if ( 'text' === $p['type'] && '' !== trim( (string) ( $p['text'] ?? '' ) ) ) {
			$layers['text'] = $layers['text'] ?? wmguru_migration_text_layer(
				$common + array(
					'text'      => (string) $p['text'],
					'color'     => (string) ( $p['text_color'] ?? '#000000' ),
					'px'        => (int) ( $p['text_size'] ?? 24 ),
					'width_pct' => 0,
				)
			);
		} elseif ( 'image' === $p['type'] && ! empty( $p['attachment_id'] ) && wp_attachment_is_image( (int) $p['attachment_id'] ) ) {
			$scaling            = (string) ( $p['scaling_mode'] ?? 'none' );
			$common['rotation'] = 0;
			$layers['image']    = $layers['image'] ?? wmguru_migration_image_layer(
				$common + array(
					'attachment_id' => (int) $p['attachment_id'],
					'mode'          => 'none' === $scaling ? 'natural' : 'percent',
					'value'         => in_array( $scaling, array( 'fit_to_width', 'fit_to_height' ), true ) ? (float) ( $p['scale'] ?? 100 ) : 100.0,
				)
			);
		}
		if ( ! empty( $p['image_sizes'] ) && is_array( $p['image_sizes'] ) ) {
			$sizes = array_merge( $sizes, array_map( 'strval', $p['image_sizes'] ) );
		}
	}

	return array(
		'layers'     => array_values( $layers ),
		'sizes'      => array_values( array_unique( $sizes ) ),
		'min_width'  => null,
		'min_height' => null,
		'quality'    => null,
	);
}

/**
 * Ultimate Watermark 2 (published posts of type "ultimate_watermark", settings in post meta).
 *
 * @return array|null
 */
function wmguru_migration_read_ultimate_watermark() {
	$posts = get_posts(
		array(
			'post_type'   => 'ultimate_watermark',
			'post_status' => 'publish',
			'numberposts' => 5,
		)
	);
	if ( ! $posts ) {
		return null;
	}

	$layers  = array();
	$sizes   = array();
	$quality = null;
	foreach ( $posts as $post ) {
		$m = static function ( $key, $default ) use ( $post ) {
			$value = get_post_meta( $post->ID, $key, true );
			return '' === $value || false === $value ? $default : $value;
		};
		if ( '0' === (string) $m( 'active', '1' ) ) {
			continue;
		}
		$common = array(
			'position' => (string) $m( 'watermark_position', 'bottom-right' ),
			'opacity'  => (int) $m( 'watermark_opacity', 50 ),
			'margin'   => max( wmguru_migration_margin( $m( 'watermark_offset_x', 0 ), $m( 'watermark_offset_unit', 'px' ) ), wmguru_migration_margin( $m( 'watermark_offset_y', 0 ), $m( 'watermark_offset_unit', 'px' ) ) ),
			'rotation' => (int) $m( 'watermark_rotation', 0 ),
		);
		$size_type = (string) $m( 'watermark_size_type', (string) $m( 'watermark_scale_mode', 'original' ) );
		$percent   = (float) $m( 'watermark_scale_percentage', $m( 'watermark_scale', 80 ) );

		if ( 'image' === $m( 'watermark_type', 'text' ) ) {
			$id = (int) $m( 'watermark_image_id', 0 );
			if ( $id && wp_attachment_is_image( $id ) && ! isset( $layers['image'] ) ) {
				$layers['image'] = wmguru_migration_image_layer(
					$common + array(
						'attachment_id' => $id,
						'mode'          => in_array( $size_type, array( 'scaled', 'scale' ), true ) ? 'percent' : ( 'custom' === $size_type ? 'fixed' : 'natural' ),
						'value'         => in_array( $size_type, array( 'scaled', 'scale' ), true ) ? $percent : (int) $m( 'watermark_custom_width', $m( 'watermark_width', 0 ) ),
					)
				);
			}
		} elseif ( ! isset( $layers['text'] ) && '' !== trim( (string) $m( 'watermark_text', '' ) ) ) {
			$layers['text'] = wmguru_migration_text_layer(
				$common + array(
					'text'      => (string) $m( 'watermark_text', '' ),
					'color'     => (string) $m( 'watermark_color', '#000000' ),
					'px'        => (int) $m( 'watermark_font_size', 24 ),
					'width_pct' => 0,
				)
			);
		}
		$post_sizes = maybe_unserialize( $m( 'watermark_sizes', array() ) );
		if ( is_array( $post_sizes ) ) {
			$sizes = array_merge( $sizes, array_map( 'strval', $post_sizes ) );
		}
		if ( null === $quality && '' !== (string) $m( 'watermark_quality', '' ) ) {
			$quality = (int) $m( 'watermark_quality', 90 );
		}
	}

	return array(
		'layers'     => array_values( $layers ),
		'sizes'      => array_values( array_unique( $sizes ) ),
		'min_width'  => null,
		'min_height' => null,
		'quality'    => $quality,
	);
}

/**
 * Plugins with settings Filigrane can import, plus what it found.
 *
 * @return array<string, array> slug => plugin info + 'source', 'active', 'watermarked', 'backups'.
 */
function wmguru_migration_sources() {
	static $found = null;
	if ( null !== $found ) {
		return $found;
	}
	$found   = array();
	$readers = array(
		'image-watermark'    => 'wmguru_migration_read_image_watermark',
		'easy-watermark'     => 'wmguru_migration_read_easy_watermark',
		'ultimate-watermark' => 'wmguru_migration_read_ultimate_watermark',
	);
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$uploads = wmguru_uploads();

	foreach ( wmguru_migration_plugins() as $slug => $plugin ) {
		$source = call_user_func( $readers[ $slug ] );
		if ( ! $source || ! $source['layers'] ) {
			continue;
		}
		$found[ $slug ] = $plugin + array(
			'source'      => $source,
			'active'      => is_plugin_active( $plugin['file'] ),
			'watermarked' => wmguru_migration_watermarked_ids( $plugin['marker'], true ),
			'backups'     => $uploads && is_dir( $uploads['basedir'] . '/' . $plugin['backup_dir'] ),
		);
	}
	return $found;
}

/**
 * Images the other plugin already wrote a watermark into.
 *
 * @param string $meta_key  Its marker.
 * @param bool   $count_only Return the count instead of the IDs.
 * @return int|int[]
 */
function wmguru_migration_watermarked_ids( $meta_key, $count_only = false ) {
	global $wpdb;
	if ( $count_only ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one count on the settings page.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value NOT IN ('', '0', 'a:0:{}')", $meta_key ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- runs once, on import.
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value NOT IN ('', '0', 'a:0:{}')", $meta_key ) ) );
}

/**
 * Filigrane settings with the source's layers, sizes and limits. Whether
 * watermarks are on is left as it was, so the result can be checked in the
 * preview first.
 *
 * @param array $source Normalized source.
 * @return array
 */
function wmguru_migration_apply( array $source ) {
	$settings = wmguru_get_settings();

	$text  = null;
	$image = null;
	foreach ( $source['layers'] as $layer ) {
		if ( 'text' === $layer['type'] && ! $text ) {
			$text = $layer;
		} elseif ( 'image' === $layer['type'] && ! $image ) {
			$image = $layer;
		}
	}
	$off_text             = wmguru_default_layer( 'text' );
	$off_text['enabled']  = false;
	$settings['layers']   = array( $text ? $text : $off_text, $image ? $image : wmguru_default_layer( 'image' ) );

	$sizes = array_values( array_intersect( array_keys( wmguru_available_sizes() ), (array) $source['sizes'] ) );
	if ( $sizes ) {
		$settings['sizes'] = $sizes;
	}
	if ( null !== $source['min_width'] ) {
		$settings['min_width'] = (int) $source['min_width'];
	}
	if ( null !== $source['min_height'] ) {
		$settings['min_height'] = (int) $source['min_height'];
	}
	if ( $source['quality'] ) {
		$settings['quality'] = (int) $source['quality'];
	}
	return wmguru_sanitize_settings( $settings );
}

/**
 * Imports one plugin's settings.
 */
function wmguru_handle_migration() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'filigrane' ) );
	}
	check_admin_referer( 'wmguru_migrate' );

	$slug    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
	$sources = wmguru_migration_sources();
	$back    = admin_url( 'upload.php?page=wmguru' );

	if ( isset( $_POST['dismiss'] ) ) {
		update_option( 'wmguru_migration_dismissed', 1, false );
		wp_safe_redirect( $back );
		exit;
	}
	if ( ! isset( $sources[ $slug ] ) ) {
		wp_safe_redirect( $back );
		exit;
	}

	update_option( WMGURU_OPTION, wmguru_migration_apply( $sources[ $slug ]['source'] ) );

	$excluded = 0;
	if ( ! empty( $_POST['exclude_watermarked'] ) ) {
		foreach ( wmguru_migration_watermarked_ids( $sources[ $slug ]['marker'] ) as $id ) {
			if ( 'attachment' === get_post_type( $id ) && ! get_post_meta( $id, '_wmguru_exclude', true ) ) {
				update_post_meta( $id, '_wmguru_exclude', 1 );
				++$excluded;
			}
		}
	}

	update_option(
		'wmguru_migration_done',
		array(
			'source'   => $slug,
			'time'     => time(),
			'excluded' => $excluded,
		),
		false
	);
	wp_safe_redirect( add_query_arg( 'wmguru_migrated', $slug, $back ) );
	exit;
}
add_action( 'admin_post_wmguru_migrate', 'wmguru_handle_migration' );

/**
 * @param array $layer Filigrane layer.
 * @return string One line describing it, plain text.
 */
function wmguru_migration_layer_text( array $layer ) {
	$positions = wmguru_positions();
	$where     = isset( $positions[ $layer['position'] ] ) ? $positions[ $layer['position'] ] : $layer['position'];
	if ( 'text' === $layer['type'] ) {
		/* translators: 1: watermark text, 2: position, 3: opacity percentage. */
		return sprintf( __( 'Text "%1$s", %2$s, %3$d%% opacity', 'filigrane' ), $layer['text'], $where, $layer['opacity'] );
	}
	$title = get_the_title( (int) $layer['attachment_id'] );
	/* translators: 1: image title, 2: position, 3: opacity percentage. */
	return sprintf( __( 'Logo "%1$s", %2$s, %3$d%% opacity', 'filigrane' ), '' !== $title ? $title : '#' . (int) $layer['attachment_id'], $where, $layer['opacity'] );
}

/**
 * The "Moving from another plugin?" card, or the follow-up after an import.
 */
function wmguru_render_migration() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only, after a redirect.
	$migrated = isset( $_GET['wmguru_migrated'] ) ? sanitize_key( wp_unslash( $_GET['wmguru_migrated'] ) ) : '';
	$plugins  = wmguru_migration_plugins();

	if ( $migrated && isset( $plugins[ $migrated ] ) ) {
		$done   = get_option( 'wmguru_migration_done', array() );
		$plugin = $plugins[ $migrated ];
		$found  = wmguru_migration_sources();
		$info   = isset( $found[ $migrated ] ) ? $found[ $migrated ] : array( 'backups' => false );
		echo '<div class="notice notice-success inline wmguru-migrated"><p><strong>';
		/* translators: %s: plugin name. */
		echo esc_html( sprintf( __( 'Settings imported from %s.', 'filigrane' ), $plugin['name'] ) ) . '</strong></p><ol>';
		echo '<li>' . esc_html__( 'Check the live preview and the sizes below. Positions and sizes are converted as closely as possible, but the two plugins measure them differently.', 'filigrane' ) . '</li>';
		if ( wmguru_is_enabled() ) {
			echo '<li>' . esc_html__( 'Watermarks are already on, so visitors see the imported watermark from now on.', 'filigrane' ) . '</li>';
		} else {
			echo '<li>' . esc_html__( 'Switch on “Show watermarked images on the front end” and save.', 'filigrane' ) . '</li>';
		}
		/* translators: %s: plugin name. */
		echo '<li>' . esc_html( sprintf( __( 'Deactivate %s, so new uploads are not watermarked twice.', 'filigrane' ), $plugin['name'] ) ) . '</li></ol>';
		if ( ! empty( $done['excluded'] ) ) {
			/* translators: 1: number of images, 2: plugin name. */
			echo '<p>' . esc_html( sprintf( _n( '%1$d image that %2$s had already watermarked is now set to “Do not watermark”, so it does not get a second watermark.', '%1$d images that %2$s had already watermarked are now set to “Do not watermark”, so they do not get a second watermark.', (int) $done['excluded'], 'filigrane' ), (int) $done['excluded'], $plugin['name'] ) ) . '</p>';
		}
		if ( ! empty( $info['backups'] ) ) {
			/* translators: %s: plugin name. */
			echo '<p>' . esc_html( sprintf( __( '%s kept backups of the original files. If you want your clean originals back, remove its watermarks with its own tool before you deactivate it; then untick “Do not watermark” on those images so Filigrane covers them.', 'filigrane' ), $plugin['name'] ) ) . '</p>';
		}
		echo '</div>';
		return;
	}

	if ( get_option( 'wmguru_migration_dismissed' ) ) {
		return;
	}
	$sources = wmguru_migration_sources();
	if ( ! $sources ) {
		return;
	}

	echo '<div class="wmguru-card wmguru-migrate"><h2>' . esc_html__( 'Moving from another watermark plugin?', 'filigrane' ) . '</h2>';
	foreach ( $sources as $slug => $info ) {
		/* translators: %s: plugin name. */
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><h3>' . esc_html( sprintf( __( 'Settings found from %s', 'filigrane' ), $info['name'] ) ) . ( $info['active'] ? ' <span class="wmguru-badge wmguru-badge--warn">' . esc_html__( 'active', 'filigrane' ) . '</span>' : '' ) . '</h3><ul class="wmguru-migrate-list">';
		foreach ( $info['source']['layers'] as $layer ) {
			echo '<li>' . esc_html( wmguru_migration_layer_text( $layer ) ) . '</li>';
		}
		$sizes = array_values( array_intersect( array_keys( wmguru_available_sizes() ), (array) $info['source']['sizes'] ) );
		if ( $sizes ) {
			/* translators: %s: list of image sizes. */
			echo '<li>' . esc_html( sprintf( __( 'Sizes: %s', 'filigrane' ), implode( ', ', $sizes ) ) ) . '</li>';
		}
		echo '</ul>';
		/* translators: %s: plugin name. */
		echo '<p class="description">' . esc_html( sprintf( __( '%s writes the watermark into the image files. Filigrane never changes your files: it serves watermarked copies and keeps the originals as they are. Importing replaces Filigrane\'s current watermark settings. It does not switch watermarks on; if they are on already, the imported watermark is used straight away.', 'filigrane' ), $info['name'] ) ) . '</p>';
		if ( $info['watermarked'] ) {
			echo '<p><label><input type="checkbox" name="exclude_watermarked" value="1" checked="checked" /> ';
			/* translators: 1: number of images, 2: plugin name. */
			echo esc_html( sprintf( _n( 'Set the %1$d image %2$s already watermarked to “Do not watermark”, so it does not get a second watermark', 'Set the %1$d images %2$s already watermarked to “Do not watermark”, so they do not get a second watermark', $info['watermarked'], 'filigrane' ), $info['watermarked'], $info['name'] ) ) . '</label></p>';
		}
		wp_nonce_field( 'wmguru_migrate' );
		echo '<input type="hidden" name="action" value="wmguru_migrate" /><input type="hidden" name="source" value="' . esc_attr( $slug ) . '" />';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Import these settings', 'filigrane' ) . '</button> ';
		echo '<button type="submit" class="button-link" name="dismiss" value="1">' . esc_html__( 'Not now, hide this', 'filigrane' ) . '</button></p></form>';
	}
	echo '</div>';
}
