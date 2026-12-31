<?php
/** Minimal WordPress platform functions for CLI-only isolated engine tests. */
if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags($text, $remove_breaks=false) {
        $text=preg_replace('@<(script|style)[^>]*?>.*?</\1>@si','',$text);
        $text=strip_tags($text);
        return trim($remove_breaks?preg_replace('/[\r\n\t ]+/',' ',$text):$text);
    }
}
if (!function_exists('wp_rand')) {
    function wp_rand($min=0,$max=PHP_INT_MAX) { return random_int($min,$max); }
}
