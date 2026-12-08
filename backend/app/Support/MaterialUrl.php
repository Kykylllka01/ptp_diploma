<?php

namespace App\Support;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Handler\CurlHandler;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class MaterialUrl
{
    public static function approved(string $url): ?Uri
    {
        try {
            $uri = new Uri($url);
        } catch (InvalidArgumentException) {
            return null;
        }

        $host = $uri->getHost();
        if ($uri->getScheme() !== 'https' || $uri->getUserInfo() !== '' || $uri->getPort() !== null
            || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || filter_var($host, FILTER_VALIDATE_IP) || ! in_array($host, config('ui.material_url_hosts'), true)) {
            return null;
        }

        return $uri->withFragment('');
    }

    public static function fetch(string $url): string
    {
        $uri = self::approved($url);
        if ($uri === null || ! extension_loaded('curl')) {
            throw new RuntimeException('Источник материала не разрешён');
        }

        $ips = gethostbynamel($uri->getHost());
        if (! $ips) {
            throw new RuntimeException('Не удалось определить адрес источника материала');
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)
                || (int) explode('.', $ip)[0] >= 224) {
                throw new RuntimeException('Источник материала должен вести на публичный адрес');
            }
        }

        $response = Http::timeout(15)->withOptions([
            'allow_redirects' => false,
            'proxy' => '',
            'decode_content' => false,
            'curl' => [CURLOPT_RESOLVE => [$uri->getHost().':443:'.$ips[0]]],
            'progress' => static function ($total, $downloaded): void {
                if ($total > 2 * 1024 * 1024 || $downloaded > 2 * 1024 * 1024) {
                    throw new RuntimeException('Веб-страница превышает лимит загрузки');
                }
            },
        ])->setHandler(new CurlHandler)->get((string) $uri);
        if (! $response->ok()) {
            throw new RuntimeException('Источник материала не вернул страницу');
        }

        return $response->body();
    }
}
