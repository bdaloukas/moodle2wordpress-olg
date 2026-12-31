<?php
/**
 * Provides validation and cleaning helpers for internal REST API calls.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * External API validation and cleaning helpers.
 */
class MmoGame_External_Api {
	/**
	 * Validate incoming parameters against a REST schema description.
	 *
	 * @param mixed $description Parameter description object.
	 * @param mixed $params Incoming parameter values.
	 * @return mixed Validated and cleaned values.
	 */
	public static function validate_parameters( $description, $params ) {
		return self::clean_by_description( $description, $params, 'parameters' );
	}

	/**
	 * Clean a value according to its parameter description.
	 *
	 * @param mixed  $description Parameter description.
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return mixed Cleaned value.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is not an integer.
	 */
	private static function clean_by_description( $description, $value, string $path ) {
		if ( $description instanceof MmoGame_External_Function_Parameters
			|| $description instanceof MmoGame_External_Single_Structure ) {
			return self::clean_single_structure( $description, $value, $path );
		}
		if ( $description instanceof MmoGame_External_Multiple_Structure ) {
			return self::clean_multiple_structure( $description, $value, $path );
		}
		if ( $description instanceof MmoGame_External_Value ) {
			return self::clean_external_value( $description, $value, $path );
		}
		throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Invalid parameter description at ' . $path . '.' ) );
	}

	/**
	 * Clean a single structure parameter.
	 *
	 * @param mixed  $description Structure description.
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return array Cleaned structure.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is not an integer.
	 */
	private static function clean_single_structure( $description, $value, string $path ): array {
		if ( ! is_array( $value ) ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Expected object/array at ' . $path . '.' ) );
		}
		$clean = array();
		foreach ( $description->keys as $name => $childdescription ) {
			$required = property_exists( $childdescription, 'required' ) ? $childdescription->required : MMOGAME_VALUE_IS_REQUIRED;
			$hasvalue = array_key_exists( $name, $value );
			if ( ! $hasvalue ) {
				if ( MMOGAME_VALUE_IS_DEFAULT === $required ) {
					$clean[ $name ] = property_exists( $childdescription, 'default_value' )
						? $childdescription->default_value : ( $childdescription->defaultvalue ?? $childdescription->default ?? null );
					continue;
				}
				if ( MMOGAME_VALUE_IS_OPTIONAL === $required ) {
					continue;
				}
				throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Missing required parameter: ' . $path . '.' . $name . '.' ) );
			}
			$clean[ $name ] = self::clean_by_description(
				$childdescription,
				$value[ $name ],
				$path . '.' . $name
			);
		}
		return $clean;
	}

	/**
	 * Clean a multiple structure parameter.
	 *
	 * @param mixed  $description Multiple structure description.
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return array Cleaned list of structures.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is not an integer.
	 */
	private static function clean_multiple_structure( $description, $value, string $path ): array {
		if ( ! is_array( $value ) ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Expected array at ' . $path . '.' ) );
		}
		$clean = array();
		foreach ( $value as $key => $item ) {
			if ( ! is_int( $key ) && ! ctype_digit( (string) $key ) ) {
				throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Expected numeric array key at ' . $path . '.' ) );
			}
			$clean[] = self::clean_by_description(
				$description->content,
				$item,
				$path . '[' . (string) $key . ']'
			);
		}
		return $clean;
	}

	/**
	 * Clean a scalar REST value.
	 *
	 * @param mixed  $description Value description.
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return mixed Cleaned value.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is not an integer.
	 */
	private static function clean_external_value( $description, $value, string $path ) {
		if ( null === $value ) {
			if ( $description->allownull ) {
				return null;
			}
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Null value is not allowed at ' . $path . '.' ) );
		}
		switch ( $description->type ) {
			case MMOGAME_TYPE_INT:
				return self::clean_int( $value, $path );
			case MMOGAME_TYPE_FLOAT:
				return self::clean_float( $value, $path );
			case MMOGAME_TYPE_ALPHA:
				return self::clean_string_by_regex( $value, '/^[A-Za-z]+$/', $path, 'letters only' );
			case MMOGAME_TYPE_ALPHANUM:
				return self::clean_string_by_regex( $value, '/^[A-Za-z0-9_-]*$/', $path, 'letters and numbers only' );
			case MMOGAME_TYPE_ALPHANUMEXT:
				return self::clean_string_by_regex( $value, '/^[A-Za-z0-9_-]*$/', $path, 'letters, numbers, underscore and hyphen only' );
			case MMOGAME_TYPE_TEXT:
				return self::clean_text( $value, $path );
			case MMOGAME_TYPE_RAW:
				return self::clean_raw( $value, $path );
			default:
				throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Unsupported parameter type at ' . $path . '.' ) );
		}
	}
	/**
	 * Clean and validate an integer value.
	 *
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return int Cleaned integer value.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is not an integer.
	 */
	private static function clean_int( $value, string $path ): int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}
		if ( is_float( $value ) && floor( $value ) === $value ) {
			return (int) $value;
		}
		if ( is_string( $value ) && preg_match( '/^-?\d+$/', $value ) ) {
			return (int) $value;
		}
		throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Expected integer at ' . $path . '.' ) );
	}

	/**
	 * Clean and validate a floating-point value.
	 *
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return float Cleaned floating-point value.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is not numeric.
	 */
	private static function clean_float( $value, string $path ): float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}
		if ( is_string( $value ) ) {
			$value = trim( $value );
			if ( is_numeric( $value ) ) {
				return (float) $value;
			}
		}
		throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Expected float at ' . $path . '.' ) );
	}
	/**
	 * Clean and validate a string using a regular expression.
	 *
	 * @param mixed  $value Submitted value.
	 * @param string $regex Regular expression used for validation.
	 * @param string $path Parameter path for error messages.
	 * @param string $expected Description of the expected value.
	 * @return string Cleaned string value.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value does not match the expression.
	 */
	private static function clean_string_by_regex( $value, string $regex, string $path, string $expected ): string {
		$value = self::scalar_to_string( $value, $path );
		$value = trim( self::wp_unslash_deep( $value ) );
		if ( ! preg_match( $regex, $value ) ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Invalid value at ' . $path . '; expected ' . $expected . '.' ) );
		}
		return $value;
	}
	/**
	 * Clean a text value using WordPress text sanitization when available.
	 *
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return string Cleaned text value.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is not scalar.
	 */
	private static function clean_text( $value, string $path ): string {
		$value = self::scalar_to_string( $value, $path );
		$value = self::wp_unslash_deep( $value );
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}
		$value = wp_strip_all_tags( $value );
		$value = preg_replace( '/[\r\n\t ]+/', ' ', $value );
		return trim( (string) $value );
	}
	/**
	 * Clean a raw string value while rejecting unsafe control characters.
	 *
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return string Cleaned raw string value.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value contains invalid control characters.
	 */
	private static function clean_raw( $value, string $path ): string {
		$value = self::scalar_to_string( $value, $path );
		$value = self::wp_unslash_deep( $value );
		if ( preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value ) ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Invalid control character at ' . $path . '.' ) );
		}
		return (string) $value;
	}

	/**
	 * Clean a comma-separated list of integer values.
	 *
	 * @param mixed  $value      : Raw value.
	 * @param string $path       : Parameter path used in error messages.
	 * @param int    $maxitems   : Maximum allowed number of items.
	 * @param bool   $allowempty : Whether an empty list is allowed.
	 * @throws  MmoGame_Invalid_Parameter_Exception  : Invalid parameter exception.
	 * @return array List of integers.
	 */
	public static function clean_int_list( $value, string $path, int $maxitems = 1000, bool $allowempty = false ): array {
		$value = self::scalar_to_string( $value, $path );
		$value = trim( self::wp_unslash_deep( $value ) );
		if ( '' === $value ) {
			if ( $allowempty ) {
				return array();
			}
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Missing value at ' . $path . '.' ) );
		}
		if ( ! preg_match( '/^\d+(,\d+)*$/', $value ) ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Expected comma-separated positive integers at ' . $path . '.' ) );
		}
		$items = array_map( 'intval', explode( ',', $value ) );
		if ( count( $items ) > $maxitems ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Too many values at ' . $path . '.' ) );
		}
		foreach ( $items as $item ) {
			if ( $item <= 0 ) {
				throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Invalid integer value at ' . $path . '.' ) );
			}
		}
		return $items;
	}

	/**
	 * Cleans and validates a comma-separated list of non-negative integers.
	 *
	 * @param mixed  $value      : Raw input value.
	 * @param string $path       : Parameter path used in validation errors.
	 * @param int    $maxitems   : Maximum allowed number of items.
	 * @param bool   $allowempty : Whether an empty value is allowed.
	 * @return array<int, int>   : Validated integer list.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is invalid.
	 */
	public static function clean_nonnegative_int_list( $value, string $path, int $maxitems = 20, bool $allowempty = false ): array {
		$value = self::scalar_to_string( $value, $path );
		$value = trim( self::wp_unslash_deep( $value ) );
		if ( '' === $value ) {
			if ( $allowempty ) {
				return array();
			}
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Missing value at ' . $path . '.' ) );
		}
		if ( ! preg_match( '/^\d+(,\d+)*$/', $value ) ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Expected comma-separated non-negative integers at ' . $path . '.' ) );
		}
		$items = array_map( 'intval', explode( ',', $value ) );
		if ( count( $items ) > $maxitems ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Too many values at ' . $path . '.' ) );
		}
		foreach ( $items as $item ) {
			if ( $item < 0 ) {
				throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Invalid integer value at ' . $path . '.' ) );
			}
		}
		return $items;
	}

	/**
	 * Ensures that two arrays contain the same number of items.
	 *
	 * @param array  $left First array.
	 * @param array  $right Second array.
	 * @param string $leftname Name of the first parameter for error messages.
	 * @param string $rightname Name of the second parameter for error messages.
	 * @return void
	 * @throws MmoGame_Invalid_Parameter_Exception When the arrays have different lengths.
	 */
	public static function require_same_count( array $left, array $right, string $leftname, string $rightname ): void {
		if ( count( $left ) !== count( $right ) ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html( $leftname . ' must have the same number of items as ' . $rightname . '.' ) );
		}
	}
	/**
	 * Convert a scalar value to a string.
	 *
	 * @param mixed  $value Submitted value.
	 * @param string $path Parameter path for error messages.
	 * @return string String representation of the scalar value.
	 * @throws MmoGame_Invalid_Parameter_Exception When the value is not scalar.
	 */
	private static function scalar_to_string( $value, string $path ): string {
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		throw new MmoGame_Invalid_Parameter_Exception( esc_html( 'Expected scalar value at ' . $path . '.' ) );
	}
	/**
	 * Remove slashes from a value using WordPress helpers when available.
	 *
	 * @param mixed $value Submitted value.
	 * @return mixed Unslashed value.
	 */
	private static function wp_unslash_deep( $value ) {
		if ( function_exists( 'wp_unslash' ) ) {
			return wp_unslash( $value );
		}
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}

	/**
	 * Clean a comma-separated list of session keys.
	 *
	 * @param string $value Raw value.
	 * @param string $fieldname Field name for error messages.
	 * @return array<string> Cleaned session keys.
	 * @throws MmoGame_Invalid_Parameter_Exception  : Invalid parameter Exception.
	 */
	protected static function clean_sessionkey_list( string $value, string $fieldname = 'sessionkeys' ): array {
		$value = trim( $value );
		if ( '' === $value ) {
			return array();
		}
		if ( ! preg_match( '/^[A-Za-z0-9]+(?:,[A-Za-z0-9]+)*$/', $value ) ) {
			throw new MmoGame_Invalid_Parameter_Exception(
				esc_html( $fieldname . ' must be a comma-separated list of session keys.' )
			);
		}
		$items = explode( ',', $value );
		foreach ( $items as $item ) {
			if ( '' === $item || strlen( $item ) > 128 ) {
				throw new MmoGame_Invalid_Parameter_Exception(
					esc_html( $fieldname . ' contains an invalid session key.' )
				);
			}
		}
		return $items;
	}
}
