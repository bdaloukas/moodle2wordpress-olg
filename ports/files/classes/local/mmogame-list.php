<?php
/**
 * List-key validation shared by the WordPress game adapters.
 *
 * @package OctopusLearningGames
 * @license GPL-2.0-or-later
 */
defined( 'ABSPATH' ) || exit;

/**
 * Check whether the keys are consecutive integers starting at zero, in order.
 *
 * @param array $values The array to check.
 * @return bool Whether the array is a list (including an empty array).
 */
function mmogame_has_list_keys( array $values ): bool {
    $expected = 0;
    foreach ( $values as $key => $unused ) {
        if ( $key !== $expected ) {
            return false;
        }
        ++$expected;
    }
    return true;
}
