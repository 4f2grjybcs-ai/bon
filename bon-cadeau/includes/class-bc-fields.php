<?php
/**
 * Field definitions: which data can be placed on the voucher.
 *
 * "auto"   fields are computed by the plugin (but can be overridden in the form).
 * "manual" fields are typed by you when generating a voucher.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BC_Fields {

	/**
	 * Built-in fields.
	 *
	 * @return array key => [ label, type, sample, input ]
	 */
	public static function builtin() {
		return array(
			'code'            => array(
				'label'  => __( 'Code unique', 'bon-cadeau' ),
				'type'   => 'auto',
				'sample' => 'BC-7KQ2-M9XA',
				'input'  => 'text',
			),
			'numero'          => array(
				'label'  => __( 'Numéro du bon', 'bon-cadeau' ),
				'type'   => 'auto',
				'sample' => '0042',
				'input'  => 'text',
			),
			'date_emission'   => array(
				'label'  => __( "Date d'émission", 'bon-cadeau' ),
				'type'   => 'auto',
				'sample' => date_i18n( get_option( 'date_format' ) ),
				'input'  => 'date',
			),
			'date_expiration' => array(
				'label'  => __( "Date d'expiration", 'bon-cadeau' ),
				'type'   => 'auto',
				'sample' => date_i18n( get_option( 'date_format' ), strtotime( '+12 months' ) ),
				'input'  => 'date',
			),
			'valeur'          => array(
				'label'       => __( 'Valeur', 'bon-cadeau' ),
				'type'        => 'manual',
				'sample'      => '50',
				'placeholder' => __( 'Ex. : 50 ou « Massage 1h »', 'bon-cadeau' ),
				'input'  => 'text',
			),
			'beneficiaire'    => array(
				'label'  => __( 'Bénéficiaire', 'bon-cadeau' ),
				'type'   => 'manual',
				'sample' => 'Marie Dupont',
				'input'  => 'text',
			),
			'offert_par'      => array(
				'label'  => __( 'Offert par', 'bon-cadeau' ),
				'type'   => 'manual',
				'sample' => 'Paul',
				'input'  => 'text',
			),
			'prestation'      => array(
				'label'  => __( 'Prestation / produit', 'bon-cadeau' ),
				'type'   => 'manual',
				'sample' => 'Massage 1h',
				'input'  => 'text',
			),
			'message'         => array(
				'label'  => __( 'Message personnalisé', 'bon-cadeau' ),
				'type'   => 'manual',
				'sample' => 'Joyeux anniversaire ! Profite bien de ce moment.',
				'input'  => 'textarea',
			),
		);
	}

	/**
	 * All fields (built-in + custom fields defined in the template settings).
	 */
	public static function all() {
		$fields   = self::builtin();
		$template = BC_Template::get();
		foreach ( $template['custom_fields'] as $custom ) {
			$fields[ $custom['key'] ] = array(
				'label'  => $custom['label'],
				'type'   => 'manual',
				'sample' => $custom['label'],
				'input'  => 'text',
			);
		}
		return $fields;
	}

	/**
	 * Field keys referenced as {placeholders} in the given zones.
	 */
	public static function used_in_zones( array $zones ) {
		$used = array();
		foreach ( $zones as $zone ) {
			if ( preg_match_all( '/\{([a-z0-9_]+)\}/', $zone['text'], $m ) ) {
				foreach ( $m[1] as $key ) {
					$used[ $key ] = true;
				}
			}
		}
		return array_keys( $used );
	}

	/** Currency signs recognised next to a placeholder in a zone text. */
	const CURRENCY_SIGNS = '€|\\$|£|EUR|CHF|SFr\\.|Fr\\.';

	/**
	 * Replace {placeholders} with values.
	 *
	 * A currency sign written next to a placeholder ("{valeur} €", "CHF {valeur}") is
	 * replaced by the currency chosen in the settings, and only kept when the value is
	 * a number: "50" gives "CHF 50", "Massage 1h" gives "Massage 1h".
	 *
	 * @param array|null $currency [ 'symbol' => 'CHF', 'position' => 'before'|'after' ], defaults to the template settings.
	 */
	public static function replace( $text, array $values, $currency = null ) {
		if ( null === $currency ) {
			$currency = self::currency();
		}
		$sign = '(?:' . self::CURRENCY_SIGNS . ')';
		return preg_replace_callback(
			'/(?:(?<![\p{L}\p{N}])(' . $sign . ')\s*)?\{([a-z0-9_]+)\}(?:\s*(' . $sign . ')(?![\p{L}\p{N}]))?/u',
			function ( $m ) use ( $values, $currency ) {
				$value    = isset( $values[ $m[2] ] ) ? (string) $values[ $m[2] ] : '';
				$has_sign = '' !== $m[1] || '' !== ( $m[3] ?? '' );
				return ( $has_sign && self::is_amount( $value ) ) ? self::money( $value, $currency ) : $value;
			},
			$text
		);
	}

	/**
	 * Currency settings from the template.
	 */
	public static function currency() {
		$t = BC_Template::get();
		return array(
			'symbol'   => $t['currency'],
			'position' => $t['currency_position'],
		);
	}

	/**
	 * "50" → "CHF 50" (or "50 CHF").
	 */
	public static function money( $value, $currency = null ) {
		$currency = $currency ? $currency : self::currency();
		$value    = trim( (string) $value );
		if ( '' === $currency['symbol'] ) {
			return $value;
		}
		return 'after' === $currency['position'] ? $value . ' ' . $currency['symbol'] : $currency['symbol'] . ' ' . $value;
	}

	/**
	 * True for "50", "50,00", "1 250.5"…
	 */
	public static function is_amount( $value ) {
		return (bool) preg_match( '/^\s*\d[\d\s\x{00A0}\x{202F}]*(?:[.,]\d+)?\s*$/u', (string) $value );
	}

	/**
	 * Sample values used for the live preview in the editor.
	 */
	public static function samples() {
		$out = array();
		foreach ( self::all() as $key => $field ) {
			$out[ $key ] = $field['sample'];
		}
		return $out;
	}
}
