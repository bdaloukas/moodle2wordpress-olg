<?php
/** Live Moodle defaults and reviewed WordPress validation. */
defined( 'ABSPATH' ) || exit;
final class MmoGame_WordSearch_Options {
    public const MODES = ['split'=>[1,9], 'alone'=>[1,1], 'aduel'=>[1,1], 'splitrace'=>[2,8], 'cooperative'=>[2,8], 'splitrelay'=>[2,8], 'splitteamrace'=>[4,8]];
    public const DEFAULTS = ['words' => 4, 'directions' => 3, 'seats' => 2];
    public const VALUES = ['words'=>[1,2,3,4,5,6,7,8], 'directions'=>[2,3,8]];
    public static function minimum(string $mode, int $seats): int {
        return match ($mode) {
            'cooperative', 'splitrelay' => $seats,
            'splitteamrace' => (int)ceil($seats / 2),
            default => 1,
        };
    }
    public static function grouped(string $mode): bool {
        return in_array($mode,['splitrace','cooperative','splitrelay','splitteamrace'],true);
    }
    public static function get(string $mode,string $raw=''): array {
        if (!isset(self::MODES[$mode])) { throw new InvalidArgumentException('Unknown WordSearch mode'); }
        $saved=$raw==='' ? new stdClass() : json_decode($raw,false,8,JSON_THROW_ON_ERROR);
        if (!$saved instanceof stdClass || array_diff_key((array)$saved,self::DEFAULTS)) {
            throw new InvalidArgumentException('Unknown WordSearch option');
        }
        [$min,$max]=self::MODES[$mode];
        $values=self::DEFAULTS;
        $values['seats']=min($max,max($min,2));
        foreach (self::VALUES+['seats'=>range($min,$max)] as $key=>$allowed) {
            $value=property_exists($saved,$key)?$saved->$key:$values[$key];
            if (!in_array($value,$allowed,true)) { throw new InvalidArgumentException('Invalid WordSearch option'); }
            $values[$key]=$value;
        }
        $values['words']=max($values['words'],self::minimum($mode,$values['seats']));
        return $values;
    }
    public static function valid_count(string $mode,array $options,int $count): bool {
        return $mode==='split' ? $count>=1 && $count<=self::MODES[$mode][1] : $count===$options['seats'];
    }
}
