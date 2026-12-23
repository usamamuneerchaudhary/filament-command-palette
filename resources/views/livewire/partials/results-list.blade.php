@php
    $itemClass = $itemClass ?? 'fi-cp-item';
    $resultsClass = $resultsClass ?? 'fi-cp-results command-palette-results';
@endphp

<ul
    :id="config.id + '-listbox'"
    role="listbox"
    aria-label="{{ __('command-palette::command-palette.a11y.results_label') }}"
    class="{{ $resultsClass }}"
    x-ref="results"
    x-show="!isLoading && !loadFailed && !showHelp && resultCount > 0"
    x-cloak
>
    <template x-for="item in flat" :key="item.id">
        <li role="presentation" class="fi-cp-row">
            <div
                x-show="item.type === 'header'"
                class="fi-cp-group-label"
                x-text="item.group"
            ></div>

            <a
                x-show="item.type === 'command'"
                :href="item.url || '#'"
                :id="optionId(item.position)"
                :data-index="item.position"
                role="option"
                :aria-selected="(selectedIndex === item.position).toString()"
                :target="item.openInNewTab ? '_blank' : null"
                :rel="item.openInNewTab ? 'noopener noreferrer' : null"
                class="fi-command-palette-link {{ $itemClass }}"
                x-bind:class="{ 'is-selected': selectedIndex === item.position }"
                x-on:mouseenter="selectedIndex = item.position"
                x-on:click="handleClick(item, $event)"
            >
                <span class="fi-cp-item-icon" x-html="item.iconHtml"></span>
                <span class="fi-cp-item-label" x-html="item.labelHtml"></span>
                <kbd
                    class="fi-cp-chord"
                    x-show="item.chord"
                    x-cloak
                    x-text="item.chord"
                    :aria-label="@js(__('command-palette::command-palette.a11y.chord', ['chord' => ':chord'])).replace(':chord', item.chord || '')"
                ></kbd>
                <span class="fi-cp-badge" x-show="item.badge" x-cloak x-text="item.badge"></span>
            </a>

            {{--
                Pointer only: a listbox may not contain buttons, and the keyboard
                reaches the same commands by stepping inside with Tab.
            --}}
            <div
                class="fi-cp-row-actions"
                aria-hidden="true"
                x-show="canDrill(item) || item.quickActions?.length"
                x-on:mouseenter="selectedIndex = item.position"
                x-on:mousedown.prevent
                x-on:click.self="handleClick(item, $event)"
            >
                <template x-for="action in visibleCommands(item.quickActions ?? [])" :key="action.id">
                    <button
                        type="button"
                        tabindex="-1"
                        class="fi-cp-quick"
                        x-text="action.label"
                        :title="action.label"
                        x-on:click="runQuickAction(action, item, $event)"
                    ></button>
                </template>

                <button
                    type="button"
                    tabindex="-1"
                    class="fi-cp-drill"
                    title="{{ __('command-palette::command-palette.a11y.show_actions') }}"
                    x-show="canDrill(item)"
                    x-on:click="selectedIndex = item.position; enterSubmenu(item)"
                >
                    <svg viewBox="0 0 20 20" fill="currentColor" class="fi-cp-chevron">
                        <path d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" fill-rule="evenodd" />
                    </svg>
                </button>
            </div>
        </li>
    </template>
</ul>
