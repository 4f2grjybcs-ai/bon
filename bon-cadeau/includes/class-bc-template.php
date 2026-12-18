<?php
/**
 * Voucher template: background image + text zones + settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BC_Template {

	const OPTION = 'bon_cadeau_template';

	public static function defaults() {
		return array(
			'image_id'        => 0,
			'code_prefix'     => 'BC-',
			'validity_months' => 12,
			'currency'          => 'CHF',
			'currency_position' => 'before',
			// Printing the text only onto pre-printed vouchers.
			'print_width_mm'    => 0, // 0 = automatic (210 mm wide, height from the visual's ratio).
			'print_height_mm'   => 0,
			'print_paper'       => 'card', // card | a4p | a4l.
			'print_offset_x'    => 0,
			'print_offset_y'    => 0,
			'custom_fields'   => array(),
			'email_subject'   => __( 'Votre bon cadeau', 'bon-cadeau' ),
			'email_body'      => __( "Bonjour {beneficiaire},\n\nVous trouverez ci-joint votre bon cadeau d'une valeur de {valeur} CHF.\nCode : {code} — valable jusqu'au {date_expiration}.\n\nÀ très bientôt !", 'bon-cadeau' ),
			'zones'           => array(
				self::zone( array( 'text' => '{valeur} CHF', 'x' => 55, 'y' => 30, 'w' => 40, 'size' => 90, 'font' => 'dejavu-sans-bold', 'align' => 'center' ) ),
				self::zone( array( 'text' => 'Offert à {beneficiaire}', 'x' => 55, 'y' => 50, 'w' => 40, 'size' => 36, 'align' => 'center' ) ),
				self::zone( array( 'text' => 'De la part de {offert_par}', 'x' => 55, 'y' => 58, 'w' => 40, 'size' => 30, 'align' => 'center' ) ),
				self::zone( array( 'text' => "Code : {code}\nValable jusqu'au {date_expiration}", 'x' => 55, 'y' => 80, 'w' => 40, 'size' => 24, 'align' => 'center' ) ),
			),
		);
	}

	/**
	 * Normalised zone with defaults.
	 */
	public static function zone( array $z = array() ) {
		$z = wp_parse_args(
			$z,
			array(
				'id'        => 'z' . wp_generate_password( 6, false, false ),
				'text'      => '{valeur}',
				'x'         => 10,
				'y'         => 10,
				'w'         => 40,
				'size'      => 40,
				'font'      => 'dejavu-sans',
				'color'     => '#222222',
				'align'     => 'left',
				'uppercase' => false,
			)
		);
		// "Fit on one line": on by default for the value zone (its text length varies: "50" or "Massage duo 1h").
		$fit = array_key_exists( 'fit', $z ) ? ! empty( $z['fit'] ) : false !== strpos( (string) $z['text'], '{valeur}' );
		return array(
			'id'        => preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $z['id'] ),
			'text'      => sanitize_textarea_field( (string) $z['text'] ),
			'x'         => self::clamp( (float) $z['x'], 0, 100 ),
			'y'         => self::clamp( (float) $z['y'], 0, 100 ),
			'w'         => self::clamp( (float) $z['w'], 1, 100 ),
			'size'      => self::clamp( (float) $z['size'], 4, 1000 ),
			'font'      => sanitize_key( $z['font'] ),
			'color'     => sanitize_hex_color( $z['color'] ) ? sanitize_hex_color( $z['color'] ) : '#222222',
			'align'     => in_array( $z['align'], array( 'left', 'center', 'right' ), true ) ? $z['align'] : 'left',
			'uppercase' => ! empty( $z['uppercase'] ),
			'fit'       => $fit,
		);
	}

	private static function mm( $v, $min, $max ) {
		return round( max( $min, min( $max, (float) str_replace( ',', '.', (string) $v ) ) ), 1 );
	}

	/**
	 * Physical layout for printing the text onto a pre-printed voucher, in PDF points.
	 *
	 * @return array|false [ page_w, page_h, x, y, w, h, card_w_mm, card_h_mm ] (x, y from the top-left corner).
	 */
	public static function print_layout( array $t = null ) {
		$t    = $t ? $t : self::get();
		$path = self::image_path( $t );
		$size = $path ? @getimagesize( $path ) : false;
		if ( ! $size ) {
			return false;
		}
		$ratio  = $size[1] / $size[0];
		$card_w = $t['print_width_mm'] > 0 ? $t['print_width_mm'] : ( $t['print_height_mm'] > 0 ? $t['print_height_mm'] / $ratio : 210 );
		$card_h = $t['print_height_mm'] > 0 ? $t['print_height_mm'] : $card_w * $ratio;
		$pt     = 72 / 25.4;
		switch ( $t['print_paper'] ) {
			case 'a4p':
				$page = array( 210, 297 );
				break;
			case 'a4l':
				$page = array( 297, 210 );
				break;
			default:
				$page = array( $card_w, $card_h );
		}
		return array(
			'page_w'    => $page[0] * $pt,
			'page_h'    => $page[1] * $pt,
			'x'         => $t['print_offset_x'] * $pt,
			'y'         => $t['print_offset_y'] * $pt,
			'w'         => $card_w * $pt,
			'h'         => $card_h * $pt,
			'card_w_mm' => round( $card_w, 1 ),
			'card_h_mm' => round( $card_h, 1 ),
		);
	}

	private static function clamp( $v, $min, $max ) {
		return round( max( $min, min( $max, $v ) ), 3 );
	}

	public static function get() {
		$t = get_option( self::OPTION );
		if ( ! is_array( $t ) ) {
			$t = self::defaults();
		}
		$t          = wp_parse_args( $t, self::defaults() );
		$t['zones'] = array_map( array( __CLASS__, 'zone' ), (array) $t['zones'] );
		return $t;
	}

	/**
	 * Sanitize and save raw input from the editor form.
	 */
	public static function save( array $input ) {
		$t = self::get();

		$t['image_id']        = absint( $input['image_id'] ?? 0 );
		$t['code_prefix']     = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $input['code_prefix'] ?? '' ) );
		$t['validity_months'] = max( 0, absint( $input['validity_months'] ?? 12 ) );
		$t['currency']          = mb_substr( sanitize_text_field( $input['currency'] ?? '' ), 0, 10 );
		$t['currency_position'] = 'after' === ( $input['currency_position'] ?? '' ) ? 'after' : 'before';
		$t['print_width_mm']    = self::mm( $input['print_width_mm'] ?? 0, 0, 1000 );
		$t['print_height_mm']   = self::mm( $input['print_height_mm'] ?? 0, 0, 1000 );
		$t['print_paper']       = in_array( $input['print_paper'] ?? '', array( 'card', 'a4p', 'a4l' ), true ) ? $input['print_paper'] : 'card';
		$t['print_offset_x']    = self::mm( $input['print_offset_x'] ?? 0, -100, 100 );
		$t['print_offset_y']    = self::mm( $input['print_offset_y'] ?? 0, -100, 100 );
		$t['email_subject']   = sanitize_text_field( $input['email_subject'] ?? '' );
		$t['email_body']      = sanitize_textarea_field( $input['email_body'] ?? '' );

		// Custom fields: one label per line.
		$t['custom_fields'] = array();
		$builtin            = BC_Fields::builtin();
		$lines              = preg_split( '/\r\n|\r|\n/', (string) ( $input['custom_fields'] ?? '' ) );
		foreach ( $lines as $line ) {
			$label = sanitize_text_field( $line );
			if ( '' === $label ) {
				continue;
			}
			$key = str_replace( '-', '_', sanitize_title( remove_accents( $label ) ) );
			if ( '' === $key || isset( $builtin[ $key ] ) ) {
				continue;
			}
			$t['custom_fields'][ $key ] = array(
				'key'   => $key,
				'label' => $label,
			);
		}
		$t['custom_fields'] = array_values( $t['custom_fields'] );

		$zones = json_decode( (string) ( $input['zones'] ?? '[]' ), true );
		if ( is_array( $zones ) ) {
			$t['zones'] = array_values( array_map( array( __CLASS__, 'zone' ), array_filter( $zones, 'is_array' ) ) );
		}

		update_option( self::OPTION, $t, false );
		return $t;
	}

	/**
	 * Absolute path of the background image (full size), or ''.
	 */
	public static function image_path( array $t = null ) {
		$t = $t ? $t : self::get();
		if ( ! $t['image_id'] ) {
			return '';
		}
		$path = get_attached_file( $t['image_id'] );
		// WP >= 5.3 may scale big images; prefer the original upload.
		if ( function_exists( 'wp_get_original_image_path' ) ) {
			$original = wp_get_original_image_path( $t['image_id'] );
			if ( $original && file_exists( $original ) ) {
				$path = $original;
			}
		}
		return ( $path && file_exists( $path ) ) ? $path : '';
	}

	public static function image_url( array $t = null ) {
		$t = $t ? $t : self::get();
		if ( ! $t['image_id'] ) {
			return '';
		}
		if ( function_exists( 'wp_get_original_image_url' ) ) {
			$url = wp_get_original_image_url( $t['image_id'] );
			if ( $url ) {
				return $url;
			}
		}
		return (string) wp_get_attachment_url( $t['image_id'] );
	}
}
