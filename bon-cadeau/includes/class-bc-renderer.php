<?php
/**
 * Draws the text zones onto the background image (GD + FreeType)
 * and wraps the result into a single-page PDF.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BC_Renderer {

	/** Line height, as a multiple of the font size (must match assets/admin.css). */
	const LINE_HEIGHT = 1.3;

	/**
	 * Render the voucher.
	 *
	 * @param string $background Absolute path to the background image.
	 * @param array  $zones      Template zones.
	 * @param array  $values     Field values (key => string).
	 * @return GdImage|resource|WP_Error
	 */
	public static function render( $background, array $zones, array $values, $text_only_ratio = null ) {
		if ( ! function_exists( 'imagettftext' ) ) {
			return new WP_Error( 'bc_gd', __( "L'extension PHP GD avec FreeType est requise.", 'bon-cadeau' ) );
		}
		if ( $text_only_ratio ) {
			// Text only, on white, for printing onto a pre-printed voucher: same width as the
			// visual (so font sizes match), height from the real card ratio (no distortion).
			$size = @getimagesize( $background );
			$img  = $size ? imagecreatetruecolor( $size[0], max( 1, (int) round( $size[0] * $text_only_ratio ) ) ) : false;
			if ( $img ) {
				imagefill( $img, 0, 0, imagecolorallocate( $img, 255, 255, 255 ) );
			}
		} else {
			$img = self::load_image( $background );
		}
		if ( ! $img ) {
			return new WP_Error( 'bc_image', __( 'Impossible de lire le visuel du bon cadeau.', 'bon-cadeau' ) );
		}
		$w = imagesx( $img );
		$h = imagesy( $img );

		imagealphablending( $img, true );
		imagesavealpha( $img, true );

		foreach ( $zones as $zone ) {
			$text = BC_Fields::replace( $zone['text'], $values );
			if ( $zone['uppercase'] ) {
				$text = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text );
			}
			if ( '' === trim( $text ) ) {
				continue;
			}
			self::draw_zone( $img, $w, $h, $zone, $text );
		}
		return $img;
	}

	private static function draw_zone( $img, $img_w, $img_h, array $zone, $text ) {
		$font    = BC_Fonts::path( $zone['font'] );
		$size_px = (float) $zone['size'];
		$size_pt = $size_px * 0.75; // GD renders at 96 dpi: 1pt = 4/3 px.
		$box_x   = $img_w * $zone['x'] / 100;
		$box_y   = $img_h * $zone['y'] / 100;
		$box_w   = $img_w * $zone['w'] / 100;
		$lh      = $size_px * self::LINE_HEIGHT;

		list( $r, $g, $b ) = sscanf( $zone['color'], '#%02x%02x%02x' );
		$color             = imagecolorallocate( $img, $r, $g, $b );

		// Font ascent / descent in px, used to vertically centre each line in its line box (like CSS).
		$asc_box = imagettfbbox( $size_pt, 0, $font, 'ÉÀHdlf|' );
		$des_box = imagettfbbox( $size_pt, 0, $font, 'gjpqy|' );
		$ascent  = -$asc_box[7];
		$descent = $des_box[1];

		if ( ! empty( $zone['fit'] ) ) {
			// Shrink the font so that each line fits the zone width without wrapping.
			$lines = preg_split( '/\r\n|\r|\n/', $text );
			$max_w = 0;
			foreach ( $lines as $line ) {
				$bbox  = imagettfbbox( $size_pt, 0, $font, $line );
				$max_w = max( $max_w, $bbox[2] - $bbox[0] );
			}
			if ( $max_w > $box_w ) {
				$ratio    = max( 0.3, $box_w / $max_w );
				$new_lh   = $lh * $ratio;
				$box_y   += ( $lh - $new_lh ) / 2; // Keep the first line vertically centred where it was.
				$size_pt *= $ratio;
				$lh       = $new_lh;
				$ascent  *= $ratio;
				$descent *= $ratio;
			}
		} else {
			$lines = self::wrap( $text, $font, $size_pt, $box_w );
		}
		foreach ( $lines as $i => $line ) {
			$bbox   = imagettfbbox( $size_pt, 0, $font, $line );
			$line_w = $bbox[2] - $bbox[0];
			switch ( $zone['align'] ) {
				case 'center':
					$x = $box_x + ( $box_w - $line_w ) / 2;
					break;
				case 'right':
					$x = $box_x + $box_w - $line_w;
					break;
				default:
					$x = $box_x;
			}
			$x       -= $bbox[0];
			$baseline = $box_y + $i * $lh + ( $lh - ( $ascent + $descent ) ) / 2 + $ascent;
			imagettftext( $img, $size_pt, 0, (int) round( $x ), (int) round( $baseline ), $color, $font, $line );
		}
	}

	/**
	 * Word-wrap text to the zone width (explicit line breaks are kept).
	 */
	public static function wrap( $text, $font, $size_pt, $max_w ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $paragraph ) {
			$words = preg_split( '/ +/', trim( $paragraph ) );
			$line  = '';
			foreach ( $words as $word ) {
				$try  = '' === $line ? $word : $line . ' ' . $word;
				$bbox = imagettfbbox( $size_pt, 0, $font, $try );
				if ( '' !== $line && ( $bbox[2] - $bbox[0] ) > $max_w ) {
					$out[] = $line;
					$line  = $word;
				} else {
					$line = $try;
				}
			}
			$out[] = $line;
		}
		return $out;
	}

	private static function load_image( $path ) {
		$info = @getimagesize( $path );
		if ( ! $info ) {
			return false;
		}
		switch ( $info[2] ) {
			case IMAGETYPE_JPEG:
				$src = @imagecreatefromjpeg( $path );
				break;
			case IMAGETYPE_PNG:
				$src = @imagecreatefrompng( $path );
				break;
			case IMAGETYPE_GIF:
				$src = @imagecreatefromgif( $path );
				break;
			case IMAGETYPE_WEBP:
				$src = function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $path ) : false;
				break;
			default:
				$src = false;
		}
		if ( ! $src ) {
			return false;
		}
		if ( ! imageistruecolor( $src ) ) {
			imagepalettetotruecolor( $src );
		}
		return $src;
	}

	/**
	 * Save a rendered image as PNG.
	 */
	public static function save_png( $img, $path ) {
		return imagepng( $img, $path, 6 );
	}

	/**
	 * Build a single-page PDF embedding the image.
	 *
	 * @param string $png_path Rendered voucher PNG.
	 * @return string|false PDF binary.
	 */
	public static function pdf_from_png( $png_path ) {
		return self::pdf_from_pngs( array( $png_path ) );
	}

	/**
	 * Build a PDF with one page per image (JPEG, quality 92).
	 * Each page keeps its image ratio, longest side = A4 long side (842pt).
	 *
	 * @param string[] $png_paths Rendered voucher PNGs.
	 * @return string|false PDF binary.
	 */
	public static function pdf_from_pngs( array $png_paths, array $layout = null ) {
		// Objects 1 (catalog) and 2 (page tree) are written last, once the page list is known.
		$objects = array( 1 => '', 2 => '' );
		$kids    = array();
		foreach ( $png_paths as $png_path ) {
			// A path to a PNG, or an image already in memory.
			$src = is_string( $png_path ) ? @imagecreatefrompng( $png_path ) : $png_path;
			if ( ! $src ) {
				return false;
			}
			$w = imagesx( $src );
			$h = imagesy( $src );

			// Flatten transparency on white before JPEG encoding.
			$flat = imagecreatetruecolor( $w, $h );
			imagefill( $flat, 0, 0, imagecolorallocate( $flat, 255, 255, 255 ) );
			imagecopy( $flat, $src, 0, 0, 0, 0, $w, $h );
			imagedestroy( $src );

			if ( $layout ) {
				// Lossless (PNG data): blank areas stay pure white, so nothing is printed there.
				$image = self::png_stream( $flat, $w );
			} else {
				ob_start();
				imagejpeg( $flat, null, 92 );
				$image = array( '/Filter /DCTDecode', ob_get_clean() );
			}
			imagedestroy( $flat );

			if ( $layout ) {
				// Exact physical placement (PDF origin is bottom-left).
				$page_w  = $layout['page_w'];
				$page_h  = $layout['page_h'];
				$bottom  = $page_h - $layout['y'] - $layout['h'];
				$content = sprintf( 'q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q', $layout['w'], $layout['h'], $layout['x'], $bottom );
				if ( ! empty( $layout['border'] ) ) {
					// Test page: dashed outline of the voucher edges.
					$content .= sprintf( "\nq 0.6 G 0.5 w [4 3] 0 d %.2F %.2F %.2F %.2F re S Q", $layout['x'], $bottom, $layout['w'], $layout['h'] );
				}
			} else {
				$scale   = 842 / max( $w, $h );
				$page_w  = round( $w * $scale, 2 );
				$page_h  = round( $h * $scale, 2 );
				$content = sprintf( 'q %.2F 0 0 %.2F 0 0 cm /Im1 Do Q', $page_w, $page_h );
			}

			$page_id    = count( $objects ) + 1;
			$kids[]     = $page_id . ' 0 R';
			$objects[]  = sprintf( '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im1 %d 0 R >> >> /Contents %d 0 R >>', $page_w, $page_h, $page_id + 1, $page_id + 2 );
			$objects[]  = sprintf( "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 %s /Length %d >>\nstream\n%s\nendstream", $w, $h, $image[0], strlen( $image[1] ), $image[1] );
			$objects[]  = sprintf( "<< /Length %d >>\nstream\n%s\nendstream", strlen( $content ), $content );
		}
		if ( ! $kids ) {
			return false;
		}
		$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $objects as $id => $obj ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= $id . " 0 obj\n" . $obj . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offsets as $off ) {
			$pdf .= sprintf( "%010d 00000 n \n", $off );
		}
		$pdf .= 'trailer << /Size ' . ( count( $objects ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
		return $pdf;
	}

	/**
	 * Image data for a PDF from GD, using the PNG's own compressed data (FlateDecode
	 * with PNG predictors), which PDF readers decode natively.
	 *
	 * @return array [ filter/params, data ]
	 */
	private static function png_stream( $img, $w ) {
		imagesavealpha( $img, false );
		ob_start();
		imagepng( $img, null, 6 );
		$png  = ob_get_clean();
		$data = '';
		$pos  = 8; // Skip the PNG signature.
		while ( $pos < strlen( $png ) ) {
			$len  = unpack( 'N', substr( $png, $pos, 4 ) )[1];
			$type = substr( $png, $pos + 4, 4 );
			if ( 'IDAT' === $type ) {
				$data .= substr( $png, $pos + 8, $len );
			}
			$pos += 12 + $len;
		}
		return array( sprintf( '/Filter /FlateDecode /DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns %d >>', $w ), $data );
	}
}
