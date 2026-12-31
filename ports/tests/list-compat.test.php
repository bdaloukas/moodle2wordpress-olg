<?php
// Compare the plugin's WordPress-compatible function with PHP 8.1 native semantics.
define('ABSPATH', __DIR__);
require_once $argv[1] . '/classes/local/mmogame-list.php';
$cases = [
    [[], true],
    [[null, false, 0, 'x', NAN, ['key'=>'value']], true],
    [[0=>'a', 1=>'b'], true],
    [[1=>'a'], false],
    [[0=>'a', 2=>'c'], false],
    [[1=>'b', 0=>'a'], false],
    [[-1=>'a', 0=>'b'], false],
    [['01'=>'a'], false],
    [['key'=>'a'], false],
    [['0'=>'a', '1'=>'b'], true],
    [[0=>'a', 'key'=>'b'], false],
];
$reordered = ['a', 'b', 'c'];
unset($reordered[1]);
$reordered[1] = 'b';
$cases[] = [$reordered, false];
foreach ($cases as $index => [$array, $expected]) {
    if (mmogame_has_list_keys($array) !== $expected || array_is_list($array) !== $expected) {
        throw new RuntimeException('Unexpected list-key result at case ' . $index);
    }
}
try {
    mmogame_has_list_keys('not an array');
    throw new RuntimeException('Expected a TypeError');
} catch (TypeError $e) {
    // Match the native function's typed array parameter.
}
echo "PASS: WordPress list-key compatibility (12 cases and type guard)\n";
