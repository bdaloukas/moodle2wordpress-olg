<?php
/** Live Moodle defaults and reviewed WordPress validation. */
defined( 'ABSPATH' ) || exit;
final class MmoGame_Snakes_Options {
    public const MODES = ['split'=>[1,9], 'alone'=>[1,1], 'aduel'=>[1,1], 'splitrace'=>[2,8], 'cooperative'=>[2,8], 'splitrelay'=>[2,8], 'splitteamrace'=>[4,8]];
    public const DEFAULTS = [
        'seats' => 2, 'board' => 4, 'rules' => 1, 'goalrule' => 1, 'placement' => 0, 'limit' => 0,
        'cols' => 6, 'rows' => 6, 'links' => 'L2-25,S4-23,L8-18,S16-20,L19-29,S27-33',
        'insets' => '0,0,0,0', 'picture' => '',
    ];
    public const VALUES = [
        'board'=>[0,1,2,3,4], 'rules'=>[1,2], 'goalrule'=>[1,2], 'placement'=>[0,1,2],
        'limit'=>[0,10,15,20,30,50], 'cols'=>[3,4,5,6,7,8,9,10,11,12], 'rows'=>[3,4,5,6,7,8,9,10,11,12],
    ];
    public static function get(string $mode,string $raw=''): array {
        if (!isset(self::MODES[$mode])) { throw new InvalidArgumentException('Unknown Snakes mode'); }
        $saved = $raw === '' ? new stdClass() : json_decode($raw,false,8,JSON_THROW_ON_ERROR);
        if (!$saved instanceof stdClass || array_diff_key((array)$saved,self::DEFAULTS)) {
            throw new InvalidArgumentException('Unknown Snakes option');
        }
        [$min,$max] = self::MODES[$mode];
        $values = self::DEFAULTS;
        $values['seats'] = min($max,max($min,2));
        foreach (self::VALUES + ['seats'=>range($min,$max)] as $key=>$allowed) {
            $value = $saved->$key ?? $values[$key];
            if (!in_array($value,$allowed,true)) { throw new InvalidArgumentException('Invalid Snakes option'); }
            $values[$key] = $value;
        }
        foreach (['links'=>800,'insets'=>16,'picture'=>59000] as $key=>$maxlen) {
            $value = $saved->$key ?? $values[$key];
            if (!is_string($value) || strlen($value)>$maxlen) { throw new InvalidArgumentException('Invalid Snakes map'); }
            $values[$key] = $value;
        }
        MmoGame_Snakes_Board::describe($values);
        return $values;
    }
    public static function valid_count(string $mode,array $options,int $count): bool {
        return $mode==='split' ? $count>=1 && $count<=self::MODES[$mode][1] : $count===$options['seats'];
    }
}
