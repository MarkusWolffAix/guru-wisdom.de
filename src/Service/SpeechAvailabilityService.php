<?php

declare(strict_types=1);

namespace App\Service;

use Yiisoft\Cache\CacheInterface;

/**
 * Tells whether the spoken recording of a wisdom exists on the media server, so a new recording
 * gets its button by itself after the upload. Asks with a HEAD request (no download) and caches the answer.
 */
final class SpeechAvailabilityService
{
    /** An existing recording is asked for again after a day. */
    private const int TTL_FOUND = 86400;

    /** A missing recording (or an unreachable media server) is asked for again after ten minutes. */
    private const int TTL_MISSING = 600;

    /** Seconds a page waits for the media server at most. */
    private const float TIMEOUT = 2.0;

    public function __construct(private CacheInterface $cache)
    {
    }

    /**
     * @param string $url URL of the recording, see GuruWisdomService::getSpeechUrl().
     */
    public function exists(string $url): bool
    {
        $cache = $this->cache->psr();
        $key = self::cacheKey($url);

        $known = $cache->get($key);
        if (is_bool($known)) {
            return $known;
        }

        $exists = self::ask($url);
        $cache->set($key, $exists, $exists ? self::TTL_FOUND : self::TTL_MISSING);

        return $exists;
    }

    public static function cacheKey(string $url): string
    {
        return 'speech_exists_' . md5($url);
    }

    private static function ask(string $url): bool
    {
        $context = stream_context_create(['http' => [
            'method' => 'HEAD',
            'timeout' => self::TIMEOUT,
            'follow_location' => 0,
            'ignore_errors' => true,
        ]]);
        $headers = @get_headers($url, false, $context);

        return $headers !== false && preg_match('~^HTTP/\S+ 200\b~', $headers[0] ?? '') === 1;
    }
}
