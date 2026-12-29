<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support\Providers;

use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Usamamuneerchaudhary\CommandPalette\Contracts\SearchesCommands;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;
use Usamamuneerchaudhary\CommandPalette\Support\ErrorReporter;
use Usamamuneerchaudhary\CommandPalette\Support\PaletteSettings;
use Usamamuneerchaudhary\CommandPalette\Support\RecordReference;

class RecordCommandProvider implements SearchesCommands
{
    use NormalizesIcons;
    use ReadsResultActions;

    /** How many times Scout is asked for a longer list before settling for what it found. */
    protected const int SCOUT_ATTEMPTS = 3;

    public function search(Panel $panel, string $query, int $limit): iterable
    {
        $commands = collect();
        $settings = PaletteSettings::for($panel);
        $minCharacters = $settings->recordSearchMinCharacters();

        if (mb_strlen($query) < $minCharacters) {
            return $commands;
        }

        try {
            foreach ($panel->getResources() as $resource) {
                if ($commands->count() >= $limit) {
                    break;
                }

                if (! is_string($resource) || ! is_subclass_of($resource, Resource::class)) {
                    continue;
                }

                $commands = $commands->merge(
                    $this->searchResource($panel, $resource, $query, $limit - $commands->count())
                );
            }
        } catch (\Throwable $e) {
            ErrorReporter::report($e);
        }

        return $commands;
    }

    /**
     * @param  class-string<resource>  $resource
     * @return Collection<int, CommandItem>
     */
    public function searchResource(Panel $panel, string $resource, string $query, int $limit): Collection
    {
        $commands = collect();
        $settings = PaletteSettings::for($panel);

        if ($limit < 1 || ! $this->isSearchable($resource)) {
            return $commands;
        }

        if ($this->replacesGlobalSearch($resource)) {
            return $this->curatedCommands($resource, $query, $limit, $settings);
        }

        foreach ($this->recordsFor($resource, $query, $limit, $settings) as $record) {
            if ($commands->count() >= $limit) {
                break;
            }

            $item = $this->searchedCommand($resource, $record);

            if ($item instanceof CommandItem) {
                $commands->push($item);
            }
        }

        return $commands;
    }

    /**
     * Builds a drillable record command, or null when the record has no URL.
     * A `$result` from the resource's own search supplies the title, URL,
     * details and actions instead of the resource's defaults.
     *
     * @param  class-string<resource>  $resource
     */
    public function commandFor(string $resource, Model $record, ?GlobalSearchResult $result = null): ?CommandItem
    {
        $key = $record->getKey();

        if (! is_int($key) && ! is_string($key)) {
            return null;
        }

        try {
            $item = $this->commandFrom(
                $resource,
                title: $result === null ? $resource::getGlobalSearchResultTitle($record) : $result->title,
                url: $result === null ? $resource::getGlobalSearchResultUrl($record) : $result->url,
                details: $result === null ? $resource::getGlobalSearchResultDetails($record) : $result->details,
                actions: $result === null ? $resource::getGlobalSearchResultActions($record) : $result->actions,
                record: $record,
            );
        } catch (\Throwable $e) {
            ErrorReporter::report($e, $resource);

            return null;
        }

        return $item
            ?->id(RecordReference::id($resource, $key))
            ->badge((string) __('command-palette::command-palette.badges.record'))
            ->bindRecord($record)
            ->drillDown(fn (): array => app(RecordActionProvider::class)->commands($resource, $record));
    }

    /**
     * A record command as search results show it, with its quick actions.
     *
     * @param  class-string<resource>  $resource
     */
    protected function searchedCommand(string $resource, Model $record, ?GlobalSearchResult $result = null): ?CommandItem
    {
        return $this->commandFor($resource, $record, $result)
            ?->quickActions(app(RecordActionProvider::class)->quickCommands($resource, $record));
    }

    /**
     * @param  class-string<resource>  $resource
     * @param  array<string, mixed>  $details
     * @param  array<int, mixed>  $actions
     */
    protected function commandFrom(
        string $resource,
        mixed $title,
        ?string $url,
        array $details,
        array $actions,
        ?Model $record = null,
    ): ?CommandItem {
        [$label, $htmlLabel] = $this->labels($title);

        if (blank($label) || blank($url)) {
            return null;
        }

        $details = $this->detailsFromArray($details);

        return CommandItem::make(
            label: $label,
            url: $url,
            group: $this->stringify($resource::getPluralModelLabel(), class_basename($resource)),
            icon: $this->normalizeIcon($resource::getNavigationIcon(), Heroicon::OutlinedDocumentText),
        )
            ->description($this->summarize($details))
            ->preview($details)
            ->htmlLabel($htmlLabel)
            ->resultActions($this->linkActions($actions, $record));
    }

    /**
     * Whether the resource has its own getGlobalSearchResults(), which may
     * leave records out or add results that are not records.
     *
     * @param  class-string<resource>  $resource
     */
    protected function replacesGlobalSearch(string $resource): bool
    {
        return (new \ReflectionMethod($resource, 'getGlobalSearchResults'))->getDeclaringClass()->getName() !== Resource::class;
    }

    /**
     * What the resource's own search returns. Filament's results carry no
     * record, so they are matched by URL to keep the record's submenu and
     * quick actions. A result that matches none is a plain link.
     *
     * @param  class-string<resource>  $resource
     * @return Collection<int, CommandItem>
     */
    protected function curatedCommands(string $resource, string $query, int $limit, PaletteSettings $settings): Collection
    {
        try {
            $results = $resource::getGlobalSearchResults($query)->take($limit);

            $records = $results->isEmpty()
                ? collect()
                : $this->recordsFor($resource, $query, $resource::getGlobalSearchResultsLimit(), $settings)
                    ->keyBy(fn (Model $record): string => (string) $resource::getGlobalSearchResultUrl($record));

            return $results
                ->map(function (GlobalSearchResult $result) use ($resource, $records): ?CommandItem {
                    $record = $records->get($result->url);

                    return $record instanceof Model
                        ? $this->searchedCommand($resource, $record, $result)
                        : $this->commandFrom($resource, $result->title, $result->url, $result->details, $result->actions);
                })
                ->filter()
                ->values();
        } catch (\Throwable $e) {
            ErrorReporter::report($e, $resource);

            return collect();
        }
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    protected function isSearchable(string $resource): bool
    {
        try {
            if (method_exists($resource, 'canGloballySearch') && ! $resource::canGloballySearch()) {
                return false;
            }

            if (method_exists($resource, 'canAccess') && ! $resource::canAccess()) {
                return false;
            }

            if (method_exists($resource, 'canViewAny') && ! $resource::canViewAny()) {
                return false;
            }

            return method_exists($resource, 'getGlobalSearchResults');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Prefers Scout keys when enabled, then falls back to Filament global search.
     *
     * @param  class-string<resource>  $resource
     * @return Collection<int, Model>
     */
    protected function recordsFor(string $resource, string $query, int $limit, PaletteSettings $settings): Collection
    {
        if ($this->shouldUseScout($resource, $settings)) {
            $scouted = $this->scoutRecords($resource, $query, $limit);

            if ($scouted !== null) {
                return $scouted;
            }
        }

        try {
            $builder = $resource::getGlobalSearchEloquentQuery();
            $this->constrainGlobalSearch($resource, $builder, $query);

            if (method_exists($resource, 'modifyGlobalSearchQuery')) {
                $resource::modifyGlobalSearchQuery($builder, $query);
            }

            return $builder
                ->limit(max(1, $limit))
                ->get()
                ->values();
        } catch (\Throwable $e) {
            ErrorReporter::report($e, $resource);

            return collect();
        }
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function constrainGlobalSearch(string $resource, Builder $query, string $search): void
    {
        if (! method_exists($resource, 'applyGlobalSearchAttributeConstraints')) {
            return;
        }

        $method = new \ReflectionMethod($resource, 'applyGlobalSearchAttributeConstraints');
        $method->invoke(null, $query, $search);
    }

    /**
     * Uses Scout only when it is enabled and the resource model is searchable.
     *
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    protected function shouldUseScout(string $resource, PaletteSettings $settings): bool
    {
        if (! $settings->bool('scout.enabled', false)) {
            return false;
        }

        $trait = 'Laravel\\Scout\\Searchable';

        if (! trait_exists($trait)) {
            return false;
        }

        try {
            $model = $resource::getModel();
        } catch (\Throwable) {
            return false;
        }

        return in_array($trait, class_uses_recursive($model), true);
    }

    /**
     * Looks up Scout keys, then reloads the models through Filament's query.
     *
     * @param  class-string<resource>  $resource
     * @return Collection<int, Model>|null
     */
    protected function scoutRecords(string $resource, string $query, int $limit): ?Collection
    {
        try {
            $model = $resource::getModel();

            if (! method_exists($model, 'search')) {
                return null;
            }

            $take = max(1, $limit);

            // Scout searches the whole index, so records the resource query leaves
            // out (another tenant's, for example) use up its limit. Ask for more then.
            for ($attempt = 1; ; $attempt++) {
                $keys = $this->scoutKeys($model, $query, $take);

                if ($keys === []) {
                    return collect();
                }

                $records = $this->recordsForKeys($resource, $query, $keys);

                if ($records->count() >= $limit || count($keys) < $take || $attempt === self::SCOUT_ATTEMPTS) {
                    return $records->take($limit)->values();
                }

                $take *= 5;
            }
        } catch (\Throwable $e) {
            ErrorReporter::report($e, $resource);

            return null;
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<int, int|string>
     */
    protected function scoutKeys(string $model, string $query, int $take): array
    {
        if (! method_exists($model, 'search')) {
            return [];
        }

        $builder = $model::{'search'}($query);

        if (method_exists($builder, 'take')) {
            $builder->take($take);
        }

        $keys = method_exists($builder, 'keys') ? $builder->keys() : [];

        return array_values($keys instanceof Collection ? $keys->all() : (array) $keys);
    }

    /**
     * Reloads Scout's matches through Filament's query, in Scout's order.
     *
     * @param  class-string<resource>  $resource
     * @param  array<int, int|string>  $keys
     * @return Collection<int, Model>
     */
    protected function recordsForKeys(string $resource, string $query, array $keys): Collection
    {
        $eloquent = $resource::getGlobalSearchEloquentQuery()->whereKey($keys);

        if (method_exists($resource, 'modifyGlobalSearchQuery')) {
            $resource::modifyGlobalSearchQuery($eloquent, $query);
        }

        $order = array_flip(array_map('strval', $keys));

        return $eloquent
            ->get()
            ->sortBy(fn (Model $record): int => $order[(string) $record->getKey()] ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * Splits an Htmlable title into plain text and HTML for the preview pane.
     *
     * @return array{0: string, 1: ?string}
     */
    protected function labels(mixed $title): array
    {
        if ($title instanceof Htmlable) {
            $html = $title->toHtml();

            return [
                trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                $html,
            ];
        }

        return [$this->stringify($title), null];
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, string>
     */
    protected function detailsFromArray(array $details): array
    {
        $clean = [];

        foreach ($details as $key => $value) {
            $value = $this->stringify($value);

            if (filled($value)) {
                $clean[(string) $key] = $value;
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, string>  $details
     */
    protected function summarize(array $details): ?string
    {
        if ($details === []) {
            return null;
        }

        return collect($details)
            ->map(fn (string $value, string $key): string => "{$key}: {$value}")
            ->take(2)
            ->implode(' · ');
    }
}
