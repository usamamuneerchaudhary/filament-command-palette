@once
    <script>
        document.addEventListener('alpine:init', () => {
            if (window.__filamentCommandPaletteRegistered) return
            window.__filamentCommandPaletteRegistered = true

@include('command-palette::livewire.partials.search-functions')

            Alpine.data('filamentCommandPalette', (config) => ({
                config,
                isOpen: false,
                isLoading: false,
                isSearchingRecords: false,
                hasLoaded: false,
                loadFailed: false,
                query: '',
                mode: null,
                commands: [],
                icons: {},
                records: [],
                recordsTerm: null,
                recents: [],
                pins: [],
                searchScope: null,
                selectedIndex: 0,
                lastFocused: null,
                searchToken: 0,
                searchTimer: null,
                stack: [],
                breadcrumbs: [],
                submenuCommands: null,
                isLoadingSubmenu: false,
                submenuToken: 0,
                pageClass: null,
                recordKey: null,
                hostComponentId: null,
                hasTableSelection: false,
                pendingChord: null,
                chordTimer: null,
                listeners: [],

                init() {
                    this.forgetSharedStorage()
                    this.recents = this.readRecents()
                    this.pins = this.readPins()
                    this.bindChords()
                    this.bindPinShortcut()
                    this.listen('command-palette-clear-recents', () => this.clearRecents())
                    this.$watch('query', () => {
                        this.selectedIndex = 0
                        this.parseMode()
                        this.queueRecordSearch()
                    })
                },

                /**
                 * Alpine calls this when the component leaves the DOM. With
                 * spa() the palette is rebuilt on every wire:navigate, so
                 * window listeners have to go with it or they pile up.
                 */
                destroy() {
                    for (const [type, handler] of this.listeners) {
                        window.removeEventListener(type, handler)
                    }

                    this.listeners = []
                    this.clearPendingChord()
                    clearTimeout(this.searchTimer)
                    this.lockScroll(false)
                },

                listen(type, handler) {
                    window.addEventListener(type, handler)
                    this.listeners.push([type, handler])
                },

                /**
                 * Opens the palette. `$dispatch('open-command-palette', { query: '#' })`
                 * opens it with a query already typed, which also selects a mode.
                 */
                async open(options = {}) {
                    const query = typeof options?.query === 'string' ? options.query : null

                    if (this.isOpen) {
                        if (query !== null) this.prefill(query)
                        return
                    }

                    this.lastFocused = document.activeElement
                    this.isOpen = true
                    this.lockScroll(true)
                    this.resetStack()

                    await this.load()

                    if (query !== null) {
                        this.prefill(query)
                        return
                    }

                    this.$nextTick(() => {
                        this.selectedIndex = 0
                        this.$refs.searchInput?.focus()
                        this.$refs.searchInput?.select()
                    })
                },

                prefill(query) {
                    this.query = query
                    this.$nextTick(() => {
                        const input = this.$refs.searchInput
                        if (!input) return

                        input.focus()
                        input.setSelectionRange?.(query.length, query.length)
                    })
                },

                requestClose() {
                    if (!this.isOpen) return

                    if (this.stack.length) {
                        this.popStack()
                        return
                    }

                    this.close()
                },

                close() {
                    if (!this.isOpen) return

                    this.isOpen = false
                    this.query = ''
                    this.mode = null
                    this.records = []
                    this.selectedIndex = 0
                    this.resetStack()
                    this.lockScroll(false)

                    // Put focus back where the person left it.
                    this.$nextTick(() => {
                        if (this.lastFocused && document.contains(this.lastFocused)) {
                            this.lastFocused.focus()
                        }
                    })
                },

                toggle() {
                    this.isOpen ? this.close() : this.open()
                },

                lockScroll(locked) {
                    document.documentElement.classList.toggle('fi-cp-locked', locked)
                },

                async load() {
                    if (this.isLoading) return

                    this.isLoading = true
                    this.loadFailed = false
                    this.captureContext()

                    try {
                        const context = this.contextPayload()
                        const response = await this.$wire.loadCommands(context.pageClass, context.recordKey)
                        this.commands = response?.commands ?? []
                        this.icons = { ...this.icons, ...(response?.icons ?? {}) }
                        this.hasLoaded = true
                    } catch (error) {
                        this.loadFailed = true
                        console.error('[command-palette] Could not load commands.', error)
                    } finally {
                        this.isLoading = false
                    }
                },

                captureContext() {
                    const context = this.discoverContext()
                    this.pageClass = context.pageClass
                    this.recordKey = context.recordKey
                    this.hostComponentId = context.hostId
                    this.hasTableSelection = this.discoverTableSelection()
                },

                contextPayload() {
                    return {
                        pageClass: this.pageClass,
                        recordKey: this.recordKey,
                        parentId: this.lookupParentId(),
                    }
                },

                /**
                 * The id the server looks a command up under: the record it is inside, at
                 * any depth, or else the submenu that is open. Record commands only exist
                 * under their record, so the submenu's own id is not enough there.
                 */
                lookupParentId() {
                    const ids = this.stack.map((frame) => frame.parentId)

                    return ids.findLast((id) => String(id).startsWith('record:')) ?? ids.at(-1) ?? null
                },

                discoverContext() {
                    const page = this.hostPage()

                    return {
                        pageClass: page?.name ?? null,
                        recordKey: this.extractRecordKey(page?.snapshot.data?.record),
                        hostId: page?.el.getAttribute('wire:id') ?? null,
                    }
                },

                /**
                 * The Livewire component of the page on screen. Filament's topbar
                 * and sidebar are components too and come first in the document.
                 */
                hostPage() {
                    const components = []

                    for (const el of document.querySelectorAll('[wire\\:snapshot]')) {
                        if (el.closest('.fi-cp-root')) continue

                        try {
                            const snapshot = JSON.parse(el.getAttribute('wire:snapshot'))
                            const name = String(snapshot?.memo?.name ?? '')
                            if (!name || name.includes('command-palette') || /^filament[.\\]livewire[.\\]/i.test(name)) continue

                            components.push({ el, name, snapshot })
                        } catch (error) {
                            // Snapshot parse failures are ignored; the next node may be the page.
                        }
                    }

                    return components.find(({ el }) => el.matches('.fi-page'))
                        ?? components.find(({ el }) => el.closest('main'))
                        ?? components[0]
                        ?? null
                },

                /** Livewire stores a model as `[value, { class, key }]`, and a plain key as itself. */
                extractRecordKey(record) {
                    if (Array.isArray(record)) return record[1]?.key ?? null
                    if (typeof record === 'object' || record === '') return null

                    return record ?? null
                },

                discoverTableSelection() {
                    for (const el of document.querySelectorAll('[wire\\:snapshot]')) {
                        if (el.closest('.fi-cp-root')) continue

                        try {
                            const data = JSON.parse(el.getAttribute('wire:snapshot'))?.data ?? {}
                            const selected = data.selectedTableRecords ?? data.selectedRecords
                            if (Array.isArray(selected) && selected.length) return true
                            if (selected && typeof selected === 'object' && !Array.isArray(selected) && Object.keys(selected).length) {
                                return true
                            }
                        } catch (error) {
                            // Keep scanning.
                        }
                    }

                    return false
                },

                resetStack() {
                    this.cancelSubmenuLoad()
                    this.stack = []
                    this.breadcrumbs = []
                    this.submenuCommands = null
                    this.searchScope = null
                },

                async enterSubmenu(command) {
                    this.cancelSubmenuLoad()

                    // Read before the push, which would make this command its own parent.
                    const context = this.contextPayload()

                    this.stack.push({
                        query: this.query,
                        mode: this.mode,
                        records: this.records,
                        recordsTerm: this.recordsTerm,
                        commands: this.submenuCommands,
                        selectedIndex: this.selectedIndex,
                        breadcrumb: command.label,
                        parentId: command.id,
                        searchScope: this.searchScope,
                    })
                    this.breadcrumbs = this.stack.map((frame) => frame.breadcrumb)
                    this.query = ''
                    this.mode = null
                    this.records = []
                    this.submenuCommands = null
                    this.selectedIndex = 0
                    this.searchScope = command.resourceScope ?? null
                    this.isLoading = true
                    this.isLoadingSubmenu = true

                    const token = ++this.submenuToken

                    try {
                        const response = await this.$wire.loadChildren(
                            command.id,
                            context.pageClass,
                            context.recordKey,
                            context.parentId,
                        )
                        // Someone went back or closed the palette while this was loading.
                        if (token !== this.submenuToken) return

                        this.submenuCommands = response?.commands ?? []
                        this.icons = { ...this.icons, ...(response?.icons ?? {}) }
                    } catch (error) {
                        if (token !== this.submenuToken) return

                        console.error('[command-palette] Could not load submenu.', error)
                        this.popStack()
                        this.notify(this.config.failedMessage, 'danger')
                        return
                    }

                    this.isLoading = false
                    this.isLoadingSubmenu = false
                    this.queueRecordSearch()
                    this.$nextTick(() => this.$refs.searchInput?.focus())
                },

                /** Drops a submenu request that is still running, so its response is ignored. */
                cancelSubmenuLoad() {
                    if (!this.isLoadingSubmenu) return

                    this.submenuToken++
                    this.isLoadingSubmenu = false
                    this.isLoading = false
                },

                popStack() {
                    this.cancelSubmenuLoad()

                    const previous = this.stack.pop()
                    if (!previous) return

                    this.breadcrumbs = this.stack.map((frame) => frame.breadcrumb)
                    this.query = previous.query
                    this.mode = previous.mode
                    this.records = previous.records
                    this.recordsTerm = previous.recordsTerm
                    this.submenuCommands = previous.commands
                    this.searchScope = previous.searchScope ?? null
                    this.queueRecordSearch()
                    this.$nextTick(() => {
                        // Set here because the query watcher resets the selection first.
                        this.selectedIndex = previous.selectedIndex ?? 0
                        this.scrollToSelected()
                        this.$refs.searchInput?.focus()
                    })
                },

                popTo(index) {
                    while (this.stack.length > index) {
                        this.popStack()
                    }
                },

                parseMode() {
                    if (!this.config.modesEnabled) { this.mode = null; return }

                    const first = this.query.charAt(0)
                    this.mode = ({ '>': 'actions', '#': 'records', '?': 'help' })[first] ?? null
                },

                /** What the server searches. Accents are kept so the database can match them. */
                get term() {
                    return (this.mode ? this.query.slice(1) : this.query).trim().toLowerCase()
                },

                /** What commands are matched against in the browser: lowercased, accents stripped. */
                get matchTerm() {
                    return foldTerm(this.term)
                },

                get showHelp() {
                    return this.mode === 'help'
                },

                queueRecordSearch() {
                    // Whatever was searching before no longer matches the query or scope.
                    clearTimeout(this.searchTimer)
                    this.isSearchingRecords = false
                    const token = ++this.searchToken

                    if (!this.config.recordSearch || this.mode === 'actions' || this.mode === 'help') {
                        this.records = []
                        return
                    }

                    if (this.stack.length && !this.searchScope) {
                        this.records = []
                        return
                    }

                    const term = this.term

                    if (term.length < this.config.minCharacters) {
                        this.records = []
                        return
                    }

                    this.isSearchingRecords = true

                    this.searchTimer = setTimeout(async () => {
                        try {
                            const results = await this.$wire.searchRecords(term, this.searchScope)
                            // A slower earlier request must not overwrite a newer one.
                            if (token !== this.searchToken) return
                            this.records = results ?? []
                            this.recordsTerm = term
                        } catch (error) {
                            if (token === this.searchToken) this.records = []
                        } finally {
                            if (token === this.searchToken) this.isSearchingRecords = false
                        }
                    }, this.config.debounce)
                },

                get pool() {
                    const base = this.stack.length ? (this.submenuCommands ?? []) : this.commands

                    if (this.mode === 'records') {
                        if (this.stack.length && !this.searchScope) return []
                        return this.records
                    }
                    if (this.mode === 'actions') {
                        return base.filter((c) => c.type !== 'link' || c.group === this.config.actionsGroup)
                    }
                    if (this.searchScope) return base.concat(this.records)
                    if (this.stack.length) return base

                    return base.concat(this.records)
                },

                visibleCommands(source) {
                    return source.filter((command) => !command.requiresTableSelection || this.hasTableSelection)
                },

                get results() {
                    const term = this.matchTerm

                    if (!term) {
                        return this.defaultResults()
                    }

                    const scored = []

                    // The server may match a column that is not on the row, such as an
                    // email. Results for the current term are kept, after the rest.
                    const matchedByServer = new Set(
                        this.recordsTerm === this.term ? this.records.map((record) => record.id) : []
                    )

                    for (const command of this.visibleCommands(this.pool)) {
                        const match = this.scoreCommand(command, term)
                            ?? (matchedByServer.has(command.id) ? this.decorate(command, []) : null)
                        if (match) scored.push(match)
                    }

                    scored.sort((a, b) => b.score - a.score)

                    return scored.slice(0, this.config.maxResults)
                },

                defaultResults() {
                    if (this.mode === 'records') return []

                    const source = this.visibleCommands(this.pool)

                    const contextItems = source
                        .filter((command) => command.context)
                        .sort((a, b) => (b.priority ?? 0) - (a.priority ?? 0))
                        .map((command) => this.decorate(command, []))

                    const contextIds = new Set(contextItems.map((command) => command.id))

                    const recentIds = this.recents.map((r) => r.id)
                    const byId = new Map(source.map((c) => [c.id, c]))

                    const pinned = this.config.pinsEnabled && !this.stack.length
                        ? this.resolvePins(source, contextIds)
                        : []
                    const pinnedIds = new Set(pinned.map((command) => command.id))

                    const recent = this.config.recentsEnabled && !this.stack.length
                        ? recentIds
                            .map((id) => byId.get(id))
                            .filter((command) => command && !contextIds.has(command.id) && !pinnedIds.has(command.id))
                            .slice(0, this.config.maxRecents)
                            .map((c) => this.decorate(c, [], { group: this.config.recentsGroup }))
                        : []

                    const recentSet = new Set(recent.map((c) => c.id))
                    const taken = contextItems.length + pinned.length + recent.length

                    const rest = source
                        .filter((c) => !contextIds.has(c.id) && !pinnedIds.has(c.id) && !recentSet.has(c.id))
                        .sort((a, b) => (b.priority ?? 0) - (a.priority ?? 0))
                        .slice(0, Math.max(0, this.config.maxResults - taken))
                        .map((c) => this.decorate(c, []))

                    return contextItems.concat(pinned).concat(recent).concat(rest)
                },

                scoreCommand(command, term) {
                    const match = scoreFields(term, [
                        { value: command.label, weight: 1, highlight: true },
                        { value: command.keywords ?? [], weight: 0.8 },
                        { value: command.group, weight: 0.5 },
                        { value: command.description, weight: 0.4 },
                    ])

                    if (!match) return null

                    return this.decorate(command, match.positions, {
                        score: match.score + (command.priority ?? 0) + this.frecency(command.id),
                    })
                },

                decorate(command, positions, extra = {}) {
                    return {
                        ...command,
                        url: safeUrl(command.url),
                        score: 0,
                        ...extra,
                        labelHtml: highlight(command.label, positions),
                        iconHtml: this.iconFor(command),
                    }
                },

                iconFor(command) {
                    return this.icons[command.icon] ?? this.icons.__fallback ?? ''
                },

                get grouped() {
                    const groups = []
                    const index = new Map()

                    this.results.forEach((command, position) => {
                        const name = command.group || this.config.actionsGroup

                        if (!index.has(name)) {
                            index.set(name, { group: name, items: [] })
                            groups.push(index.get(name))
                        }

                        index.get(name).items.push({ ...command, position })
                    })

                    return groups
                },

                /**
                 * The flat header/command list the templates render. Each
                 * command keeps its real type under `kind` so actions and
                 * events stay distinguishable from links.
                 */
                get flat() {
                    const out = []

                    for (const section of this.grouped) {
                        out.push({ type: 'header', group: section.group, id: 'h-' + section.group })

                        for (const item of section.items) {
                            out.push({ ...item, type: 'command', kind: item.type })
                        }
                    }

                    return out
                },

                previewEntries(command) {
                    if (!command) return []

                    if (command.preview && Object.keys(command.preview).length) {
                        return Object.entries(command.preview)
                    }

                    return [
                        [this.config.previewGroup, command.group],
                        [this.config.previewUrl, command.url],
                    ].filter(([, value]) => value)
                },

                /**
                 * Links stay real anchors, so middle-click and cmd-click keep
                 * working. Modifier-free clicks on an SPA panel use Livewire
                 * navigate instead of a full reload.
                 */
                handleClick(item, event) {
                    if (!item) return

                    // Rows in `flat` carry type 'command' and keep the real type under `kind`.
                    const command = item.kind ? { ...item, type: item.kind } : item

                    if (command.type === 'link' && command.url && !command.hasChildren) {
                        this.remember(command)

                        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                            setTimeout(() => this.close(), 0)

                            return
                        }

                        event.preventDefault()
                        this.close()
                        this.navigateTo(command.url, command.openInNewTab)

                        return
                    }

                    // run() records the command itself, so it is not remembered twice.
                    event.preventDefault()
                    this.run(command, event.metaKey || event.ctrlKey)
                },

                get selected() {
                    return this.results[this.selectedIndex] ?? null
                },

                get resultCount() {
                    return this.results.length
                },

                get isEmpty() {
                    return !this.isLoading && this.resultCount === 0 && !this.showHelp
                },

                /**
                 * Before 2.6, recents and pins were stored per panel for everyone on
                 * the browser. Those lists are no longer read, so remove them rather
                 * than leave a previous user's history behind.
                 */
                forgetSharedStorage() {
                    try {
                        window.localStorage.removeItem(`filament-command-palette:recents:${this.config.panelKey}`)
                        window.localStorage.removeItem(`filament-command-palette:pins:${this.config.panelKey}`)
                    } catch (error) {
                        return
                    }
                },

                storageKey() {
                    return `filament-command-palette:recents:${this.config.panelKey}:${this.config.userKey}`
                },

                pinStorageKey() {
                    return `filament-command-palette:pins:${this.config.panelKey}:${this.config.userKey}`
                },

                readPins() {
                    try {
                        const raw = window.localStorage.getItem(this.pinStorageKey())
                        const parsed = raw ? JSON.parse(raw) : []
                        return Array.isArray(parsed) ? parsed : []
                    } catch (error) {
                        return []
                    }
                },

                persistPins() {
                    try {
                        window.localStorage.setItem(this.pinStorageKey(), JSON.stringify(this.pins))
                    } catch (error) {
                        // Pins are optional when storage is unavailable.
                    }
                },

                pinSnapshot(command) {
                    if (command.type === 'link' && command.url) {
                        return {
                            id: command.id,
                            type: command.type,
                            label: command.label,
                            url: command.url,
                            group: command.group,
                            icon: command.icon,
                            openInNewTab: command.openInNewTab,
                            description: command.description,
                            keywords: command.keywords ?? [],
                            badge: command.badge,
                            preview: command.preview,
                            hasChildren: false,
                            drillable: Boolean(command.drillable),
                            resourceScope: command.resourceScope ?? null,
                            snapshot: true,
                        }
                    }

                    if (command.type === 'copy' && typeof command.copyText === 'string') {
                        return {
                            id: command.id,
                            type: command.type,
                            label: command.label,
                            group: command.group,
                            icon: command.icon,
                            description: command.description,
                            keywords: command.keywords ?? [],
                            badge: command.badge,
                            copyText: command.copyText,
                            hasChildren: false,
                            drillable: false,
                            snapshot: true,
                        }
                    }

                    return { id: command.id }
                },

                togglePin(command) {
                    if (!this.config.pinsEnabled || !command) return

                    const existing = this.pins.findIndex((pin) => pin.id === command.id)

                    if (existing >= 0) {
                        this.pins.splice(existing, 1)
                    } else {
                        this.pins.unshift(this.pinSnapshot(command))
                        this.pins = this.pins.slice(0, this.config.maxPins)
                    }

                    this.persistPins()
                },

                resolvePins(source, contextIds) {
                    const byId = new Map(source.map((command) => [command.id, command]))
                    const out = []
                    const kept = []

                    for (const pin of this.pins) {
                        if (contextIds.has(pin.id)) {
                            kept.push(pin)
                            continue
                        }

                        const live = byId.get(pin.id)

                        if (live) {
                            out.push(this.decorate(live, [], { group: this.config.pinsGroup }))
                            kept.push(pin)
                            continue
                        }

                        if (pin.snapshot && (pin.url || typeof pin.copyText === 'string')) {
                            out.push(this.decorate(pin, [], { group: this.config.pinsGroup }))
                            kept.push(pin)
                        }
                    }

                    if (kept.length !== this.pins.length) {
                        this.pins = kept
                        this.persistPins()
                    }

                    return out.slice(0, this.config.maxPins)
                },

                bindPinShortcut() {
                    this.listen('keydown', (event) => {
                        if (!this.isOpen || !this.config.pinsEnabled) return
                        if (!(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 'p') return
                        if (event.shiftKey || event.altKey) return

                        event.preventDefault()
                        this.togglePin(this.selected)
                    })
                },

                readRecents() {
                    try {
                        const raw = window.localStorage.getItem(this.storageKey())
                        const parsed = raw ? JSON.parse(raw) : []
                        return Array.isArray(parsed) ? parsed : []
                    } catch (error) {
                        // Recents are optional when storage is unavailable.
                        return []
                    }
                },

                remember(command) {
                    if (!this.config.recentsEnabled || command.type === 'event') return

                    const now = Date.now()
                    const existing = this.recents.find((r) => r.id === command.id)

                    if (existing) {
                        existing.count += 1
                        existing.at = now
                    } else {
                        this.recents.unshift({ id: command.id, count: 1, at: now })
                    }

                    this.recents = this.recents
                        .sort((a, b) => this.rank(b) - this.rank(a))
                        .slice(0, 25)

                    this.persistRecents()
                },

                persistRecents() {
                    try {
                        window.localStorage.setItem(this.storageKey(), JSON.stringify(this.recents))
                    } catch (error) {
                        // Nothing to do; ranking just will not persist.
                    }
                },

                isRecent(command) {
                    return Boolean(command) && command.group === this.config.recentsGroup
                        && this.recents.some((entry) => entry.id === command.id)
                },

                /** Drops one command from recents, keeping the selection in place. */
                forget(command) {
                    if (!this.isRecent(command)) return false

                    this.recents = this.recents.filter((entry) => entry.id !== command.id)
                    this.persistRecents()
                    this.$nextTick(() => this.moveTo(this.selectedIndex))

                    return true
                },

                clearRecents() {
                    this.recents = []
                    this.persistRecents()
                    this.notify(this.config.recentsClearedMessage)
                },

                rank(entry) {
                    const days = (Date.now() - entry.at) / 86400000
                    return entry.count * Math.exp(-days / 14)
                },

                frecency(id) {
                    if (!this.config.recentsEnabled) return 0
                    const entry = this.recents.find((r) => r.id === id)
                    return entry ? Math.min(this.rank(entry) * 12, 60) : 0
                },

                move(delta) {
                    const count = this.resultCount
                    if (!count) return

                    this.selectedIndex = (this.selectedIndex + delta + count) % count
                    this.scrollToSelected()
                },

                moveTo(index) {
                    if (!this.resultCount) return
                    this.selectedIndex = Math.max(0, Math.min(index, this.resultCount - 1))
                    this.scrollToSelected()
                },

                scrollToSelected() {
                    this.$nextTick(() => {
                        this.$refs.results
                            ?.querySelector(`[data-index="${this.selectedIndex}"]`)
                            ?.scrollIntoView({ block: 'nearest' })
                    })
                },

                optionId(index) {
                    return `${this.config.id}-option-${index}`
                },

                get activeDescendant() {
                    return this.resultCount ? this.optionId(this.selectedIndex) : null
                },

                /** Keeps Tab inside the dialog while it is open. */
                trapFocus(event) {
                    // Hidden elements cannot take focus, so they must not count as the first or last stop.
                    const focusable = [...(this.$refs.dialog?.querySelectorAll(
                        'a[href], button:not([disabled]), input, [tabindex]'
                    ) ?? [])].filter((el) => el.tabIndex >= 0 && el.getClientRects().length)

                    if (!focusable.length) return

                    const first = focusable[0]
                    const last = focusable[focusable.length - 1]

                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault()
                        last.focus()
                    } else if (!event.shiftKey && document.activeElement === last) {
                        event.preventDefault()
                        first.focus()
                    }
                },

                select(index, event) {
                    const command = this.results[index]
                    if (!command) return

                    this.run(command, event?.metaKey || event?.ctrlKey)
                },

                enter(event) {
                    const command = this.selected
                    if (!command) return

                    event?.preventDefault()
                    this.run(command, event?.metaKey || event?.ctrlKey)
                },

                /** Runs a button on a record's row. The server looks the command up under that record. */
                runQuickAction(action, item, event) {
                    return this.run(action, event.metaKey || event.ctrlKey, item.id)
                },

                async run(command, newTab = false, parentId = null) {
                    if (!command) return

                    if (command.hasChildren || command.type === 'submenu') {
                        await this.enterSubmenu(command)
                        return
                    }

                    this.remember(command)

                    if (command.type === 'event') {
                        window.dispatchEvent(new CustomEvent(command.event, {
                            detail: command.eventPayload ?? {},
                        }))
                        this.close()
                        return
                    }

                    if (command.type === 'link' && command.url) {
                        this.close()
                        this.navigateTo(command.url, newTab || command.openInNewTab)

                        return
                    }

                    if (command.type === 'copy') {
                        const copied = await this.copyText(command.copyText ?? '')
                        this.close()
                        this.notify(copied ? this.config.copiedMessage : this.config.copyFailedMessage, copied ? 'success' : 'danger')

                        return
                    }

                    // Read before close(), which clears the query and the drill-down stack.
                    const context = this.contextPayload()
                    if (parentId) context.parentId = parentId
                    const term = this.term

                    if (command.type === 'filamentAction') {
                        this.lastFocused = null
                        this.close()
                        try {
                            await this.$wire.mountPaletteAction(
                                command.id,
                                term,
                                context.pageClass,
                                context.recordKey,
                                context.parentId,
                            )
                        } catch (error) {
                            console.error('[command-palette] Could not mount the Filament action.', error)
                            this.notify(this.config.failedMessage, 'danger')
                        }
                        return
                    }

                    if (command.type === 'mountAction' || command.mountAction) {
                        this.close()
                        try {
                            const result = await this.$wire.runCommand(
                                command.id,
                                term,
                                context.pageClass,
                                context.recordKey,
                                context.parentId,
                            )
                            // A page that listens already heard the event the server sent.
                            if (result?.mountAction && !result.hostListens) {
                                this.triggerHostAction(result.mountAction, result.arguments ?? {})
                            }
                        } catch (error) {
                            console.error('[command-palette] Could not mount the action.', error)
                            this.notify(this.config.failedMessage, 'danger')
                        }
                        return
                    }

                    // Actions are resolved and re-authorized on the server.
                    this.close()

                    try {
                        await this.$wire.runCommand(
                            command.id,
                            term,
                            context.pageClass,
                            context.recordKey,
                            context.parentId,
                        )
                    } catch (error) {
                        console.error('[command-palette] Could not run the command.', error)
                        this.notify(this.config.failedMessage, 'danger')
                    }
                },

                async copyText(text) {
                    try {
                        if (navigator.clipboard && window.isSecureContext) {
                            await navigator.clipboard.writeText(text)
                            return true
                        }
                    } catch (error) {
                        // Fall back to a hidden textarea below.
                    }

                    const area = document.createElement('textarea')
                    area.value = text
                    area.setAttribute('readonly', '')
                    area.style.position = 'fixed'
                    area.style.opacity = '0'
                    document.body.appendChild(area)
                    area.select()

                    let copied = false
                    try {
                        copied = document.execCommand('copy')
                    } catch (error) {
                        copied = false
                    }

                    area.remove()

                    return copied
                },

                /** Uses Filament's toast when it is on the page; silently does nothing otherwise. */
                notify(message, status = 'success') {
                    if (!message || typeof window.FilamentNotification !== 'function') return

                    try {
                        const notification = new window.FilamentNotification().title(message)
                        if (typeof notification[status] === 'function') notification[status]()
                        notification.send()
                    } catch (error) {
                        // Notifications are a nicety.
                    }
                },

                canDrill(command) {
                    return Boolean(command && (command.drillable || command.hasChildren || command.type === 'submenu'))
                },

                /** The label for a shortcut that uses `mod`: Cmd on Apple devices, Ctrl elsewhere. */
                modKey(key) {
                    return /Mac|iPod|iPhone|iPad/.test(navigator.platform) ? `⌘${key}` : `Ctrl+${key}`
                },

                /** From the search input, Tab steps inside the highlighted row and Shift+Tab goes back. */
                onTab(event) {
                    const command = this.selected
                    const inSearch = document.activeElement === this.$refs.searchInput

                    if (inSearch && event.shiftKey && this.stack.length) {
                        event.preventDefault()
                        this.popStack()
                        return
                    }

                    if (inSearch && !event.shiftKey && this.canDrill(command)) {
                        event.preventDefault()
                        this.enterSubmenu(command)
                        return
                    }

                    this.trapFocus(event)
                },

                onBackspace(event) {
                    if (this.query.length > 0) return

                    if (event.shiftKey && !this.stack.length) {
                        if (this.forget(this.selected)) event.preventDefault()
                        return
                    }

                    if (!this.stack.length) return

                    event.preventDefault()
                    this.popStack()
                },

                triggerHostAction(name, args) {
                    if (!this.hostComponentId || typeof window.Livewire === 'undefined') return

                    try {
                        window.Livewire.find(this.hostComponentId)?.call('mountAction', name, args ?? {})
                    } catch (error) {
                        console.error('[command-palette] Host page did not accept mountAction.', error)
                    }
                },

                bindChords() {
                    if (!this.config.chordsEnabled) return

                    this.listen('keydown', (event) => this.onChordKey(event))
                },

                onChordKey(event) {
                    if (!this.config.chordsEnabled || this.isOpen) return
                    if (event.metaKey || event.ctrlKey || event.altKey) return
                    if (this.isTypingTarget(event.target)) return

                    const key = event.key && event.key.length === 1 ? event.key.toLowerCase() : null
                    if (!key) return

                    if (this.pendingChord) {
                        event.preventDefault()
                        const chord = `${this.pendingChord} ${key}`
                        this.clearPendingChord()
                        this.runChord(chord)
                        return
                    }

                    if (!this.hasLoaded && /^[a-z0-9]$/.test(key)) {
                        this.load()
                    }

                    if (this.commandsHavePrefix(key)) {
                        this.pendingChord = key
                        this.chordTimer = setTimeout(() => this.clearPendingChord(), this.config.chordTimeout)
                    }
                },

                commandsHavePrefix(key) {
                    return this.commands.some((command) => typeof command.chord === 'string' && command.chord.startsWith(`${key} `))
                },

                async runChord(chord) {
                    if (!this.hasLoaded) await this.load()

                    const command = this.commands.find((item) => item.chord === chord)
                    if (!command || (command.requiresTableSelection && !this.hasTableSelection)) return

                    await this.run(command)
                },

                clearPendingChord() {
                    this.pendingChord = null
                    if (this.chordTimer) {
                        clearTimeout(this.chordTimer)
                        this.chordTimer = null
                    }
                },

                isTypingTarget(target) {
                    if (!target) return false

                    const tag = (target.tagName || '').toLowerCase()
                    if (['input', 'textarea', 'select'].includes(tag)) return true
                    if (target.isContentEditable) return true
                    if (typeof target.closest !== 'function') return false
                    if (target.closest('[contenteditable="true"]')) return true
                    if (target.closest('.fi-fo-field, .fi-input-wrp, .fi-sc-field')) return true

                    return false
                },

                shouldUseSpa(url) {
                    if (!this.config.spa || !url) return false
                    if (typeof Alpine === 'undefined' || typeof Alpine.navigate !== 'function') return false

                    try {
                        return new URL(url, window.location.href).origin === window.location.origin
                    } catch (error) {
                        return false
                    }
                },

                navigateTo(url, newTab = false) {
                    if (!safeUrl(url)) return

                    if (newTab) {
                        window.open(url, '_blank', 'noopener,noreferrer')
                        return
                    }

                    if (this.shouldUseSpa(url)) {
                        Alpine.navigate(url)
                        return
                    }

                    window.location.href = url
                },
            }))
        })

        // Theme commands, handled entirely in the browser. wire:navigate re-runs
        // this script on every visit, so the listener is only added once.
        if (!window.__filamentCommandPaletteThemeListener) {
        window.__filamentCommandPaletteThemeListener = true
        window.addEventListener('command-palette-set-theme', (event) => {
            const theme = event.detail?.theme ?? 'system'

            try {
                window.localStorage.setItem('theme', theme)
            } catch (error) {
                // Storage unavailable; the class change below still applies.
            }

            const dark = theme === 'dark'
                || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)

            document.documentElement.classList.toggle('fi-theme-dark', dark)
            document.documentElement.classList.toggle('dark', dark)

            window.dispatchEvent(new CustomEvent('theme-changed', { detail: theme }))
        })
        }
    </script>
@endonce
