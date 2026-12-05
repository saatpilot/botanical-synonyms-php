<?php

declare(strict_types=1);

namespace SaatPilot\BotanicalSynonyms\Tests;

use PHPUnit\Framework\TestCase;
use SaatPilot\BotanicalSynonyms\Lookup;

/**
 * Hits the real Catalogue of Life / GBIF APIs. Enable with SAATPILOT_LIVE=1.
 */
final class LiveTest extends TestCase
{
    public function testNepetaCataria(): void
    {
        if (getenv('SAATPILOT_LIVE') !== '1') {
            self::markTestSkipped('Set SAATPILOT_LIVE=1 to run live API tests.');
        }
        $record = (new Lookup())->lookup('Nepeta cataria');
        self::assertTrue($record['found']);
        self::assertSame('Lamiaceae', $record['family']);
        self::assertNotEmpty($record['synonyms']);
        self::assertContains('catnip', array_map('strtolower', $record['englishNames']));
    }
}
