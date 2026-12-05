<?php

declare(strict_types=1);

namespace SaatPilot\BotanicalSynonyms\Tests;

use PHPUnit\Framework\TestCase;
use SaatPilot\BotanicalSynonyms\Formatter;
use SaatPilot\BotanicalSynonyms\Lookup;
use SaatPilot\BotanicalSynonyms\LookupException;

final class LookupTest extends TestCase
{
    public function testNormalize(): void
    {
        self::assertSame('Mentha × piperita', Lookup::normalizeQueryName('  Mentha  x piperita '));
        self::assertSame('', Lookup::normalizeQueryName('abc'));
        self::assertSame('', Lookup::normalizeQueryName(null));
    }

    public function testColMatchRejectsAnimals(): void
    {
        $payload = ['type' => 'exact', 'usage' => ['id' => 'X', 'name' => 'Felis catus', 'rank' => 'species', 'status' => 'accepted',
            'classification' => [['rank' => 'kingdom', 'name' => 'Animalia']]]];
        self::assertNull(Lookup::interpretColMatch($payload));
    }

    public function testVernacularFilter(): void
    {
        $parsed = Lookup::interpretGbifVernacular(['results' => [
            ['language' => 'eng', 'vernacularName' => 'Catnip'],
            ['language' => 'deu', 'vernacularName' => 'Katzenminze'],
            ['vernacularName' => 'catmint (en)'],
        ], 'endOfRecords' => true]);
        self::assertSame(['catmint', 'Catnip'], $parsed['names']);
    }

    public function testSynonymOrderingAndDedupe(): void
    {
        $list = Lookup::interpretColSynonyms([
            'heterotypic' => [['id' => 'h1', 'name' => ['scientificName' => 'Zeta alpha', 'authorship' => 'L.'], 'status' => 'synonym'],
                ['id' => 'h2', 'name' => ['scientificName' => 'lowercase bad']]],
            'homotypic' => [['id' => 'o1', 'name' => ['scientificName' => 'Beta gamma', 'authorship' => 'Mill.'], 'status' => 'synonym'],
                ['id' => 'o2', 'name' => ['scientificName' => 'Zeta alpha', 'authorship' => 'L.'], 'status' => 'synonym']],
        ]);
        self::assertSame(['Beta gamma', 'Zeta alpha'], array_column($list, 'name'));
        self::assertSame('homotypic', $list[1]['kind']);
    }

    public function testFullLookupWithFakeFetcher(): void
    {
        $urls = [];
        $fetch = function (string $url) use (&$urls) {
            $urls[] = $url;
            if (str_contains($url, '/match/nameusage')) {
                return ['type' => 'exact', 'usage' => ['id' => 'ABC1', 'name' => 'Calamintha cataria', 'authorship' => 'Moench', 'rank' => 'species',
                    'status' => 'synonym', 'classification' => [
                        ['rank' => 'species', 'id' => 'ACC9', 'name' => 'Nepeta cataria', 'authorship' => 'L.', 'status' => 'accepted'],
                        ['rank' => 'family', 'name' => 'Lamiaceae'], ['rank' => 'kingdom', 'name' => 'Plantae']]]];
            }
            if (str_contains($url, '/synonyms')) {
                return ['heterotypic' => [['id' => 's1', 'name' => ['scientificName' => 'Calamintha cataria', 'authorship' => 'Moench'], 'status' => 'synonym']]];
            }
            if (str_contains($url, '/species/match')) {
                return ['usageKey' => 123, 'matchType' => 'EXACT', 'rank' => 'SPECIES', 'status' => 'ACCEPTED', 'confidence' => 98,
                    'canonicalName' => 'Nepeta cataria', 'kingdom' => 'Plantae'];
            }
            return ['results' => [['language' => 'eng', 'vernacularName' => 'Catnip'], ['language' => 'eng', 'vernacularName' => 'catmint']], 'endOfRecords' => true];
        };
        $record = (new Lookup($fetch))->lookup('Calamintha cataria');
        self::assertTrue($record['found']);
        self::assertSame('Nepeta cataria L.', $record['acceptedName']);
        self::assertSame('Lamiaceae', $record['family']);
        self::assertSame(['catmint', 'Catnip'], $record['englishNames']);
        self::assertSame('Calamintha cataria', $record['synonyms'][0]['name']);
        self::assertSame('https://www.gbif.org/species/123', $record['links'][1]['url']);
        self::assertStringContainsString('Accepted name: Nepeta cataria L.', Formatter::text($record));
        self::assertStringContainsString('www.saatpilot.de', Formatter::html($record));
        self::assertStringContainsString('Akzeptierter Name', Formatter::text($record, 'both', 'de'));
    }

    public function testHtmlEscapes(): void
    {
        $html = Formatter::html(['found' => false, 'query' => '<script>alert(1)</script>']);
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testNotFoundWithoutNetwork(): void
    {
        $record = (new Lookup(static fn (string $u) => throw new \RuntimeException('should not be called')))->lookup('abc');
        self::assertFalse($record['found']);
    }

    public function testNetworkFailureThrowsLookupException(): void
    {
        $this->expectException(LookupException::class);
        (new Lookup(static fn (string $u) => throw new \RuntimeException('offline')))->lookup('Nepeta cataria');
    }

    public function testFetcherRefusesForeignOrigins(): void
    {
        $this->expectException(\RuntimeException::class);
        (new \SaatPilot\BotanicalSynonyms\HttpFetcher())('https://example.com/x');
    }
}
