<?php
/**
 * Placement that looks at the picture: the quietest spot for a mark, and
 * whether the area under it is light or dark.
 *
 * Works on a small greyscale copy of the image (a grid of brightness values
 * a driver returns), so it costs the same for a thumbnail and a large photo.
 * It is plain arithmetic on this server; nothing is sent anywhere.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Spots the automatic position chooses from, in order of preference when
 * several are equally quiet. The centre is left out: that is where the
 * subject usually is.
 *
 * @return string[]
 */
function wmguru_auto_position_order() {
	return array( 'br', 'bl', 'tr', 'tl', 'bc', 'tc', 'mr', 'ml' );
}

/**
 * The part of the brightness grid under a box given in image pixels.
 *
 * @param array $grid  array( 'w', 'h', 'rows' ), rows of 0..255 values.
 * @param int   $img_w Image width.
 * @param int   $img_h Image height.
 * @param int[] $box   array( x, y, width, height ) in image pixels.
 * @return array[] Rows of values, at least 2 x 2 where the grid allows it.
 */
function wmguru_grid_region( $grid, $img_w, $img_h, $box ) {
	$range = static function ( $start, $length, $size, $cells ) {
		$from = (int) floor( $start * $cells / max( 1, $size ) );
		$to   = (int) ceil( ( $start + $length ) * $cells / max( 1, $size ) );
		$from = max( 0, min( $cells - 2, $from ) );
		$to   = max( $from + 2, min( $cells, $to ) );
		return array( $from, $to - $from );
	};

	list( $x, $w ) = $range( $box[0], $box[2], $img_w, $grid['w'] );
	list( $y, $h ) = $range( $box[1], $box[3], $img_h, $grid['h'] );

	$out = array();
	foreach ( array_slice( $grid['rows'], $y, $h ) as $row ) {
		$out[] = array_slice( $row, $x, $w );
	}
	return $out;
}

/**
 * How busy an area is: variety of tones (entropy), detail (difference
 * between neighbours) and contrast (standard deviation).
 *
 * @param array[] $rows Rows of 0..255 values.
 * @return float 0 for a flat colour, up to 1.
 */
function wmguru_busyness( $rows ) {
	$count = 0;
	$sum   = 0;
	$sq    = 0;
	$edges = 0;
	$pairs = 0;
	$bins  = array_fill( 0, 16, 0 );

	foreach ( $rows as $y => $row ) {
		foreach ( $row as $x => $value ) {
			++$count;
			$sum += $value;
			$sq  += $value * $value;
			++$bins[ $value >> 4 ];
			if ( isset( $row[ $x + 1 ] ) ) {
				$edges += abs( $value - $row[ $x + 1 ] );
				++$pairs;
			}
			if ( isset( $rows[ $y + 1 ][ $x ] ) ) {
				$edges += abs( $value - $rows[ $y + 1 ][ $x ] );
				++$pairs;
			}
		}
	}
	if ( ! $count ) {
		return 1.0;
	}

	$entropy = 0.0;
	foreach ( $bins as $n ) {
		if ( $n ) {
			$p        = $n / $count;
			$entropy -= $p * log( $p, 2 );
		}
	}
	$mean      = $sum / $count;
	$deviation = sqrt( max( 0, $sq / $count - $mean * $mean ) );

	return 0.35 * $entropy / 4 + 0.4 * min( 1, ( $pairs ? $edges / $pairs : 0 ) / 32 ) + 0.25 * min( 1, $deviation / 64 );
}

/**
 * The quietest of the preset spots for a mark of this size.
 *
 * @param array   $grid    Brightness grid.
 * @param int     $img_w   Image width.
 * @param int     $img_h   Image height.
 * @param int[]   $dims    Mark width and height.
 * @param int     $margin  Margin in px.
 * @param int[][] $placed  Boxes of marks already drawn.
 * @param string[] $taken  Positions other layers are set to.
 * @return string Position key.
 */
function wmguru_quietest_position( $grid, $img_w, $img_h, $dims, $margin, $placed = array(), $taken = array() ) {
	$best  = '';
	$score = INF;

	foreach ( wmguru_auto_position_order() as $position ) {
		list( $x, $y ) = wmguru_layout_position( $position, $img_w, $img_h, $dims[0], $dims[1], $margin );

		$busy = wmguru_busyness( wmguru_grid_region( $grid, $img_w, $img_h, array( $x, $y, $dims[0], $dims[1] ) ) );
		// Steps of 0.05: a hair's breadth must not send the sizes of one photo to different corners.
		$busy = round( $busy * 20 ) / 20;

		if ( in_array( $position, $taken, true ) ) {
			$busy += 2;
		}
		foreach ( $placed as $box ) {
			if ( $x < $box[0] + $box[2] && $box[0] < $x + $dims[0] && $y < $box[1] + $box[3] && $box[1] < $y + $dims[1] ) {
				$busy += 2;
				break;
			}
		}
		if ( $busy < $score ) {
			$score = $busy;
			$best  = $position;
		}
	}

	return $best;
}

/**
 * Whether black stands out more than white on an area: the usual contrast
 * ratio, computed from the average luminance.
 *
 * @param array[] $rows Rows of 0..255 values.
 * @return bool
 */
function wmguru_is_light_area( $rows ) {
	$sum   = 0.0;
	$count = 0;
	foreach ( $rows as $row ) {
		foreach ( $row as $value ) {
			$c    = $value / 255;
			$sum += $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			++$count;
		}
	}
	// (L + 0.05) / 0.05 against 1.05 / (L + 0.05): equal at L = 0.179.
	return $count && $sum / $count > 0.179;
}
