<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support;

use Filament\Pages\Page as FilamentPage;
use Filament\Panel;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Usamamuneerchaudhary\CommandPalette\Contracts\HasPaletteCommands;

class PaletteContext
{
    protected ?Model $record = null;

    protected bool $recordLoaded = false;

    /**
     * @param  class-string|null  $pageClass
     */
    public function __construct(
        public readonly ?string $pageClass,
        public readonly int|string|null $recordKey,
        protected readonly ?Panel $panel,
    ) {}

    public static function empty(?Panel $panel = null): self
    {
        return new self(null, null, $panel);
    }

    public static function resolve(Panel $panel, ?string $pageClass, mixed $recordKey): self
    {
        $class = self::normalizeClass($pageClass);

        if ($class === null || ! self::isRegistered($panel, $class)) {
            return self::empty($panel);
        }

        $context = new self($class, self::normalizeKey($recordKey), $panel);

        return $context->isAccessible() ? $context : self::empty($panel);
    }

    /**
     * @return class-string|null
     */
    public function pageClass(): ?string
    {
        return $this->pageClass;
    }

    /**
     * @return class-string<resource>|null
     */
    public function resourceClass(): ?string
    {
        if ($this->pageClass === null) {
            return null;
        }

        if (is_subclass_of($this->pageClass, Resource::class)) {
            return $this->pageClass;
        }

        if (is_subclass_of($this->pageClass, ResourcePage::class)) {
            try {
                $resource = $this->pageClass::getResource();
            } catch (\Throwable) {
                return null;
            }

            return is_string($resource) && is_subclass_of($resource, Resource::class)
                ? $resource
                : null;
        }

        return null;
    }

    /**
     * @return list<class-string>
     */
    public function commandSources(): array
    {
        $sources = [];

        foreach ([$this->pageClass(), $this->resourceClass()] as $class) {
            if (is_string($class) && is_subclass_of($class, HasPaletteCommands::class)) {
                $sources[] = $class;
            }
        }

        return array_values(array_unique($sources));
    }

    /**
     * The record on screen. The browser sends the primary key Livewire keeps
     * in the page's snapshot, which is not always the key in the URL.
     */
    public function record(): ?Model
    {
        if ($this->recordLoaded) {
            return $this->record;
        }

        $this->recordLoaded = true;

        $resource = $this->resourceClass();
        $key = $this->recordKey;

        if ($resource === null || $key === null) {
            return null;
        }

        try {
            $record = $resource::getRecordRouteBindingEloquentQuery()->whereKey($key)->first();
        } catch (\Throwable $e) {
            ErrorReporter::report($e, $resource);

            return null;
        }

        return $this->record = $record instanceof Model ? $record : null;
    }

    /**
     * Whether Filament would let this user open the page. The page class and
     * the record key come from the browser, so neither says the user is there.
     */
    protected function isAccessible(): bool
    {
        $pageClass = $this->pageClass;

        if ($pageClass === null) {
            return false;
        }

        try {
            $resource = $this->resourceClass();

            if ($resource !== null && ! $resource::canAccess()) {
                return false;
            }

            $record = $this->record();

            if (is_subclass_of($pageClass, ResourcePage::class)) {
                if (! $pageClass::canAccess($record === null ? [] : ['record' => $record])) {
                    return false;
                }
            } elseif (is_subclass_of($pageClass, FilamentPage::class) && ! $pageClass::canAccess()) {
                return false;
            }

            if ($resource === null) {
                return true;
            }

            return match (true) {
                is_subclass_of($pageClass, CreateRecord::class) => $resource::canCreate(),
                is_subclass_of($pageClass, EditRecord::class) => $record !== null && $resource::canEdit($record),
                is_subclass_of($pageClass, ViewRecord::class) => $record !== null && $resource::canView($record),
                default => $record === null || $resource::canView($record) || $resource::canEdit($record),
            };
        } catch (\Throwable $e) {
            ErrorReporter::report($e, $pageClass);

            return false;
        }
    }

    /**
     * @return class-string|null
     */
    public static function normalizeClass(?string $pageClass): ?string
    {
        if (blank($pageClass)) {
            return null;
        }

        if (class_exists($pageClass)) {
            return $pageClass;
        }

        $registryClass = 'Livewire\\Mechanisms\\ComponentRegistry';

        if (! class_exists($registryClass)) {
            return null;
        }

        try {
            $resolved = app($registryClass)->getClass($pageClass);
        } catch (\Throwable) {
            return null;
        }

        return is_string($resolved) && class_exists($resolved) ? $resolved : null;
    }

    protected static function normalizeKey(mixed $recordKey): int|string|null
    {
        if (is_int($recordKey)) {
            return $recordKey;
        }

        if (is_string($recordKey) && $recordKey !== '') {
            return $recordKey;
        }

        return null;
    }

    /**
     * @param  class-string  $class
     */
    public static function isRegistered(Panel $panel, string $class): bool
    {
        if (! is_subclass_of($class, FilamentPage::class) && ! is_subclass_of($class, Resource::class)) {
            return false;
        }

        try {
            foreach ($panel->getPages() as $page) {
                if ($page === $class) {
                    return true;
                }
            }

            foreach ($panel->getResources() as $resource) {
                if ($resource === $class) {
                    return true;
                }

                if (! is_string($resource) || ! method_exists($resource, 'getPages')) {
                    continue;
                }

                foreach ($resource::getPages() as $registration) {
                    $page = $registration instanceof PageRegistration
                        ? $registration->getPage()
                        : (is_string($registration) ? $registration : null);

                    if ($page === $class) {
                        return true;
                    }
                }
            }
        } catch (\Throwable $e) {
            ErrorReporter::report($e);

            return false;
        }

        return false;
    }
}
