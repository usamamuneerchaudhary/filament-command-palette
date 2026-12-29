<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support\Providers;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;

trait ReadsResultActions
{
    /**
     * The global-search actions the user may see that navigate by URL. The
     * preview pane and the record's submenu both list these, so they are
     * checked in one place.
     *
     * @param  array<int, mixed>  $actions
     * @return array<int, array{label: string, url: string, openInNewTab: bool}>
     */
    protected function linkActions(array $actions, ?Model $record): array
    {
        $out = [];

        foreach ($actions as $action) {
            if (! $action instanceof Action) {
                continue;
            }

            try {
                // Filament binds the record too, so closures like `->url(fn ($record) => ...)` work.
                if ($record !== null && ! $action->hasRecord()) {
                    $action->record($record);
                }

                if (! $action->isVisible() || $action->hasModal()) {
                    continue;
                }

                $url = CommandItem::safeUrl($action->getUrl());
                $label = strip_tags((string) $action->getLabel());
                $openInNewTab = $action->shouldOpenUrlInNewTab();
            } catch (\Throwable) {
                continue;
            }

            if (blank($url) || $label === '') {
                continue;
            }

            $out[] = [
                'label' => $label,
                'url' => $url,
                'openInNewTab' => $openInNewTab,
            ];
        }

        return $out;
    }
}
