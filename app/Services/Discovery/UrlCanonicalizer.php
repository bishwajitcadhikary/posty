<?php

namespace App\Services\Discovery;

class UrlCanonicalizer
{
    /** @var array<int, string> */
    private const array STRIPPED_PARAMS = [
        'fbclid',
        'gclid',
        'ref',
        'ref_src',
        'source',
        'mc_cid',
        'mc_eid',
    ];

    public function canonicalize(string $url): string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || empty($parts['host'])) {
            return trim($url);
        }

        $scheme = strtolower($parts['scheme'] ?? 'https');
        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '/';
        $path = $path !== '/' ? rtrim($path, '/') : '/';

        $query = '';
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $params);
            $filtered = [];

            foreach ($params as $key => $value) {
                $lowerKey = strtolower((string) $key);
                if (str_starts_with($lowerKey, 'utm_') || in_array($lowerKey, self::STRIPPED_PARAMS, true)) {
                    continue;
                }
                $filtered[$key] = $value;
            }

            if ($filtered !== []) {
                ksort($filtered);
                $query = '?'.http_build_query($filtered);
            }
        }

        return "{$scheme}://{$host}{$path}{$query}";
    }

    public function hash(string $url): string
    {
        return hash('sha256', $this->canonicalize($url));
    }
}
