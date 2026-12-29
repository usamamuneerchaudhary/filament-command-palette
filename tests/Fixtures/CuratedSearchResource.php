<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Support\Collection;

/**
 * Replaces Filament's global search: leaves some records out, renames the
 * rest and adds a result that is not a record at all.
 */
class CuratedSearchResource extends SearchableUserResource
{
    public static function getGlobalSearchResults(string $search): Collection
    {
        return parent::getGlobalSearchResults($search)
            ->reject(fn (GlobalSearchResult $result): bool => str_contains((string) $result->title, 'Secret'))
            ->map(fn (GlobalSearchResult $result): GlobalSearchResult => new GlobalSearchResult('Curated '.$result->title, $result->url))
            ->push(new GlobalSearchResult('People report', '/reports/people', ['Period' => 'May']))
            ->values();
    }
}
