<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support\Providers;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Usamamuneerchaudhary\CommandPalette\Contracts\CommandProvider;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;
use Usamamuneerchaudhary\CommandPalette\Support\ErrorReporter;
use Usamamuneerchaudhary\CommandPalette\Support\PaletteSettings;
use Usamamuneerchaudhary\CommandPalette\Support\PanelAccess;

class ActionCommandProvider implements CommandProvider
{
    public function commands(Panel $panel): iterable
    {
        $settings = PaletteSettings::for($panel);
        $enabled = $settings->array('built_in_commands', []);
        $group = (string) __('command-palette::command-palette.groups.actions');

        $commands = collect();

        if ($enabled['theme'] ?? true) {
            foreach (['light', 'dark', 'system'] as $mode) {
                $commands->push(
                    CommandItem::make(
                        label: (string) __("command-palette::command-palette.commands.theme.{$mode}"),
                        group: $group,
                        icon: match ($mode) {
                            'light' => Heroicon::OutlinedSun,
                            'dark' => Heroicon::OutlinedMoon,
                            default => Heroicon::OutlinedComputerDesktop,
                        },
                        keywords: ['theme', 'appearance', 'colour', 'color', 'contrast', $mode],
                    )
                        ->id('action:theme:'.$mode)
                        ->dispatch('command-palette-set-theme', ['theme' => $mode])
                );
            }
        }

        if (($enabled['profile'] ?? true) && filled($url = $this->profileUrl($panel))) {
            $commands->push(
                CommandItem::make(
                    label: (string) __('command-palette::command-palette.commands.profile'),
                    url: $url,
                    group: $group,
                    icon: Heroicon::OutlinedUserCircle,
                    keywords: ['account', 'settings', 'me'],
                )->id('action:profile')
            );
        }

        if ($enabled['panels'] ?? false) {
            $commands = $commands->merge($this->panelCommands($panel, $group));
        }

        if ($this->tenantsEnabled($settings, $panel)) {
            $menu = $this->tenantMenu($panel, $group);

            if ($menu instanceof CommandItem) {
                $commands->push($menu);
            }
        }

        if (($enabled['clear_recents'] ?? true) && $settings->bool('recents.enabled', true)) {
            $commands->push(
                CommandItem::make(
                    label: (string) __('command-palette::command-palette.commands.clear_recents'),
                    group: $group,
                    icon: Heroicon::OutlinedClock,
                    keywords: ['recent', 'history', 'clear', 'reset', 'forget'],
                )
                    ->id('action:clear-recents')
                    ->priority(-5)
                    ->dispatch('command-palette-clear-recents')
            );
        }

        if ($enabled['logout'] ?? true) {
            $commands->push(
                CommandItem::make(
                    label: (string) __('command-palette::command-palette.commands.logout'),
                    group: $group,
                    icon: Heroicon::OutlinedArrowLeftOnRectangle,
                    keywords: ['sign out', 'exit', 'leave'],
                )
                    ->id('action:logout')
                    ->priority(-10)
                    ->authorize(fn (): bool => Filament::auth()->check())
                    ->action(function () use ($panel): string {
                        Filament::auth()->logout();

                        session()->invalidate();
                        session()->regenerateToken();

                        return $panel->getLoginUrl() ?? url('/');
                    })
            );
        }

        return $commands;
    }

    protected function profileUrl(Panel $panel): ?string
    {
        try {
            return $panel->getProfileUrl();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return Collection<int, CommandItem>
     */
    protected function panelCommands(Panel $current, string $group): Collection
    {
        $commands = collect();

        try {
            foreach (Filament::getPanels() as $panel) {
                if ($panel->getId() === $current->getId()) {
                    continue;
                }

                if (! PanelAccess::check($panel)) {
                    continue;
                }

                $url = $panel->getUrl();

                if (blank($url)) {
                    continue;
                }

                $commands->push(
                    CommandItem::make(
                        label: (string) __('command-palette::command-palette.commands.switch_panel', [
                            'panel' => str($panel->getId())->headline()->toString(),
                        ]),
                        url: $url,
                        group: $group,
                        icon: Heroicon::OutlinedSquares2x2,
                        keywords: ['panel', 'switch', $panel->getId()],
                    )->id('action:panel:'.$panel->getId())
                );
            }
        } catch (\Throwable $e) {
            ErrorReporter::report($e);
        }

        return $commands;
    }

    /**
     * Shows tenant switching when the panel has tenancy and the setting allows it.
     */
    protected function tenantsEnabled(PaletteSettings $settings, Panel $panel): bool
    {
        $enabled = $settings->array('built_in_commands', []);

        if (! array_key_exists('tenants', $enabled)) {
            return $panel->hasTenancy();
        }

        $value = $enabled['tenants'];

        if ($value === null) {
            return $panel->hasTenancy();
        }

        return (bool) $value && $panel->hasTenancy();
    }

    /**
     * Collapses tenant switching into one parent command.
     */
    protected function tenantMenu(Panel $panel, string $group): ?CommandItem
    {
        $children = $this->tenantCommands($panel, $group);

        if ($children->isEmpty()) {
            return null;
        }

        return CommandItem::make(
            label: (string) __('command-palette::command-palette.commands.switch_tenant_menu'),
            group: $group,
            icon: Heroicon::OutlinedBuildingOffice2,
            keywords: ['tenant', 'team', 'organisation', 'organization', 'workspace', 'switch'],
        )
            ->id('action:tenants')
            ->children(fn (): Collection => $this->tenantCommands($panel, $group));
    }

    /**
     * @return Collection<int, CommandItem>
     */
    protected function tenantCommands(Panel $panel, string $group): Collection
    {
        $commands = collect();

        try {
            $user = Filament::auth()->user();
            $current = Filament::getTenant();

            if (! $user || ! method_exists($panel, 'getTenants')) {
                return $commands;
            }

            foreach ($panel->getTenants($user) ?? [] as $tenant) {
                if ($current && $current->getKey() === $tenant->getKey()) {
                    continue;
                }

                $label = Filament::getTenantName($tenant);

                $commands->push(
                    CommandItem::make(
                        label: (string) __('command-palette::command-palette.commands.switch_tenant', [
                            'tenant' => $label,
                        ]),
                        url: Filament::getUrl($tenant),
                        group: $group,
                        icon: Heroicon::OutlinedBuildingOffice2,
                        keywords: ['tenant', 'team', 'organisation', 'organization', 'workspace', $label],
                    )->id('action:tenant:'.$tenant->getKey())
                );
            }
        } catch (\Throwable $e) {
            ErrorReporter::report($e);
        }

        return $commands;
    }
}
