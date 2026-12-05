<?php

declare(strict_types=1);

namespace SaatPilot\BotanicalSynonyms\Tests;

use PHPUnit\Framework\TestCase;
use SaatPilot\BotanicalSynonyms\Detector;

final class DetectorTest extends TestCase
{
    public function testGeneraLoaded(): void
    {
        $genera = Detector::loadGenera();
        self::assertGreaterThan(40000, count($genera));
        self::assertArrayHasKey('Nepeta', $genera);
    }

    public function testFindNames(): void
    {
        $text = 'We sowed Psophocarpus tetragonolobus (L.) DC. and Nepeta cataria next to Mentha x piperita. The garden is nice.';
        $hits = (new Detector())->findPlantNames($text);
        self::assertSame(
            ['Psophocarpus tetragonolobus', 'Nepeta cataria', 'Mentha × piperita'],
            array_column($hits, 'lookupName')
        );
        self::assertSame('Psophocarpus tetragonolobus (L.) DC.', $hits[0]['displayName']);
        self::assertSame(9, $hits[0]['start']);
    }

    public function testRankAndStopwords(): void
    {
        $hits = (new Detector())->findPlantNames('Brassica oleracea var. capitata grows. Rosa the plant.');
        self::assertSame(['Brassica oleracea var. capitata'], array_column($hits, 'lookupName'));
    }

    public function testOffsetsAreCharacterOffsets(): void
    {
        $text = 'Größe: Nepeta cataria L.';
        $hits = (new Detector())->findPlantNames($text);
        self::assertCount(1, $hits);
        self::assertSame('Nepeta cataria L.', mb_substr($text, $hits[0]['start'], $hits[0]['end'] - $hits[0]['start']));
    }

    public function testCustomGeneraAndEmptyText(): void
    {
        self::assertSame([], (new Detector(['Foo']))->findPlantNames('Nepeta cataria'));
        self::assertSame([], (new Detector())->findPlantNames(''));
    }
}
