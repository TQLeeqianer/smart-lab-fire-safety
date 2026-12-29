<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The address printed QR codes point to. A page opened as localhost would print codes phones cannot open, so it uses
 * this computer's Wi-Fi address, which stays the same after a restart, else the public https tunnel when that answers.
 */
final class PublicAddress
{
    private const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1'];

    /** @param  bool  $offSite  For links that may be opened away from this Wi-Fi, such as an email: the tunnel comes first. */
    public static function for(Request $request, bool $offSite = false): string
    {
        if (! in_array($request->getHost(), self::LOCAL_HOSTS, true)) {
            return $request->getSchemeAndHttpHost();
        }

        return ($offSite ? self::tunnel() ?? self::lan($request) : self::lan($request) ?? self::tunnel())
            ?? $request->getSchemeAndHttpHost();
    }

    private static function lan(Request $request): ?string
    {
        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return ($ip = self::lanIp()) ? $request->getScheme().'://'.$ip.$port : null;
    }

    private static function tunnel(): ?string
    {
        $url = rtrim((string) config('app.url'), '/');
        $isPublic = str_starts_with($url, 'https://') && ! in_array(parse_url($url, PHP_URL_HOST), self::LOCAL_HOSTS, true);

        return $isPublic && self::answers($url) ? $url : null;
    }

    /** Checked at most once every two minutes: a tunnel that has gone quiet should not slow every page. */
    private static function answers(string $url): bool
    {
        return Cache::remember('public-address:'.md5($url), 120, fn () => rescue(
            fn () => Http::timeout(3)->connectTimeout(3)->get($url.'/up')->status() < 500,
            false,
            false,
        ));
    }

    /** The address other devices on the same Wi-Fi reach this computer at (the one its internet traffic leaves from). */
    public static function lanIp(): ?string
    {
        $socket = @stream_socket_client('udp://8.8.8.8:53', $code, $message, 1);
        if (! $socket) {
            return null;
        }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        $ip = $name ? substr($name, 0, (int) strrpos($name, ':')) : null;

        return $ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && ! str_starts_with($ip, '127.') ? $ip : null;
    }
}
