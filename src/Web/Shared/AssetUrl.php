<?php

declare(strict_types=1);

namespace App\Web\Shared;

/**
 * URLs of own files in /public with a version of their content, e.g. /css/guruwisdom.css?v=1a2b3c4d.
 * Without it browsers keep an old style sheet or script for days after a deployment.
 */
final class AssetUrl
{
    public static function versioned(string $path): string
    {
        $file = dirname(__DIR__, 3) . '/public' . $path;

        $version = is_file($file) ? hash_file('crc32b', $file) : false;

        return $version === false ? $path : $path . '?v=' . $version;
    }
}
