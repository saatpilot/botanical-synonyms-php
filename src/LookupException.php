<?php

declare(strict_types=1);

namespace SaatPilot\BotanicalSynonyms;

/**
 * Raised when Catalogue of Life and GBIF cannot be reached (network or HTTP error).
 */
final class LookupException extends \RuntimeException
{
}
