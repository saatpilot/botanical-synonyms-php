<?php

declare(strict_types=1);

namespace SaatPilot\BotanicalSynonyms;

/**
 * Catalogue of Life + GBIF lookup (PHP port of the SaatPilot browser extension's api.js).
 *
 * Made by SaatPilot, online seed shop from Germany: https://www.saatpilot.de
 *
 * Only the queried plant name is sent to api.catalogueoflife.org and api.gbif.org.
 */
final class Lookup
{
    public const COL_DATASET = '3LR';
    public const COL_ORIGIN = 'https://api.catalogueoflife.org';
    public const GBIF_ORIGIN = 'https://api.gbif.org/v1';

    private const ACCEPTED_STATUSES = ['accepted', 'provisionally accepted'];
    private const USABLE_RANKS = [
        'species', 'subspecies', 'variety', 'subvariety', 'form', 'forma',
        'infraspecific name', 'infrasubspecific name',
    ];
    private const GOOD_MATCH = ['exact', 'variant'];
    private const GBIF_RANKS = ['SPECIES', 'SUBSPECIES', 'VARIETY', 'FORM', 'SUBVARIETY'];

    /** @var callable(string): mixed */
    private $fetch;

    /**
     * @param (callable(string): mixed)|null $fetch Callable that takes a URL and returns decoded JSON (throws on
     *                                              errors). Defaults to {@see HttpFetcher}. Pass your own for caching or tests.
     */
    public function __construct(?callable $fetch = null)
    {
        $this->fetch = $fetch ?? new HttpFetcher();
    }

    /**
     * Look up a scientific plant name.
     *
     * Returns an array with `found` plus, when found: matchedName, matchedStatus, acceptedName, acceptedStatus,
     * acceptedId, rank, family, synonyms (list of arrays, homotypic first), englishNames (list of strings), links
     * and source ("col" or "gbif").
     *
     * @return array<string, mixed>
     *
     * @throws LookupException If the data sources are unreachable
     */
    public function lookup(string $scientificName): array
    {
        $query = self::normalizeQueryName($scientificName);
        if ($query === '') {
            return ['found' => false, 'query' => $scientificName];
        }
        $colError = null;
        try {
            $record = $this->lookupCol($query);
            if ($record !== null) {
                return $record;
            }
        } catch (\Throwable $error) {
            $colError = $error;
        }
        try {
            $record = $this->lookupGbif($query);
            if ($record !== null) {
                return $record;
            }
        } catch (\Throwable $error) {
            throw new LookupException($error->getMessage(), 0, $colError ?? $error);
        }
        if ($colError !== null) {
            throw new LookupException($colError->getMessage(), 0, $colError);
        }
        return ['found' => false, 'query' => $query];
    }

    public static function normalizeQueryName(mixed $name): string
    {
        if (!is_string($name)) {
            return '';
        }
        if (class_exists(\Normalizer::class)) {
            $name = \Normalizer::normalize($name, \Normalizer::FORM_KC) ?: $name;
        }
        $value = trim($name);
        $value = (string)preg_replace('/\s+/u', ' ', $value);
        $value = (string)preg_replace('/ x /iu', ' × ', $value);
        $length = mb_strlen($value);
        if ($length < 5 || $length > 180) {
            return '';
        }
        return $value;
    }

    // ---------------------------------------------------------------- Catalogue of Life

    /** @return array<string, mixed>|null */
    private function lookupCol(string $query): ?array
    {
        $matchUrl = self::COL_ORIGIN . '/dataset/' . self::COL_DATASET . '/match/nameusage?q=' . rawurlencode($query);
        $interpreted = self::interpretColMatch(($this->fetch)($matchUrl));
        if ($interpreted === null) {
            return null;
        }
        $accepted = $interpreted['accepted'];
        $synUrl = self::COL_ORIGIN . '/dataset/' . self::COL_DATASET . '/taxon/' . rawurlencode($accepted['id']) . '/synonyms';
        $synonyms = self::withoutAccepted(self::interpretColSynonyms(($this->fetch)($synUrl)), $accepted['name']);
        $gbif = $this->gbifVernacularFor($accepted['name']);
        return [
            'found' => true,
            'query' => $query,
            'source' => 'col',
            'matchedName' => $interpreted['matched']['label'],
            'matchedStatus' => $interpreted['matched']['status'],
            'acceptedName' => $accepted['label'],
            'acceptedStatus' => $accepted['status'],
            'acceptedId' => $accepted['id'],
            'rank' => $accepted['rank'],
            'family' => $interpreted['family'],
            'synonyms' => $synonyms,
            'englishNames' => $gbif['names'],
            'links' => self::links($accepted['id'], $gbif['usageKey']),
        ];
    }

    /**
     * @return array{source: string, matchType: string, matched: array<string, string>, accepted: array<string, string>, family: string}|null
     */
    public static function interpretColMatch(mixed $payload): ?array
    {
        if (!is_array($payload)) {
            return null;
        }
        $matchType = strtolower((string)($payload['type'] ?? ''));
        if (!in_array($matchType, self::GOOD_MATCH, true)) {
            return null;
        }
        $usage = $payload['usage'] ?? null;
        if (!is_array($usage) || !is_string($usage['name'] ?? null)) {
            return null;
        }
        $rank = strtolower((string)($usage['rank'] ?? ''));
        if (!in_array($rank, self::USABLE_RANKS, true)) {
            return null;
        }
        $classification = is_array($usage['classification'] ?? null) ? $usage['classification'] : [];
        if (self::rankName($classification, 'kingdom') !== 'Plantae') {
            return null;
        }
        $status = strtolower((string)($usage['status'] ?? ''));
        $authorship = (string)($usage['authorship'] ?? '');
        $matched = [
            'id' => (string)($usage['id'] ?? ''),
            'name' => $usage['name'],
            'authorship' => $authorship,
            'label' => ($usage['label'] ?? '') ?: self::join($usage['name'], $authorship),
            'status' => $status,
            'rank' => $rank,
        ];
        if ($matched['id'] === '' || $matched['name'] === '') {
            return null;
        }
        $accepted = in_array($status, self::ACCEPTED_STATUSES, true) ? $matched : self::acceptedParent($classification);
        if ($accepted === null) {
            return null;
        }
        return [
            'source' => 'col',
            'matchType' => $matchType,
            'matched' => $matched,
            'accepted' => $accepted,
            'family' => self::rankName($classification, 'family'),
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    public static function interpretColSynonyms(mixed $payload): array
    {
        if (!is_array($payload)) {
            return [];
        }
        $items = [];
        foreach (['homotypic', 'heterotypic'] as $kind) {
            $list = $payload[$kind] ?? [];
            foreach (is_array($list) ? $list : [] as $raw) {
                $item = self::normalizeSynonym($raw, $kind);
                if ($item !== null) {
                    $items[] = $item;
                }
            }
        }
        return self::dedupeSynonyms($items);
    }

    // ---------------------------------------------------------------- GBIF

    /** @return array<string, mixed>|null */
    private function lookupGbif(string $query): ?array
    {
        $parsed = self::interpretGbifMatch(($this->fetch)(self::gbifMatchUrl($query)));
        if ($parsed === null || !$parsed['acceptedUsageKey']) {
            return null;
        }
        $items = [];
        $offset = 0;
        for ($page = 0; $page < 5; $page++) {
            $payload = ($this->fetch)(self::GBIF_ORIGIN . '/species/' . $parsed['acceptedUsageKey'] . '/synonyms?limit=1000&offset=' . $offset);
            $results = is_array($payload) && is_array($payload['results'] ?? null) ? $payload['results'] : [];
            foreach ($results as $raw) {
                $item = self::normalizeSynonym([
                    'name' => $raw['canonicalName'] ?? '',
                    'authorship' => '',
                    'label' => ($raw['scientificName'] ?? '') ?: ($raw['canonicalName'] ?? ''),
                    'status' => $raw['taxonomicStatus'] ?? 'synonym',
                    'rank' => $raw['rank'] ?? '',
                    'id' => $raw['key'] ?? '',
                ], 'heterotypic');
                if ($item !== null) {
                    $items[] = $item;
                }
            }
            if ((is_array($payload) && !empty($payload['endOfRecords'])) || $results === []) {
                break;
            }
            $offset += count($results);
        }
        $acceptedLabel = $parsed['acceptedName'] ?: $parsed['canonicalName'];
        return [
            'found' => true,
            'query' => $query,
            'source' => 'gbif',
            'matchedName' => $parsed['scientificName'] ?: $parsed['canonicalName'],
            'matchedStatus' => $parsed['status'],
            'acceptedName' => $acceptedLabel,
            'acceptedStatus' => str_contains($parsed['status'], 'synonym') ? 'accepted' : $parsed['status'],
            'acceptedId' => '',
            'rank' => $parsed['rank'],
            'family' => $parsed['family'],
            'synonyms' => self::withoutAccepted(self::dedupeSynonyms($items), $acceptedLabel),
            'englishNames' => $this->vernacularNames($parsed['acceptedUsageKey']),
            'links' => self::links('', $parsed['acceptedUsageKey']),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function interpretGbifMatch(mixed $payload): ?array
    {
        if (!is_array($payload)) {
            return null;
        }
        $candidates = !empty($payload['usageKey']) ? [$payload] : [];
        foreach (is_array($payload['alternatives'] ?? null) ? $payload['alternatives'] : [] as $alternative) {
            $candidates[] = $alternative;
        }
        $best = null;
        $bestScore = -1.0;
        foreach ($candidates as $candidate) {
            $score = self::gbifScore($candidate);
            if ($score > $bestScore) {
                $best = $candidate;
                $bestScore = $score;
            }
        }
        if ($best === null) {
            return null;
        }
        $status = strtoupper((string)($best['status'] ?? ''));
        $synonym = str_contains($status, 'SYNONYM');
        $acceptedKey = ($synonym && !empty($best['acceptedUsageKey'])) ? $best['acceptedUsageKey'] : ($best['usageKey'] ?? null);
        if ($synonym) {
            $acceptedName = ($best['accepted'] ?? '') ?: ($best['species'] ?? '') ?: ($best['canonicalName'] ?? '');
        } else {
            $acceptedName = ($best['canonicalName'] ?? '') ?: ($best['species'] ?? '');
        }
        return [
            'usageKey' => $best['usageKey'] ?? null,
            'acceptedUsageKey' => $acceptedKey,
            'status' => strtolower(str_replace('_', ' ', $status)),
            'rank' => strtolower((string)($best['rank'] ?? '')),
            'canonicalName' => (string)($best['canonicalName'] ?? ''),
            'scientificName' => (string)($best['scientificName'] ?? ''),
            'acceptedName' => (string)$acceptedName,
            'family' => (string)($best['family'] ?? ''),
            'confidence' => $bestScore,
        ];
    }

    /** @return array{names: list<string>, endOfRecords: bool} */
    public static function interpretGbifVernacular(mixed $payload): array
    {
        $results = is_array($payload) && is_array($payload['results'] ?? null) ? $payload['results'] : [];
        $names = [];
        foreach ($results as $row) {
            $language = strtolower((string)($row['language'] ?? ''));
            $original = trim((string)($row['vernacularName'] ?? ''));
            $tag = '';
            if (preg_match('/^(.*)\s+\(([A-Za-z]{2,8})\)$/su', $original, $m)) {
                $tag = strtolower($m[2]);
            }
            if (in_array($language, ['en', 'eng', 'english'], true) || in_array($tag, ['en', 'eng', 'english'], true)) {
                $name = self::tidyEnglish($original);
                if ($name !== '') {
                    $names[] = $name;
                }
            }
        }
        return ['names' => self::dedupeEnglish($names), 'endOfRecords' => is_array($payload) && !empty($payload['endOfRecords'])];
    }

    // ---------------------------------------------------------------- helpers

    private static function join(string $name, string $authorship): string
    {
        return implode(' ', array_filter([$name, $authorship], static fn ($part) => $part !== ''));
    }

    /** @param list<array<string, mixed>> $classification */
    private static function rankName(array $classification, string $rank): string
    {
        foreach ($classification as $item) {
            if (is_array($item) && strtolower((string)($item['rank'] ?? '')) === $rank) {
                return (string)($item['name'] ?? '');
            }
        }
        return '';
    }

    /**
     * @param list<array<string, mixed>> $classification
     * @return array<string, string>|null
     */
    private static function acceptedParent(array $classification): ?array
    {
        foreach ($classification as $item) {
            if (!is_array($item)) {
                continue;
            }
            $rank = strtolower((string)($item['rank'] ?? ''));
            $status = strtolower((string)($item['status'] ?? ''));
            if (!in_array($rank, self::USABLE_RANKS, true) || !in_array($status, self::ACCEPTED_STATUSES, true)) {
                continue;
            }
            if (empty($item['id']) || empty($item['name'])) {
                continue;
            }
            $authorship = (string)($item['authorship'] ?? '');
            return [
                'id' => (string)$item['id'],
                'name' => (string)$item['name'],
                'authorship' => $authorship,
                'label' => ($item['label'] ?? '') ?: self::join((string)$item['name'], $authorship),
                'status' => $status,
                'rank' => $rank,
            ];
        }
        return null;
    }

    /** @return array<string, string>|null */
    private static function normalizeSynonym(mixed $raw, string $kind): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $nameObj = is_array($raw['name'] ?? null) ? $raw['name'] : null;
        if ($nameObj !== null) {
            $name = (string)($nameObj['scientificName'] ?? '');
        } elseif (is_string($raw['name'] ?? null)) {
            $name = $raw['name'];
        } else {
            $name = (string)($raw['canonicalName'] ?? '');
        }
        if (!preg_match('/^[A-ZÀ-ÖØ-Þ][A-Za-zà-öø-ÿ×.\- ]+$/uD', $name)) {
            return null;
        }
        $authorship = (string)((($nameObj['authorship'] ?? '') ?: ($raw['authorship'] ?? '')) ?: '');
        $status = strtolower(str_replace('_', ' ', (string)(($raw['status'] ?? '') ?: ($raw['taxonomicStatus'] ?? '') ?: 'synonym')));
        $ident = ($raw['id'] ?? '') ?: ($raw['key'] ?? '');
        return [
            'name' => $name,
            'authorship' => $authorship,
            'label' => (string)((($raw['label'] ?? '') ?: ($raw['scientificName'] ?? '')) ?: self::join($name, $authorship)),
            'status' => $status,
            'rank' => strtolower((string)((($nameObj['rank'] ?? '') ?: ($raw['rank'] ?? '')) ?: '')),
            'kind' => $kind,
            'id' => $ident ? (string)$ident : '',
        ];
    }

    /**
     * @param list<array<string, string>> $items
     * @return list<array<string, string>>
     */
    private static function dedupeSynonyms(array $items): array
    {
        $score = static fn (array $entry): int => ($entry['kind'] === 'homotypic' ? 2 : 0) + ($entry['authorship'] !== '' ? 1 : 0);
        $byName = [];
        foreach ($items as $item) {
            if ($item === [] || ($item['name'] ?? '') === '') {
                continue;
            }
            $key = mb_strtolower($item['name']);
            if (!isset($byName[$key]) || $score($item) > $score($byName[$key])) {
                $byName[$key] = $item;
            }
        }
        $order = ['homotypic' => 0, 'heterotypic' => 1];
        $list = array_values($byName);
        usort($list, static function (array $a, array $b) use ($order): int {
            return [$order[$a['kind']] ?? 2, mb_strtolower($a['name'])] <=> [$order[$b['kind']] ?? 2, mb_strtolower($b['name'])];
        });
        return $list;
    }

    /**
     * @param list<array<string, string>> $synonyms
     * @return list<array<string, string>>
     */
    private static function withoutAccepted(array $synonyms, string $acceptedName): array
    {
        $key = mb_strtolower($acceptedName);
        $filtered = array_values(array_filter($synonyms, static fn (array $s): bool => mb_strtolower($s['name']) !== $key));
        return array_slice($filtered, 0, 500);
    }

    private static function gbifScore(mixed $candidate): float
    {
        if (!is_array($candidate) || $candidate === []) {
            return -1.0;
        }
        if (strtoupper((string)($candidate['matchType'] ?? '')) !== 'EXACT') {
            return -1.0;
        }
        if (!in_array(strtoupper((string)($candidate['rank'] ?? '')), self::GBIF_RANKS, true)) {
            return -1.0;
        }
        if (!empty($candidate['kingdom']) && $candidate['kingdom'] !== 'Plantae') {
            return -1.0;
        }
        $confidence = (float)($candidate['confidence'] ?? 0);
        return $confidence >= 90 ? $confidence : -1.0;
    }

    private static function tidyEnglish(string $value): string
    {
        $value = (string)preg_replace('/\s+\((en|eng|english)\)\s*$/iu', '', $value);
        return trim((string)preg_replace('/\s+/u', ' ', $value));
    }

    private static function nameScore(string $name): int
    {
        preg_match_all('/[A-Za-z]/', $name, $m);
        $letters = $m[0];
        if ($letters === []) {
            return 0;
        }
        $upper = count(array_filter($letters, static fn (string $c): bool => ctype_upper($c)));
        $hyphens = substr_count($name, '-');
        if ($upper === count($letters)) {
            return 1 - $hyphens;
        }
        return 2 + $upper - $hyphens;
    }

    private static function englishKey(string $name): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/-+/', ' ', mb_strtolower($name))));
    }

    /**
     * @param list<string> $names
     * @return list<string>
     */
    private static function dedupeEnglish(array $names): array
    {
        $byKey = [];
        foreach ($names as $name) {
            $key = self::englishKey($name);
            if (!isset($byKey[$key]) || self::nameScore($name) > self::nameScore($byKey[$key])) {
                $byKey[$key] = $name;
            }
        }
        $list = array_values($byKey);
        usort($list, static fn (string $a, string $b): int => strcmp(mb_strtolower($a), mb_strtolower($b)));
        return $list;
    }

    /** @return array{names: list<string>, usageKey: mixed} */
    private function gbifVernacularFor(string $acceptedName): array
    {
        try {
            $parsed = self::interpretGbifMatch(($this->fetch)(self::gbifMatchUrl($acceptedName)));
            if ($parsed === null) {
                return ['names' => [], 'usageKey' => null];
            }
            $key = $parsed['acceptedUsageKey'] ?: $parsed['usageKey'];
            return ['names' => $this->vernacularNames($key), 'usageKey' => $key];
        } catch (\Throwable) {
            return ['names' => [], 'usageKey' => null]; // English names are optional
        }
    }

    /** @return list<string> */
    private function vernacularNames(mixed $usageKey): array
    {
        $names = [];
        $offset = 0;
        for ($page = 0; $page < 8; $page++) {
            $payload = ($this->fetch)(self::GBIF_ORIGIN . '/species/' . $usageKey . '/vernacularNames?limit=300&offset=' . $offset);
            $parsed = self::interpretGbifVernacular($payload);
            $names = array_merge($names, $parsed['names']);
            $count = is_array($payload) && is_array($payload['results'] ?? null) ? count($payload['results']) : 0;
            if ($parsed['endOfRecords'] || $count === 0) {
                break;
            }
            $offset += $count;
        }
        return self::dedupeEnglish($names);
    }

    private static function gbifMatchUrl(string $name): string
    {
        return self::GBIF_ORIGIN . '/species/match?verbose=true&kingdom=Plantae&name=' . rawurlencode($name);
    }

    /** @return list<array{source: string, url: string}> */
    private static function links(string $colId, mixed $gbifKey): array
    {
        $links = [];
        if ($colId !== '' && preg_match('/^[A-Za-z0-9]+$/D', $colId)) {
            $links[] = ['source' => 'COL', 'url' => 'https://www.catalogueoflife.org/data/taxon/' . $colId];
        }
        if ($gbifKey && preg_match('/^\d+$/D', (string)$gbifKey)) {
            $links[] = ['source' => 'GBIF', 'url' => 'https://www.gbif.org/species/' . $gbifKey];
        }
        return $links;
    }
}
