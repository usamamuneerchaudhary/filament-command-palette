<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Usamamuneerchaudhary\CommandPalette\Contracts\CommandProvider;
use Usamamuneerchaudhary\CommandPalette\Contracts\SearchesCommands;
use Usamamuneerchaudhary\CommandPalette\Support\Providers\ActionCommandProvider;
use Usamamuneerchaudhary\CommandPalette\Support\Providers\ContextCommandProvider;
use Usamamuneerchaudhary\CommandPalette\Support\Providers\CustomCommandProvider;
use Usamamuneerchaudhary\CommandPalette\Support\Providers\NavigationCommandProvider;
use Usamamuneerchaudhary\CommandPalette\Support\Providers\PageCommandProvider;
use Usamamuneerchaudhary\CommandPalette\Support\Providers\RecordCommandProvider;
use Usamamuneerchaudhary\CommandPalette\Support\Providers\ResourceCommandProvider;

class CommandRegistry
{
    /** @var array<int, class-string<CommandProvider>> */
    public const DEFAULT_PROVIDERS = [
        NavigationCommandProvider::class,
        PageCommandProvider::class,
        ResourceCommandProvider::class,
        ActionCommandProvider::class,
        CustomCommandProvider::class,
    ];

    /** @var array<int, class-string<SearchesCommands>> */
    public const DEFAULT_SEARCH_PROVIDERS = [
        RecordCommandProvider::class,
    ];

    /**
     * Build every static command the current user is allowed to see.
     *
     * @return Collection<int, CommandItem>
     */
    public function all(?Panel $panel = null): Collection
    {
        $panel = $this->resolvePanel($panel);

        if (! $panel) {
            return collect();
        }

        $settings = PaletteSettings::for($panel);
        $commands = collect();

        foreach ($this->providers($settings) as $provider) {
            try {
                $commands = $commands->merge($provider->commands($panel));
            } catch (\Throwable $e) {
                ErrorReporter::report($e, $provider::class);
            }
        }

        return $this->withoutRepeatedPages($this->finalize($commands, $settings));
    }

    /**
     * Pages in the navigation are listed by the navigation provider and again
     * by the page provider. Keeps the navigation's entry, which has the group
     * the user knows it by.
     *
     * @param  Collection<int, CommandItem>  $commands
     * @return Collection<int, CommandItem>
     */
    protected function withoutRepeatedPages(Collection $commands): Collection
    {
        $isPage = fn (CommandItem $item): bool => str_starts_with($item->getId(), 'page:');
        $key = fn (CommandItem $item): string => $item->label.'|'.$item->url;
        $listed = $commands->reject($isPage)->map($key)->flip();

        return $commands
            ->reject(fn (CommandItem $item): bool => $isPage($item) && $listed->has($key($item)))
            ->values();
    }

    /**
     * Query the providers that need a search term, record search and anything
     * the application has added alongside it.
     *
     * @return Collection<int, CommandItem>
     */
    public function search(string $query, ?Panel $panel = null): Collection
    {
        $panel = $this->resolvePanel($panel);
        $query = trim($query);

        if (! $panel || $query === '') {
            return collect();
        }

        $settings = PaletteSettings::for($panel);

        if (! $settings->bool('record_search.enabled', true)) {
            return collect();
        }

        $limit = max(1, $settings->int('record_search.max_results', 15));
        $commands = collect();

        foreach ($this->searchProviders($settings) as $provider) {
            try {
                $commands = $commands->merge(
                    $provider->search($panel, $query, $limit - $commands->count())
                );
            } catch (\Throwable $e) {
                ErrorReporter::report($e, $provider::class);
            }

            if ($commands->count() >= $limit) {
                break;
            }
        }

        return $this->withAllowedQuickActions(
            $this->finalize($commands, $settings)->take($limit)->values(),
            $settings,
        );
    }

    /**
     * Look a command up by id, rebuilding it from scratch.
     *
     * Nothing here trusts the browser: the command is only returned if the
     * providers still produce it and it still passes authorization right now.
     */
    public function find(
        string $id,
        ?Panel $panel = null,
        ?string $query = null,
        ?PaletteContext $context = null,
        ?string $parentId = null,
    ): ?CommandItem {
        $panel = $this->resolvePanel($panel);
        $settings = PaletteSettings::for($panel);

        // The parent comes first: a page command may share an id with a record's
        // action, and the one under the parent is the one the user picked.
        if (filled($parentId) && ! hash_equals($parentId, $id)) {
            $parent = $this->find($parentId, $panel, $query, $context);

            if ($parent instanceof CommandItem && $parent->isAuthorized() && $parent->isDrillable()) {
                $found = $this->findInTree($id, collect([$parent]), settings: $settings, context: $context);

                if ($found instanceof CommandItem) {
                    return $found;
                }
            }

            // Never fall back to another command when the record is gone or out of reach.
            if (RecordReference::parse($parentId) !== null) {
                return null;
            }
        }

        $roots = $this->all($panel);

        if ($context instanceof PaletteContext) {
            $roots = $roots->concat($this->contextCommands($panel, $context));
        }

        $found = $this->findInTree($id, $roots, settings: $settings, context: $context);

        if ($found instanceof CommandItem) {
            return $found;
        }

        $recordItem = $this->recordCommand($id, $panel);

        if ($recordItem instanceof CommandItem) {
            $found = $this->findInTree($id, collect([$recordItem]), settings: $settings, context: $context);

            if ($found instanceof CommandItem) {
                return $found;
            }
        }

        // The search term comes from the browser, so it gets the same limits as typing it.
        if ($panel instanceof Panel && filled($query) && SearchLimiter::attempt($panel, SearchLimiter::LOOKUP)) {
            $query = mb_substr(trim($query), 0, $settings->recordSearchMaxCharacters());
            $found = $this->findInTree($id, $this->search($query, $panel), settings: $settings, context: $context);
        }

        return $found instanceof CommandItem ? $found : null;
    }

    /**
     * Record search limited to one resource, identified by its palette hash.
     *
     * @return Collection<int, CommandItem>
     */
    public function searchWithin(string $resourceHash, string $query, ?Panel $panel = null): Collection
    {
        $panel = $this->resolvePanel($panel);
        $query = trim($query);

        if (! $panel || $query === '') {
            return collect();
        }

        $resource = RecordReference::resourceByHash($panel, $resourceHash);

        if ($resource === null) {
            return collect();
        }

        $settings = PaletteSettings::for($panel);

        if (! $settings->bool('record_search.enabled', true)) {
            return collect();
        }

        $limit = max(1, $settings->int('record_search.max_results', 15));
        $commands = collect();

        foreach ($this->searchProviders($settings) as $provider) {
            if (! $provider instanceof RecordCommandProvider) {
                continue;
            }

            try {
                $commands = $commands->merge(
                    $provider->searchResource($panel, $resource, $query, $limit - $commands->count())
                );
            } catch (\Throwable $e) {
                ErrorReporter::report($e, $resource);
            }

            if ($commands->count() >= $limit) {
                break;
            }
        }

        return $this->withAllowedQuickActions(
            $this->finalize($commands, $settings)->take($limit)->values(),
            $settings,
        );
    }

    /**
     * Page and record commands for the screen currently open. They stay out of the static cache because the URL changes more often than the navigation.
     *
     * @return Collection<int, CommandItem>
     */
    public function contextCommands(?Panel $panel = null, ?PaletteContext $context = null): Collection
    {
        $panel = $this->resolvePanel($panel);

        if (! $panel || ! $context instanceof PaletteContext) {
            return collect();
        }

        $settings = PaletteSettings::for($panel);

        try {
            $commands = collect(app(ContextCommandProvider::class)->commands($panel, $context));
        } catch (\Throwable $e) {
            ErrorReporter::report($e);

            return collect();
        }

        return $this->finalize($commands, $settings);
    }

    /**
     * Loads a submenu after the parent is known, and stops at the depth cap.
     *
     * @return Collection<int, CommandItem>
     */
    public function childrenOf(CommandItem $parent, ?Panel $panel = null, ?PaletteContext $context = null): Collection
    {
        $panel = $this->resolvePanel($panel);

        if (! $panel || ! $parent->isDrillable()) {
            return collect();
        }

        $depth = $parent->getSubmenuDepth() + 1;
        $children = collect($parent->resolveChildren());
        $record = $parent->getBoundRecord() ?? $context?->record();

        $children->each(function (CommandItem $child) use ($depth, $record): void {
            $child->submenuDepth($depth);
            $child->bindRecord($record);

            if ($depth >= CommandItem::MAX_SUBMENU_DEPTH) {
                $child->children(null);
            }
        });

        return $this->finalize($children, PaletteSettings::for($panel));
    }

    /**
     * The array the browser receives. Cacheable because it contains no closures.
     *
     * @return array<int, array<string, mixed>>
     */
    public function payload(?Panel $panel = null): array
    {
        $panel = $this->resolvePanel($panel);

        if (! $panel) {
            return [];
        }

        $settings = PaletteSettings::for($panel);
        $ttl = $settings->cacheTtl();

        if ($ttl <= 0) {
            return $this->buildPayload($panel);
        }

        return $this->payloadsAsObjects(Cache::remember(
            $this->cacheKey($panel),
            $ttl,
            fn (): array => $this->payloadsAsArrays($this->buildPayload($panel)),
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function searchPayload(string $query, ?Panel $panel = null): array
    {
        return $this->search($query, $panel)
            ->map(fn (CommandItem $item): array => $item->toArray())
            ->values()
            ->all();
    }

    /**
     * Cache the browser payload (commands + icons) against a single `all()` build.
     *
     * @param  callable(Collection<int, CommandItem>): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberClient(Panel $panel, callable $callback): array
    {
        $ttl = PaletteSettings::for($panel)->cacheTtl();
        $build = fn (): array => $callback($this->all($panel));

        if ($ttl <= 0) {
            return $build();
        }

        $payload = Cache::remember(
            $this->cacheKey($panel).':client',
            $ttl,
            function () use ($build): array {
                $payload = $build();
                $payload['commands'] = $this->payloadsAsArrays($payload['commands'] ?? []);

                return $payload;
            },
        );
        $payload['commands'] = $this->payloadsAsObjects($payload['commands']);

        return $payload;
    }

    /**
     * Swaps the objects in serialized commands for arrays before caching. Apps can
     * set `cache.serializable_classes` to false, and then no object survives the cache.
     *
     * @param  array<int, mixed>  $commands
     * @return array<int, mixed>
     */
    protected function payloadsAsArrays(array $commands): array
    {
        return $this->castPayloads($commands, fn (mixed $payload): array => (array) $payload);
    }

    /**
     * Restores the objects after caching, so an empty payload reaches the browser as `{}`.
     *
     * @param  array<int, mixed>  $commands
     * @return array<int, mixed>
     */
    protected function payloadsAsObjects(array $commands): array
    {
        return $this->castPayloads($commands, fn (mixed $payload): object => (object) $payload);
    }

    /**
     * @param  array<int, mixed>  $commands
     * @param  \Closure(mixed): (array<string, mixed>|object)  $cast
     * @return array<int, mixed>
     */
    protected function castPayloads(array $commands, \Closure $cast): array
    {
        foreach ($commands as $index => $command) {
            if (! is_array($command)) {
                continue;
            }

            foreach (['eventPayload', 'mountActionArguments'] as $key) {
                if (array_key_exists($key, $command)) {
                    $commands[$index][$key] = $cast($command[$key]);
                }
            }
        }

        return $commands;
    }

    public function forget(?Panel $panel = null): void
    {
        $panel = $this->resolvePanel($panel);

        if ($panel) {
            Cache::forget($this->cacheKey($panel));
            Cache::forget($this->cacheKey($panel).':client');
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildPayload(Panel $panel): array
    {
        return $this->all($panel)
            ->map(fn (CommandItem $item): array => $item->toArray())
            ->values()
            ->all();
    }

    protected function cacheKey(Panel $panel): string
    {
        $userKey = 'guest';

        try {
            $userKey = (string) (Filament::auth()->id() ?? 'guest');
        } catch (\Throwable) {
            // Auth may not be resolvable outside a request; the guest key is fine.
        }

        $tenantKey = 'none';

        try {
            $tenantKey = (string) (Filament::getTenant()?->getKey() ?? 'none');
        } catch (\Throwable) {
            // No tenancy configured.
        }

        return implode(':', [
            'command-palette',
            $panel->getId(),
            $userKey,
            $tenantKey,
            app()->getLocale(),
            $this->authSignature($panel),
        ]);
    }

    /**
     * Finds a command by id, and only returns it when it and every parent above
     * it would be listed for this user. A hidden command is never runnable.
     *
     * @param  Collection<int, mixed>  $items
     * @param  mixed  $record  the record bound to the parent, handed to checks that take one
     */
    protected function findInTree(
        string $id,
        Collection $items,
        int $depth = 0,
        ?PaletteSettings $settings = null,
        ?PaletteContext $context = null,
        mixed $record = null,
    ): ?CommandItem {
        if ($depth > CommandItem::MAX_SUBMENU_DEPTH) {
            return null;
        }

        $settings ??= PaletteSettings::for();

        foreach ($items as $item) {
            if (! $item instanceof CommandItem) {
                continue;
            }

            if (hash_equals($item->getId(), $id)) {
                // childrenOf() falls back to the page's record for nested commands, so this has to match.
                if ($this->isListed($item, $settings, $depth > 0 ? ($record ?? $context?->record()) : null)) {
                    return $item->submenuDepth($depth);
                }

                continue;
            }

            if (! $item->isDrillable()) {
                continue;
            }

            $itemRecord = $item->getBoundRecord() ?? $record;
            $found = $this->findInTree($id, collect($item->resolveChildren()), $depth + 1, $settings, $context, $itemRecord);

            if ($found instanceof CommandItem
                && $this->isListed($item, $settings, $depth > 0 ? ($itemRecord ?? $context?->record()) : null)) {
                $found->bindRecord($found->getBoundRecord() ?? $item->getBoundRecord());

                return $found;
            }
        }

        return null;
    }

    /**
     * Whether the command passes its own checks and the panel gate, given the
     * record it is listed with. The command's own bound record is left as it was.
     */
    protected function isListed(CommandItem $item, PaletteSettings $settings, mixed $record): bool
    {
        $boundRecord = $item->getBoundRecord();
        $item->bindRecord($boundRecord ?? $record);

        try {
            return $this->finalize(collect([$item]), $settings)->isNotEmpty();
        } finally {
            $item->bindRecord($boundRecord);
        }
    }

    protected function authSignature(Panel $panel): string
    {
        $settings = PaletteSettings::for($panel);
        $custom = $settings->get('cache.signature');

        if ($custom !== null) {
            $encoded = is_scalar($custom) ? (string) $custom : json_encode($custom);

            return hash('xxh128', (string) $encoded);
        }

        $parts = [];

        try {
            $user = Filament::auth()->user();
        } catch (\Throwable) {
            $user = null;
        }

        if ($user === null) {
            return 'guest';
        }

        if (method_exists($user, 'getRoleNames')) {
            try {
                $parts[] = 'roles:'.$user->getRoleNames()->sort()->implode(',');
            } catch (\Throwable) {
                // Role APIs differ across auth stacks.
            }
        }

        if (method_exists($user, 'getPermissionNames')) {
            try {
                $parts[] = 'permissions:'.$user->getPermissionNames()->sort()->implode(',');
            } catch (\Throwable) {
                // Permission APIs differ across auth stacks.
            }
        }

        if ($parts === []) {
            return 'auth';
        }

        return hash('xxh128', implode('|', $parts));
    }

    /**
     * Drop hidden and unauthorized commands, remove duplicates, apply ordering.
     *
     * @param  Collection<int, mixed>  $commands
     * @return Collection<int, CommandItem>
     */
    protected function finalize(Collection $commands, PaletteSettings $settings): Collection
    {
        $gate = $settings->get('authorize');

        return $commands
            ->filter(fn (mixed $item): bool => $item instanceof CommandItem)
            ->filter(function (CommandItem $item): bool {
                try {
                    return $item->isVisible();
                } catch (\Throwable $e) {
                    ErrorReporter::report($e);

                    // A check that errors is treated as a denial.
                    return false;
                }
            })
            ->when(
                $gate instanceof \Closure,
                fn (Collection $items): Collection => $items->filter(
                    fn (CommandItem $item): bool => (bool) $gate($item)
                )
            )
            ->unique(fn (CommandItem $item): string => $item->getId())
            ->sortByDesc(fn (CommandItem $item): int => $item->priority)
            ->values();
    }

    /**
     * Holds quick actions to the same visibility, authorization and panel gate as any other command.
     *
     * @param  Collection<int, CommandItem>  $commands
     * @return Collection<int, CommandItem>
     */
    protected function withAllowedQuickActions(Collection $commands, PaletteSettings $settings): Collection
    {
        return $commands->each(fn (CommandItem $item): CommandItem => $item->quickActions(
            $this->finalize(collect($item->getQuickActions()), $settings)
                ->take(CommandItem::MAX_QUICK_ACTIONS)
                ->all()
        ));
    }

    /**
     * @return array<int, CommandProvider>
     */
    protected function providers(PaletteSettings $settings): array
    {
        return $this->instantiate(
            $settings->array('providers', self::DEFAULT_PROVIDERS),
            CommandProvider::class,
        );
    }

    /**
     * @return array<int, SearchesCommands>
     */
    protected function searchProviders(PaletteSettings $settings): array
    {
        return $this->instantiate(
            $settings->array('search_providers', self::DEFAULT_SEARCH_PROVIDERS),
            SearchesCommands::class,
        );
    }

    /**
     * Rebuilds the command for a record id, or null when the id is unknown.
     */
    protected function recordCommand(string $id, ?Panel $panel): ?CommandItem
    {
        if (! $panel instanceof Panel || RecordReference::parse($id) === null) {
            return null;
        }

        $resolved = RecordReference::resolve($id, $panel);

        if ($resolved === null) {
            return null;
        }

        [$resource, $record] = $resolved;

        try {
            return app(RecordCommandProvider::class)->commandFor($resource, $record);
        } catch (\Throwable $e) {
            ErrorReporter::report($e, $resource);

            return null;
        }
    }

    /**
     * @param  array<int, mixed>  $classes
     * @return array<int, mixed>
     */
    protected function instantiate(array $classes, string $contract): array
    {
        $resolved = [];

        foreach ($classes as $class) {
            try {
                $instance = is_object($class) ? $class : app($class);
            } catch (\Throwable $e) {
                ErrorReporter::report($e, is_string($class) ? $class : get_debug_type($class));

                continue;
            }

            if ($instance instanceof $contract) {
                $resolved[] = $instance;
            }
        }

        return $resolved;
    }

    protected function resolvePanel(?Panel $panel): ?Panel
    {
        if ($panel) {
            return $panel;
        }

        try {
            return Filament::getCurrentOrDefaultPanel();
        } catch (\Throwable) {
            return null;
        }
    }
}
