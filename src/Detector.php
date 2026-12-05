<?php

declare(strict_types=1);

namespace SaatPilot\BotanicalSynonyms;

/**
 * Detects scientific plant names in plain text (PHP port of the extension's detect.js).
 *
 * Runs fully offline using a bundled list of about 41,500 plant genera from the Catalogue of Life.
 * Made by SaatPilot: https://www.saatpilot.de
 */
final class Detector
{
    private const GENUS_RE = '/(*UCP)\b[A-Z][a-z]{2,}(?:-[A-Z][a-z]+)?\b/u';
    private const HYBRID_RE = '/(*UCP)\G(\s+)([×x])(\s+)([a-z]{3,}(?:-[a-z]+)?)/u';
    private const PLAIN_RE = '/(*UCP)\G(\s+)([a-z]{3,}(?:-[a-z]+)?)/u';
    private const RANK_RE = '/(*UCP)\G(\s+)(subsp\.|ssp\.|subspecies|var\.|variety|subvar\.|f\.|forma)(\s+)([a-z]{3,}(?:-[a-z]+)?)/u';
    private const PAREN_RE = '/(*UCP)\G\s+\(([^)]{1,80})\)/u';
    private const CONNECTOR_RE = '/(*UCP)\G\s*(?:,|&|ex|et)\s+/u';
    private const TOKEN_RE = '/(*UCP)\G\s+([A-Z][A-Za-z.\-]{0,24})/u';
    private const FILIUS_RE = '/(*UCP)\G\s+f\./u';

    /** @var array<string, bool>|null */
    private static ?array $genera = null;
    /** @var array<string, bool>|null */
    private static ?array $stopwords = null;
    /** @var array<string, bool>|null */
    private static ?array $sentenceWords = null;

    /** @var array<string, bool> */
    private array $genusSet;

    /**
     * @param iterable<string>|null $genera Custom genus list; defaults to the bundled list.
     */
    public function __construct(?iterable $genera = null)
    {
        if ($genera === null) {
            $this->genusSet = self::loadGenera();
        } else {
            $set = [];
            foreach ($genera as $genus) {
                $set[(string)$genus] = true;
            }
            $this->genusSet = $set;
        }
    }

    /**
     * The bundled set of plant genus names (keys of the array).
     *
     * @return array<string, bool>
     */
    public static function loadGenera(): array
    {
        return self::$genera ??= self::readLines('genera.txt');
    }

    /**
     * Find scientific plant names in $text.
     *
     * Each hit has `start` and `end` (character offsets), `lookupName` (genus + epithet [+ rank + infraspecific
     * epithet]) and `displayName` (as written, including the author).
     *
     * @return list<array{start: int, end: int, lookupName: string, displayName: string}>
     */
    public function findPlantNames(string $text): array
    {
        if ($text === '') {
            return [];
        }
        $results = [];
        $position = 0;
        $length = strlen($text);
        while ($position <= $length && preg_match(self::GENUS_RE, $text, $match, PREG_OFFSET_CAPTURE, $position) === 1) {
            [$genus, $genusStart] = $match[0];
            $genusEnd = $genusStart + strlen($genus);
            $position = $genusEnd;
            if (!isset($this->genusSet[$genus])) {
                continue;
            }
            $epithet = $this->readEpithet($text, $genusEnd);
            if ($epithet === null) {
                continue;
            }
            [$end, $epithetWord, $hybrid] = $epithet;
            if ($end < $length && ctype_alpha($text[$end])) {
                continue;
            }
            $parts = [$genus];
            if ($hybrid) {
                $parts[] = '×';
            }
            $parts[] = $epithetWord;
            $rank = $this->readRank($text, $end);
            if ($rank !== null) {
                [$end, $rankWord, $rankEpithet] = $rank;
                array_push($parts, $rankWord, $rankEpithet);
            }
            $authorEnd = $this->consumeAuthor($text, $end);
            $slice = substr($text, $genusStart, $authorEnd - $genusStart);
            $results[] = [
                'start' => mb_strlen(substr($text, 0, $genusStart)),
                'end' => mb_strlen(substr($text, 0, $authorEnd)),
                'lookupName' => implode(' ', $parts),
                'displayName' => trim((string)preg_replace('/\s+/u', ' ', $slice)),
            ];
            $position = $authorEnd;
        }
        return $results;
    }

    /** @return array{0: int, 1: string, 2: bool}|null */
    private function readEpithet(string $text, int $index): ?array
    {
        $stop = self::stopwords();
        if (preg_match(self::HYBRID_RE, $text, $m, PREG_OFFSET_CAPTURE, $index) === 1 && !isset($stop[$m[4][0]])) {
            return [$m[0][1] + strlen($m[0][0]), $m[4][0], true];
        }
        if (preg_match(self::PLAIN_RE, $text, $m, PREG_OFFSET_CAPTURE, $index) !== 1 || isset($stop[$m[2][0]])) {
            return null;
        }
        return [$m[0][1] + strlen($m[0][0]), $m[2][0], false];
    }

    /** @return array{0: int, 1: string, 2: string}|null */
    private function readRank(string $text, int $index): ?array
    {
        if (preg_match(self::RANK_RE, $text, $m, PREG_OFFSET_CAPTURE, $index) !== 1 || isset(self::stopwords()[$m[4][0]])) {
            return null;
        }
        $raw = strtolower($m[2][0]);
        $rank = ['ssp.' => 'subsp.', 'subspecies' => 'subsp.', 'variety' => 'var.', 'forma' => 'f.'][$raw] ?? $raw;
        return [$m[0][1] + strlen($m[0][0]), $rank, $m[4][0]];
    }

    private function consumeAuthor(string $text, int $index): int
    {
        $cursor = $index;
        $accepted = false;
        $sentence = self::sentenceWords();
        if (preg_match(self::PAREN_RE, $text, $m, PREG_OFFSET_CAPTURE, $cursor) === 1 && preg_match('/^[A-Z]/', trim($m[1][0])) === 1) {
            $cursor = $m[0][1] + strlen($m[0][0]);
            $accepted = true;
        }
        for ($i = 0; $i < 8; $i++) {
            if (preg_match(self::CONNECTOR_RE, $text, $c, PREG_OFFSET_CAPTURE, $cursor) === 1) {
                $after = $c[0][1] + strlen($c[0][0]);
                if ($accepted && $after < strlen($text) && ctype_upper($text[$after])) {
                    $cursor = $after;
                    continue;
                }
            }
            if (preg_match(self::TOKEN_RE, $text, $t, PREG_OFFSET_CAPTURE, $cursor) !== 1) {
                break;
            }
            $word = $t[1][0];
            $bare = str_replace('.', '', $word);
            if ($bare === '' || isset($sentence[$bare])) {
                break;
            }
            $abbreviated = str_contains($word, '.');
            $continuation = $accepted && preg_match('/^[A-Z][a-z]{1,20}$/D', $word) === 1;
            if (!$abbreviated && !$continuation) {
                break;
            }
            $cursor = $t[0][1] + strlen($t[0][0]);
            $accepted = true;
        }
        if ($accepted && preg_match(self::FILIUS_RE, $text, $f, PREG_OFFSET_CAPTURE, $cursor) === 1) {
            $cursor = $f[0][1] + strlen($f[0][0]);
        }
        return $accepted ? $cursor : $index;
    }

    /** @return array<string, bool> */
    private static function stopwords(): array
    {
        return self::$stopwords ??= self::readLines('stopwords.txt');
    }

    /** @return array<string, bool> */
    private static function sentenceWords(): array
    {
        return self::$sentenceWords ??= self::readLines('sentence_words.txt');
    }

    /** @return array<string, bool> */
    private static function readLines(string $file): array
    {
        $content = file_get_contents(dirname(__DIR__) . '/data/' . $file);
        if ($content === false) {
            throw new \RuntimeException('Cannot read bundled data file ' . $file);
        }
        $set = [];
        foreach (preg_split('/\R/u', $content) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $set[$line] = true;
            }
        }
        return $set;
    }
}
