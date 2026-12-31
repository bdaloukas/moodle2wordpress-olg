<?php
/**
 * Provides multiple-structure parameter definitions for REST calls.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines a REST parameter that contains multiple structured values.
 */
class MmoGame_External_Multiple_Structure {
	/**
	 * The content.
	 *
	 * @var mixes $content
	 */
	public $content;
	/**
	 * The description.
	 *
	 * @var string $description
	 */
	public string $description;
	/**
	 * The description.
	 *
	 * @var int $required
	 */
	public int $required;
	/**
	 * The defaultvalue.
	 *
	 * @var mixed $defaultvalue
	 */
	public $defaultvalue;

	/**
	 * Creates the REST schema description object.
	 *
	 * @param mixed  $content        : The content.
	 * @param string $description   : The description.
	 * @param int    $required         : MMOGAME_VALUE_IS_REQUIRED if it is required.
	 * @param mixed  $defaultvalue   : The defaultvalue.
	 */
	public function __construct(
		$content = null,
		$description = '',
		$required = MMOGAME_VALUE_IS_REQUIRED,
		$defaultvalue = null
	) {
		$this->content     = $content;
		$this->description = (string) $description;
		$this->required    = null === $required ? MMOGAME_VALUE_IS_REQUIRED : $required;
		$this->defaultvalue = $defaultvalue;
	}
}
