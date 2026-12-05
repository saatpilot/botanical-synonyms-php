# saatpilot/botanical-synonyms (PHP library)

*English | [Deutsch](README.de.md)*

Look up **botanical synonyms**, the **accepted name**, **taxonomic status** and **family** of any scientific plant name (via the [Catalogue of Life](https://www.catalogueoflife.org)), plus **English common names** (via [GBIF](https://www.gbif.org)), and **detect scientific plant names in plain text**. PHP 8.1+, PSR-4, no runtime dependencies besides `ext-json` and `ext-mbstring`. It is the shared core of the SaatPilot ports for TYPO3, Drupal and Joomla.

## Install

```bash
composer require saatpilot/botanical-synonyms
```

## Usage

```php
use SaatPilot\BotanicalSynonyms\Detector;
use SaatPilot\BotanicalSynonyms\Formatter;
use SaatPilot\BotanicalSynonyms\Lookup;

$record = (new Lookup())->lookup('Lycopersicon esculentum');
echo $record['acceptedName'];      // Solanum lycopersicum L.
echo $record['family'];            // Solanaceae
print_r(array_column($record['synonyms'], 'label'));
print_r($record['englishNames']);  // ["Garden Tomato", "Tomato"]

echo Formatter::text($record, 'both', 'de');   // plain text, German labels
echo Formatter::html($record);                  // escaped HTML fragment

$hits = (new Detector())->findPlantNames('We sowed Nepeta cataria L. and Mentha x piperita.');
// [['start' => 9, 'end' => 26, 'lookupName' => 'Nepeta cataria', 'displayName' => 'Nepeta cataria L.'], ...]
```

`Lookup::lookup()` returns an array with `found`, `acceptedName`, `acceptedStatus`, `matchedName`, `matchedStatus`, `rank`, `family`, `synonyms` (homotypic first), `englishNames`, `links` and `source` (`col` or `gbif` fallback). It throws `LookupException` if both services are unreachable. Pass your own `fn (string $url): mixed` (returns decoded JSON) to `new Lookup()` for caching, proxies or tests.

## Tests

```bash
composer install && vendor/bin/phpunit            # offline tests
SAATPILOT_LIVE=1 vendor/bin/phpunit               # includes a live API test
```

Part of the SaatPilot botanical synonyms family: browser extension, WordPress, Obsidian, Python, QGIS, LibreOffice, TYPO3, Drupal, Joomla, npm and VS Code. Overview: [github.com/saatpilot/botanical-synonyms](https://github.com/saatpilot/botanical-synonyms).

Made by [SaatPilot](https://www.saatpilot.de), online seed shop from Germany. Source: [https://github.com/saatpilot/botanical-synonyms-php](https://github.com/saatpilot/botanical-synonyms-php). Author: Steffen Bauer.

## Data sources and privacy

* Catalogue of Life checklist (dataset `3LR`), `https://api.catalogueoflife.org`: accepted names and synonyms. [Terms](https://www.catalogueoflife.org/about/termsofuse)
* GBIF backbone, `https://api.gbif.org`: English common names and fallback matching. [Terms](https://www.gbif.org/terms)

Only the plant name that is looked up is sent to these two APIs. Plant name detection in text runs offline with a bundled list of about 41,500 plant genera from the Catalogue of Life.

## License

MIT License, see `LICENSE`. © 2026 SaatPilot (Steffen Bauer), https://www.saatpilot.de
