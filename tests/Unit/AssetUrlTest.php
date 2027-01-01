<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Web\Shared\AssetUrl;
use PHPUnit\Framework\TestCase;

final class AssetUrlTest extends TestCase
{
    public function testVersionFollowsTheContent(): void
    {
        $hash = hash_file('crc32b', dirname(__DIR__, 2) . '/public/css/guruwisdom.css');

        $this->assertSame('/css/guruwisdom.css?v=' . $hash, AssetUrl::versioned('/css/guruwisdom.css'));
        $this->assertSame('/css/missing.css', AssetUrl::versioned('/css/missing.css'));
    }
}
