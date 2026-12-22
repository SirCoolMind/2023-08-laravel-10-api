<?php

namespace HafizRuslan\Feedbacks\Support;

class UserAgent
{
    private const BROWSERS = [
        'Edge'             => '/Edg(?:e|A|iOS)?\/([\d.]+)/',
        'Opera'            => '/(?:OPR|Opera)\/([\d.]+)/',
        'Samsung Internet' => '/SamsungBrowser\/([\d.]+)/',
        'Firefox'          => '/(?:Firefox|FxiOS)\/([\d.]+)/',
        'Chrome'           => '/(?:Chrome|CriOS)\/([\d.]+)/',
        'Safari'           => '/Version\/([\d.]+).*Safari/',
    ];

    private const SYSTEMS = [
        'iOS'      => '/(?:iPhone|iPad|iPod).*?OS ([\d_]+)/',
        'Android'  => '/Android ([\d.]+)/',
        'Windows'  => '/Windows NT ([\d.]+)/',
        'macOS'    => '/Mac OS X ([\d_.]+)/',
        'ChromeOS' => '/CrOS [\w]+ ([\d.]+)/',
        'Linux'    => '/Linux/',
    ];

    public static function parse(string $userAgent): array
    {
        if ($userAgent === '') {
            return [];
        }

        [$browser, $browserVersion] = self::match(self::BROWSERS, $userAgent);
        [$os, $osVersion] = self::match(self::SYSTEMS, $userAgent);

        return array_filter([
            'browser'         => $browser,
            'browser_version' => $browserVersion,
            'os'              => $os,
            'os_version'      => $osVersion ? str_replace('_', '.', $osVersion) : null,
            'device'          => self::device($userAgent),
        ]);
    }

    private static function match(array $patterns, string $userAgent): array
    {
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $userAgent, $m)) {
                return [$name, $m[1] ?? null];
            }
        }

        return [null, null];
    }

    private static function device(string $userAgent): string
    {
        $isAndroid = stripos($userAgent, 'Android') !== false;
        $isMobile = stripos($userAgent, 'Mobile') !== false;

        return match (true) {
            (bool) preg_match('/bot|crawl|spider|slurp|curl|wget|python|httpclient/i', $userAgent) => 'bot',
            stripos($userAgent, 'iPad') !== false, $isAndroid && !$isMobile                        => 'tablet',
            $isMobile, stripos($userAgent, 'iPhone') !== false                                     => 'mobile',
            default                                                                                => 'desktop',
        };
    }
}
