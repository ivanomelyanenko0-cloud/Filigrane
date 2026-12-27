<?php
/**
 * Watermarked copies made ahead of time: in the background right after an
 * upload, for the whole Media Library with a progress bar, and on request
 * from the Media Library. Shows in the Media Library list whether an
 * image's copies are ready.
 *
 * Nothing here changes an original file: copies go to the cache only, and
 * anything not prepared ahead is still made on first view as before.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- after upload ---------- */

/**
 * Queues the copies of a new or edited image once WordPress has made its
 * sizes. Runs a few seconds later through WP-Cron, off the upload request.
 *
 * @param array $metadata      Attachment metadata.
 * @param int   $attachment_id Attachment ID.
 * @return array
 */
function wmguru_queue_warm_after_upload( $metadata, $attachment_id ) {
	$settings = wmguru_get_settings();
	if ( ! empty( $settings['enabled'] ) && ! empty( $settings['warm_on_upload'] ) && wp_attachment_is_image( $attachment_id ) && ! wp_next_scheduled( 'wmguru_warm_attachment', array( (int) $attachment_id ) ) ) {
		wp_schedule_single_event( time() + 10, 'wmguru_warm_attachment', array( (int) $attachment_id ) );
	}
	return $metadata;
}
add_filter( 'wp_generate_attachment_metadata', 'wmguru_queue_warm_after_upload', 100, 2 );

/**
 * @param int $attachment_id Attachment ID.
 */
function wmguru_warm_attachment_job( $attachment_id ) {
	if ( get_post( (int) $attachment_id ) ) {
		wmguru_warm_attachment( (int) $attachment_id );
	}
}
add_action( 'wmguru_warm_attachment', 'wmguru_warm_attachment_job' );

/* ---------- the whole library ---------- */

/**
 * @return int Images Filigrane can watermark.
 */
function wmguru_library_count() {
	global $wpdb;
	$mimes = array_keys( wmguru_get_file_handlers() );
	if ( ! $mimes ) {
		return 0;
	}
	$in = implode( ', ', array_fill( 0, count( $mimes ), '%s' ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- IN list built from %s placeholders; one count per click.
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ($in)", $mimes ) );
	// phpcs:enable
}

/**
 * The next images to prepare, newest first, below a cursor. The cursor is
 * an ID, so uploads made while the run is going do not shift the pages.
 *
 * @param int $before Only IDs below this; 0 to start from the newest.
 * @param int $limit  How many.
 * @return int[]
 */
function wmguru_library_batch( $before, $limit ) {
	global $wpdb;
	$mimes = array_keys( wmguru_get_file_handlers() );
	if ( ! $mimes ) {
		return array();
	}
	$in     = implode( ', ', array_fill( 0, count( $mimes ), '%s' ) );
	$before = $before > 0 ? (int) $before : PHP_INT_MAX;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- IN list built from %s placeholders; paged by ID.
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ($in) AND ID < %d ORDER BY ID DESC LIMIT %d", array_merge( $mimes, array( $before, max( 1, (int) $limit ) ) ) ) ) );
	// phpcs:enable
}

/**
 * One step of "Prepare all images": as many images as fit in the time budget.
 *
 * @param int $before  Cursor from the previous step, 0 to start.
 * @param int $seconds Time budget.
 * @return array{images:int,generated:int,cached:int,skipped:int,failed:int,next:int,done:bool}
 */
function wmguru_warm_library_step( $before, $seconds = 10 ) {
	$start  = microtime( true );
	$totals = array(
		'images'    => 0,
		'generated' => 0,
		'cached'    => 0,
		'skipped'   => 0,
		'failed'    => 0,
		'next'      => (int) $before,
		'done'      => false,
	);
	while ( microtime( true ) - $start < $seconds ) {
		$batch = wmguru_library_batch( $totals['next'], 10 );
		if ( ! $batch ) {
			$totals['done'] = true;
			break;
		}
		foreach ( $batch as $id ) {
			foreach ( wmguru_warm_attachment( $id ) as $k => $v ) {
				$totals[ $k ] += $v;
			}
			++$totals['images'];
			$totals['next'] = $id;
			if ( microtime( true ) - $start >= $seconds ) {
				break 2;
			}
		}
	}
	return $totals;
}

/**
 * AJAX: one step of the library run; the browser calls it again until done.
 */
function wmguru_ajax_warm_library() {
	wmguru_ajax_guard();

	if ( ! wmguru_is_enabled() ) {
		wp_send_json_error( array( 'message' => __( 'Turn watermarking on and save first.', 'filigrane' ) ) );
	}
	$before = isset( $_POST['before'] ) ? absint( $_POST['before'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in wmguru_ajax_guard().
	$step   = wmguru_warm_library_step( $before );

	if ( ! $before ) {
		$step['total'] = wmguru_library_count();
	}
	wp_send_json_success( $step );
}
add_action( 'wp_ajax_wmguru_warm_library', 'wmguru_ajax_warm_library' );

/* ---------- Media Library ---------- */

/**
 * Where one image stands.
 *
 * @param int $attachment_id Attachment ID.
 * @return array{state: string, ready: int, total: int} state: off, excluded, none, ready, partial, pending.
 */
function wmguru_attachment_status( $attachment_id ) {
	$out = array(
		'state' => 'off',
		'ready' => 0,
		'total' => 0,
	);
	if ( ! wmguru_is_enabled() ) {
		return $out;
	}
	if ( get_post_meta( $attachment_id, '_wmguru_exclude', true ) ) {
		$out['state'] = 'excluded';
		return $out;
	}
	$uploads = wmguru_uploads();
	if ( ! $uploads ) {
		$out['state'] = 'none';
		return $out;
	}

	foreach ( wmguru_attachment_rels( $attachment_id ) as $rel ) {
		$src     = $uploads['basedir'] . '/' . $rel;
		$profile = is_file( $src ) ? wmguru_watermark_profile_for( $attachment_id, $rel ) : null;
		if ( ! $profile ) {
			continue;
		}
		++$out['total'];
		$dest = wmguru_cache_file_path( wmguru_profile_key( $profile ), $rel );
		if ( file_exists( $dest ) && filemtime( $dest ) >= filemtime( $src ) ) {
			++$out['ready'];
		}
	}

	if ( ! $out['total'] ) {
		$out['state'] = 'none';
	} elseif ( $out['ready'] === $out['total'] ) {
		$out['state'] = 'ready';
	} elseif ( $out['ready'] ) {
		$out['state'] = 'partial';
	} else {
		$out['state'] = 'pending';
	}
	return $out;
}

/**
 * @param array $columns Media list columns.
 * @return array
 */
function wmguru_media_columns( $columns ) {
	$columns['wmguru'] = __( 'Watermark', 'filigrane' );
	return $columns;
}
add_filter( 'manage_media_columns', 'wmguru_media_columns' );

/**
 * @param string $column        Column name.
 * @param int    $attachment_id Attachment ID.
 */
function wmguru_media_column( $column, $attachment_id ) {
	if ( 'wmguru' !== $column ) {
		return;
	}
	if ( ! wmguru_get_file_handler( (string) get_post_mime_type( $attachment_id ) ) ) {
		echo '<span class="wmguru-status wmguru-status--none">' . esc_html__( 'Not an image Filigrane handles', 'filigrane' ) . '</span>';
		return;
	}
	$status = wmguru_attachment_status( $attachment_id );
	switch ( $status['state'] ) {
		case 'off':
			$text = __( 'Watermarks are off', 'filigrane' );
			break;
		case 'excluded':
			$text = __( 'Set to “Do not watermark”', 'filigrane' );
			break;
		case 'none':
			$text = __( 'No size gets a watermark', 'filigrane' );
			break;
		case 'ready':
			$text = __( 'Ready', 'filigrane' );
			break;
		case 'partial':
			/* translators: 1: sizes ready, 2: sizes that get a watermark. */
			$text = sprintf( __( '%1$d of %2$d sizes ready', 'filigrane' ), $status['ready'], $status['total'] );
			break;
		default:
			$text = __( 'Made on first view', 'filigrane' );
	}
	echo '<span class="wmguru-status wmguru-status--' . esc_attr( $status['state'] ) . '">' . esc_html( $text ) . '</span>';
}
add_action( 'manage_media_custom_column', 'wmguru_media_column', 10, 2 );

/**
 * @param array $actions Bulk actions.
 * @return array
 */
function wmguru_media_bulk_actions( $actions ) {
	if ( current_user_can( 'manage_options' ) && wmguru_is_enabled() ) {
		$actions['wmguru_prepare'] = __( 'Prepare watermarked copies', 'filigrane' );
	}
	return $actions;
}
add_filter( 'bulk_actions-upload', 'wmguru_media_bulk_actions' );

/**
 * Prepares the selected images for up to 20 seconds.
 *
 * @param string $redirect Redirect URL.
 * @param string $action   Bulk action.
 * @param int[]  $ids      Attachment IDs.
 * @return string
 */
function wmguru_media_handle_bulk( $redirect, $action, $ids ) {
	if ( 'wmguru_prepare' !== $action || ! current_user_can( 'manage_options' ) ) {
		return $redirect;
	}
	$start = microtime( true );
	$done  = 0;
	$made  = 0;
	foreach ( array_map( 'absint', (array) $ids ) as $id ) {
		if ( microtime( true ) - $start > 20 ) {
			break;
		}
		$counts = wmguru_warm_attachment( $id );
		$made  += $counts['generated'];
		++$done;
	}
	return add_query_arg(
		array(
			'wmguru_prepared' => $done,
			'wmguru_made'     => $made,
			'wmguru_left'     => count( (array) $ids ) - $done,
		),
		$redirect
	);
}
add_filter( 'handle_bulk_actions-upload', 'wmguru_media_handle_bulk', 10, 3 );

/**
 * Result of the bulk action.
 */
function wmguru_media_bulk_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only, after core's bulk action redirect.
	if ( ! isset( $_GET['wmguru_prepared'] ) ) {
		return;
	}
	$done = absint( $_GET['wmguru_prepared'] );
	$made = isset( $_GET['wmguru_made'] ) ? absint( $_GET['wmguru_made'] ) : 0;
	$left = isset( $_GET['wmguru_left'] ) ? absint( $_GET['wmguru_left'] ) : 0;
	// phpcs:enable
	/* translators: 1: images, 2: copies made. */
	$text = sprintf( _n( '%1$d image prepared, %2$d watermarked copies made.', '%1$d images prepared, %2$d watermarked copies made.', $done, 'filigrane' ), $done, $made );
	if ( $left ) {
		/* translators: %d: images not reached. */
		$text .= ' ' . sprintf( _n( 'Time ran out before %d image; run it again for the rest.', 'Time ran out before %d images; run it again for the rest.', $left, 'filigrane' ), $left );
	}
	echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
}
add_action( 'admin_notices', 'wmguru_media_bulk_notice' );

/**
 * Column styles on the Media Library list.
 *
 * @param string $hook Admin page hook suffix.
 */
function wmguru_media_list_styles( $hook ) {
	if ( 'upload.php' !== $hook ) {
		return;
	}
	wp_register_style( 'wmguru-media', false, array(), WMGURU_VERSION );
	wp_enqueue_style( 'wmguru-media' );
	wp_add_inline_style( 'wmguru-media', '.fixed .column-wmguru{width:10%}.wmguru-status--ready{color:#008a20}.wmguru-status--partial,.wmguru-status--pending{color:#50575e}.wmguru-status--off,.wmguru-status--none,.wmguru-status--excluded{color:#787c82}' );
}
add_action( 'admin_enqueue_scripts', 'wmguru_media_list_styles' );
