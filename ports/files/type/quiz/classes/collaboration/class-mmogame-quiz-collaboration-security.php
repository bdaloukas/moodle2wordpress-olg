<?php
/** Transport and bounded, database-backed security counters for anonymous Quiz stations. */
namespace OLG\Collaboration;
defined('ABSPATH') || exit;

final class Security {
    /** Canonical socket peer, never a browser-supplied forwarding header. */
    public static function peer(string $address): ?string {
        if(!filter_var($address,FILTER_VALIDATE_IP))return null;
        $packed=inet_pton($address);
        if($packed===false)return null;
        if(strlen($packed)===16&&substr($packed,0,12)===str_repeat("\0",10)."\xff\xff"){
            $packed=substr($packed,12);
        }
        return inet_ntop($packed)?:null;
    }

    private static function local_url(string $url): bool {
        $host=strtolower((string)parse_url($url,PHP_URL_HOST));
        return in_array($host,['localhost','127.0.0.1','[::1]','::1'],true);
    }

    /** HTTP exception is loopback-only, including the configured site/REST URLs. */
    public static function transport(bool $ssl,?string $peer,string $home,string $rest): bool {
        if($peer===null)return false;
        if($ssl)return parse_url($home,PHP_URL_SCHEME)==='https'&&parse_url($rest,PHP_URL_SCHEME)==='https';
        return in_array($peer,['127.0.0.1','::1'],true)&&self::local_url($home)&&self::local_url($rest);
    }

    /** Coarse limits precede untrusted credential buckets. A shared school NAT has headroom for 100 stations. */
    public static function buckets(int $game,string $peer,string $secret,string $action): array {
        $join=$action==='join';
        $limits=[['site',12000],['peer:'.$peer,4200],['game:'.$game,5000]];
        if($join){
            $limits[]=['join-site',1200];
            $limits[]=['join-peer:'.$peer,260];
            $limits[]=['join-game:'.$game,260];
        }
        $limits[]=['station:'.$game.':'.$secret,120];
        return $limits;
    }

    /** Atomic increments per fixed window; concurrent reads can over-deny, never permit extra requests. */
    public static function allow(int $game,string $peer,string $secret,string $action,int $now): bool {
        global $wpdb;
        $table=$wpdb->prefix.'mmogame_quiz_rate';
        $window=intdiv($now,60);
        $expires=($window+2)*60;
        $salt=wp_salt('auth');
        $buckets=self::buckets($game,$peer,$secret,$action);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic rate counters cannot use the object cache; fail closed on storage errors.
        // Expired rows are short-lived. The bounded cleanup runs independently of the gameplay lock.
        if(random_int(1,16)===1&&$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE expires<=%d LIMIT 1024',$table,$now))===false){
            throw new \RuntimeException('Rate cleanup failed');
        }
        foreach($buckets as [$scope,$limit]){
            $key=hash_hmac('sha256',$window.':'.$scope,$salt);
            $result=$wpdb->query($wpdb->prepare(
                'INSERT INTO %i (bucket,hits,expires) VALUES (%s,1,%d) ON DUPLICATE KEY UPDATE hits=LEAST(hits+1,%d)',
                $table,$key,$expires,$limit+1));
            if($result===false)throw new \RuntimeException('Rate counter unavailable');
            $hits=$wpdb->get_var($wpdb->prepare('SELECT hits FROM %i WHERE bucket=%s',$table,$key));
            if($hits===null||$wpdb->last_error)throw new \RuntimeException('Rate counter unavailable');
            if((int)$hits>$limit)return false;
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return true;
    }
}
