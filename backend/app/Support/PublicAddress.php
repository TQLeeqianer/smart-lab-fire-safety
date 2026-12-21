<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The address printed QR codes point to. A page opened as localhost would print codes phones cannot open, so it uses
 * the public https tunnel when that answers (phones then also allow location), else this computer's Wi-Fi address.
 */
final class PublicAddress
{
    private const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1'];

    public static function for(Request $request): string
    {
        if (! in_array($request->getHost(), self::LOCAL_HOSTS, true)) {
            return $request->getSchemeAndHttpHost();
        }
        $tunnel = rtrim((string) config('app.url'), '/');
        if (str_starts_with($tunnel, 'https://') && ! in_array(parse_url($tunnel, PHP_URL_HOST), self::LOCAL_HOSTS, true) && self::answers($tunnel)) {
            return $tunnel;
        }
        $ip = self::lanIp();

        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return $ip ? $request->getScheme().'://'.$ip.$port : $request->getSchemeAndHttpHost();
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
