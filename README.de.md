# saatpilot/botanical-synonyms (PHP library)

*[English](README.md) | Deutsch*

Schlägt **botanische Synonyme**, den **akzeptierten Namen**, den **taxonomischen Status** und die **Familie** wissenschaftlicher Pflanzennamen nach (über den [Catalogue of Life](https://www.catalogueoflife.org)), dazu **englische Trivialnamen** (über [GBIF](https://www.gbif.org)), und **erkennt wissenschaftliche Pflanzennamen in Fließtext**. PHP 8.1+, PSR-4, keine Laufzeit-Abhängigkeiten außer `ext-json` und `ext-mbstring`. Die Bibliothek ist der gemeinsame Kern der SaatPilot-Portierungen für TYPO3, Drupal und Joomla.

## Installation

```bash
composer require saatpilot/botanical-synonyms
```

## Verwendung

```php
use SaatPilot\BotanicalSynonyms\Detector;
use SaatPilot\BotanicalSynonyms\Formatter;
use SaatPilot\BotanicalSynonyms\Lookup;

$record = (new Lookup())->lookup('Lycopersicon esculentum');
echo $record['acceptedName'];      // Solanum lycopersicum L.
echo $record['family'];            // Solanaceae
print_r(array_column($record['synonyms'], 'label'));

echo Formatter::text($record, 'both', 'de');   // Klartext mit deutschen Beschriftungen
echo Formatter::html($record);                  // maskiertes HTML-Fragment

$hits = (new Detector())->findPlantNames('Wir säen Nepeta cataria L. und Mentha x piperita aus.');
```

`Lookup::lookup()` liefert ein Array mit `found`, `acceptedName`, `acceptedStatus`, `matchedName`, `matchedStatus`, `rank`, `family`, `synonyms` (homotypische zuerst), `englishNames`, `links` und `source` (`col` oder `gbif` als Ersatz). Sind beide Dienste nicht erreichbar, wird eine `LookupException` geworfen. Für Caching, Proxy oder Tests lässt sich ein eigenes `fn (string $url): mixed` (liefert dekodiertes JSON) an `new Lookup()` übergeben.

## Tests

```bash
composer install && vendor/bin/phpunit            # Offline-Tests
SAATPILOT_LIVE=1 vendor/bin/phpunit               # inklusive Live-Test der Schnittstellen
```

Teil der SaatPilot-Familie „botanical synonyms“: Browser-Erweiterung, WordPress, Obsidian, Python, QGIS, LibreOffice, TYPO3, Drupal, Joomla, npm und VS Code. Übersicht: [github.com/saatpilot/botanical-synonyms](https://github.com/saatpilot/botanical-synonyms).

Von [SaatPilot](https://www.saatpilot.de), Online-Saatgutshop aus Deutschland. Quellcode: [https://github.com/saatpilot/botanical-synonyms-php](https://github.com/saatpilot/botanical-synonyms-php). Autor: Steffen Bauer.

## Datenquellen und Datenschutz

* Catalogue of Life (Datensatz `3LR`), `https://api.catalogueoflife.org`: akzeptierte Namen und Synonyme. [Nutzungsbedingungen](https://www.catalogueoflife.org/about/termsofuse)
* GBIF Backbone, `https://api.gbif.org`: englische Trivialnamen und Ersatz-Abgleich. [Nutzungsbedingungen](https://www.gbif.org/terms)

An diese beiden Schnittstellen wird nur der nachgeschlagene Pflanzenname gesendet. Die Erkennung von Pflanzennamen im Text läuft offline mit einer mitgelieferten Liste von rund 41.500 Pflanzengattungen aus dem Catalogue of Life.

## Lizenz

MIT-Lizenz, siehe `LICENSE`. © 2026 SaatPilot (Steffen Bauer), https://www.saatpilot.de
