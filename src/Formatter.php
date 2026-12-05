<?php

declare(strict_types=1);

namespace SaatPilot\BotanicalSynonyms;

/**
 * Renders lookup records as plain text or as escaped HTML (used by the TYPO3, Drupal and Joomla ports).
 */
final class Formatter
{
    public const HOMEPAGE = 'https://www.saatpilot.de';

    public const LABELS = [
        'en' => [
            'accepted' => 'Accepted name', 'status' => 'Status', 'family' => 'Family', 'matched' => 'Matched name',
            'synonyms' => 'Synonyms', 'english' => 'English common names', 'none_syn' => 'No synonyms recorded.',
            'none_en' => 'No English common names at GBIF.', 'not_found' => 'No plant entry in Catalogue of Life or GBIF.',
            'sources' => 'Sources', 'by' => 'SaatPilot botanical synonyms',
        ],
        'de' => [
            'accepted' => 'Akzeptierter Name', 'status' => 'Status', 'family' => 'Familie', 'matched' => 'Gefundener Name',
            'synonyms' => 'Synonyme', 'english' => 'Englische Trivialnamen', 'none_syn' => 'Keine Synonyme verzeichnet.',
            'none_en' => 'Keine englischen Trivialnamen bei GBIF.',
            'not_found' => 'Kein Pflanzeneintrag im Catalogue of Life oder bei GBIF.',
            'sources' => 'Quellen', 'by' => 'SaatPilot botanical synonyms',
        ],
    ];

    /**
     * Plain text. $mode is "synonyms", "vernacular" or "both". $limit 0 = all synonyms.
     *
     * @param array<string, mixed> $record
     */
    public static function text(array $record, string $mode = 'both', string $lang = 'en', int $limit = 0): string
    {
        $t = self::LABELS[$lang] ?? self::LABELS['en'];
        $by = $t['by'] . ' - ' . self::HOMEPAGE;
        if (empty($record['found'])) {
            return ($record['query'] ?? '') . "\n" . $t['not_found'] . "\n\n" . $by;
        }
        $lines = [$t['accepted'] . ': ' . $record['acceptedName']];
        if (!empty($record['matchedName']) && !in_array($record['matchedStatus'] ?? '', ['accepted', 'provisionally accepted'], true)) {
            $lines[] = $t['matched'] . ': ' . $record['matchedName'] . ' (' . ($record['matchedStatus'] ?? '') . ')';
        }
        $lines[] = $t['status'] . ': ' . ($record['acceptedStatus'] ?? '');
        if (!empty($record['family'])) {
            $lines[] = $t['family'] . ': ' . $record['family'];
        }
        if ($mode === 'synonyms' || $mode === 'both') {
            $synonyms = $record['synonyms'] ?? [];
            $shown = $limit > 0 ? array_slice($synonyms, 0, $limit) : $synonyms;
            $lines[] = '';
            $lines[] = $t['synonyms'] . ' (' . count($synonyms) . '):';
            foreach ($shown as $s) {
                $lines[] = ($s['kind'] === 'homotypic' ? '  = ' : '  - ') . $s['label'];
            }
            if ($limit > 0 && count($synonyms) > $limit) {
                $lines[] = '  … (+' . (count($synonyms) - $limit) . ')';
            }
            if ($synonyms === []) {
                $lines[] = '  ' . $t['none_syn'];
            }
        }
        if ($mode === 'vernacular' || $mode === 'both') {
            $names = $record['englishNames'] ?? [];
            $lines[] = '';
            $lines[] = $t['english'] . ' (' . count($names) . '):';
            $lines[] = '  ' . ($names !== [] ? implode(', ', $names) : $t['none_en']);
        }
        if (!empty($record['links'])) {
            $lines[] = '';
            $lines[] = $t['sources'] . ': ' . implode('  ', array_column($record['links'], 'url'));
        }
        $lines[] = '';
        $lines[] = $by;
        return implode("\n", $lines);
    }

    /**
     * Escaped HTML fragment (no inline styles; CSS classes prefixed "saatpilot-syn-").
     *
     * @param array<string, mixed> $record
     */
    public static function html(array $record, string $mode = 'both', string $lang = 'en', int $limit = 0): string
    {
        $t = self::LABELS[$lang] ?? self::LABELS['en'];
        $e = static fn (mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $credit = '<p class="saatpilot-syn-credit"><a href="' . self::HOMEPAGE . '" rel="noopener" target="_blank">'
            . $e($t['by']) . '</a></p>';
        if (empty($record['found'])) {
            return '<div class="saatpilot-syn-result saatpilot-syn-notfound"><p><strong>' . $e($record['query'] ?? '') . '</strong></p><p>'
                . $e($t['not_found']) . '</p>' . $credit . '</div>';
        }
        $html = '<div class="saatpilot-syn-result"><dl class="saatpilot-syn-facts">';
        $html .= '<dt>' . $e($t['accepted']) . '</dt><dd><strong>' . $e($record['acceptedName']) . '</strong></dd>';
        if (!empty($record['matchedName']) && !in_array($record['matchedStatus'] ?? '', ['accepted', 'provisionally accepted'], true)) {
            $html .= '<dt>' . $e($t['matched']) . '</dt><dd>' . $e($record['matchedName']) . ' (' . $e($record['matchedStatus'] ?? '') . ')</dd>';
        }
        $html .= '<dt>' . $e($t['status']) . '</dt><dd>' . $e($record['acceptedStatus'] ?? '') . '</dd>';
        if (!empty($record['family'])) {
            $html .= '<dt>' . $e($t['family']) . '</dt><dd>' . $e($record['family']) . '</dd>';
        }
        $html .= '</dl>';
        if ($mode === 'synonyms' || $mode === 'both') {
            $synonyms = $record['synonyms'] ?? [];
            $shown = $limit > 0 ? array_slice($synonyms, 0, $limit) : $synonyms;
            $html .= '<h4 class="saatpilot-syn-heading">' . $e($t['synonyms']) . ' (' . count($synonyms) . ')</h4>';
            if ($synonyms === []) {
                $html .= '<p>' . $e($t['none_syn']) . '</p>';
            } else {
                $html .= '<ul class="saatpilot-syn-list">';
                foreach ($shown as $s) {
                    $html .= '<li class="saatpilot-syn-' . ($s['kind'] === 'homotypic' ? 'homotypic' : 'heterotypic') . '">' . $e($s['label']) . '</li>';
                }
                if ($limit > 0 && count($synonyms) > $limit) {
                    $html .= '<li>… (+' . (count($synonyms) - $limit) . ')</li>';
                }
                $html .= '</ul>';
            }
        }
        if ($mode === 'vernacular' || $mode === 'both') {
            $names = $record['englishNames'] ?? [];
            $html .= '<h4 class="saatpilot-syn-heading">' . $e($t['english']) . ' (' . count($names) . ')</h4><p>'
                . ($names !== [] ? $e(implode(', ', $names)) : $e($t['none_en'])) . '</p>';
        }
        $links = [];
        foreach ($record['links'] ?? [] as $link) {
            if (str_starts_with($link['url'], 'https://www.catalogueoflife.org/') || str_starts_with($link['url'], 'https://www.gbif.org/')) {
                $links[] = '<a href="' . $e($link['url']) . '" rel="noopener" target="_blank">' . $e($link['source']) . '</a>';
            }
        }
        if ($links !== []) {
            $html .= '<p class="saatpilot-syn-sources">' . $e($t['sources']) . ': ' . implode(' · ', $links) . '</p>';
        }
        return $html . $credit . '</div>';
    }
}
