<?php

namespace CarrionGrow\Uploader\Utilities;

use Exception;
use Opis\Uri\Punycode;

class UrlHelper
{
    public const PATTERN_CHECK_DOMAIN =
        '/^((https?:?\/\/|ftp:\/\/|:?\/\/)?([a-z0-9\-_.а-я]+)?[a-z0-9_\-а-я]+(!?\.[a-zа-я]{2,4}))\/?/ui';

    public static function toUrl(string $url): string
    {
        $tempUrl = $url;
        $url = trim(strip_tags($url));

        if (empty($url)) {
            return $url;
        }

        if (!self::isContainsDomain($url)) {
            return $tempUrl;
        }

        try {
            return self::transformHost($url, $tempUrl, self::toPunycode(...), self::encodeUrl(...));
        } catch (Exception) {
            return $tempUrl;
        }
    }

    public static function toPunycode(string $url): string
    {
        return Punycode::encode($url);
    }

    public static function urlDecode(string $url): string
    {
        return rawurldecode($url);
    }

    /**
     * @psalm-api
     */
    public static function punycodeDecode(string $url): string
    {
        try {
            $decoded = self::transformHost($url, $url, Punycode::decode(...), self::urlDecode(...));
        } catch (Exception) {
            $decoded = self::urlDecode($url);
        }

        return self::isContainsDomain($decoded) ? $decoded : $url;
    }

    public static function isContainsDomain(string $string): bool
    {
        return !empty(preg_match(self::PATTERN_CHECK_DOMAIN, $string));
    }

    /**
     * @param callable(string): string $convert
     * @param callable(string): string $format
     */
    private static function transformHost(string $url, string $fallback, callable $convert, callable $format): string
    {
        $host = self::getHost($url);
        if ($host === '') {
            return $fallback;
        }

        return $format(str_replace($host, $convert($host), $url));
    }

    private static function getHost(string $url): string
    {
        return (string) parse_url(str_contains($url, '//') ? $url : '//' . $url, PHP_URL_HOST);
    }

    private static function encodeUrl(string $url): string
    {
        return str_replace(
            [
                '%21', '%2A', '%27', '%28', '%29', '%3B', '%3A', '%40', '%26', '%3D', '%2B', '%24', '%2C', '%2F',
                '%3F', '%25', '%23', '%5B', '%5D', '%7B', '%7D',
            ],
            ['!', '*', "'", '(', ')', ';', ':', '@', '&', '=', '+', '$', ',', '/', '?', '%', '#', '[', ']', '{', '}'],
            rawurlencode($url)
        );
    }
}
