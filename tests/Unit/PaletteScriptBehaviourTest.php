<?php

declare(strict_types=1);

use Livewire\Livewire;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;

/**
 * Boots the rendered Alpine component under Node with a stubbed window,
 * then runs `$scenario` against it and returns what the scenario reports.
 *
 * @return array<string, mixed>
 */
function runPaletteScenario(string $scenario): array
{
    test()->actingAsPaletteUser();

    $html = Livewire::test(CommandPalette::class)->html();
    preg_match_all('#<script\b[^>]*>(.*?)</script>#s', $html, $matches);
    preg_match('/x-data="filamentCommandPalette\((.*?)\)"/s', $html, $config);

    $script = implode("\n;\n", $matches[1]);
    $config = html_entity_decode($config[1] ?? '{}', ENT_QUOTES);

    $harness = <<<'JS'
        const listeners = new Map()
        const dispatched = []
        const store = {}
        globalThis.window = globalThis
        window.addEventListener = (type, handler) => {
            if (!listeners.has(type)) listeners.set(type, new Set())
            listeners.get(type).add(handler)
        }
        window.removeEventListener = (type, handler) => listeners.get(type)?.delete(handler)
        window.dispatchEvent = (event) => { dispatched.push(event.type); listeners.get(event.type)?.forEach((h) => h(event)) }
        window.localStorage = { getItem: (k) => store[k] ?? null, setItem: (k, v) => { store[k] = String(v) }, removeItem: (k) => { delete store[k] } }
        window.matchMedia = () => ({ matches: false })
        globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init?.detail } }
        let boot = null
        globalThis.document = {
            addEventListener: (type, cb) => { if (type === 'alpine:init') boot = cb },
            documentElement: { classList: { toggle() {} } },
            querySelectorAll: () => [],
            contains: () => false,
        }
        let factory = null
        globalThis.Alpine = { data: (name, fn) => { factory = fn } }
        const listenerCount = () => [...listeners.values()].reduce((sum, set) => sum + set.size, 0)
        JS;

    $runner = <<<JS
        boot()
        const calls = []
        const make = () => {
            const palette = factory({$config})
            palette.\$watch = () => {}
            palette.\$nextTick = (fn) => fn && fn()
            palette.\$refs = {}
            palette.\$wire = {
                loadCommands: async () => ({ commands: [], icons: {} }),
                runCommand: async (...args) => { calls.push(['runCommand', ...args]) },
                mountPaletteAction: async (...args) => { calls.push(['mountPaletteAction', ...args]) },
            }
            return palette
        }
        ;(async () => {
            const result = await (async () => { {$scenario} })()
            process.stdout.write(JSON.stringify(result))
        })().catch((error) => { console.error(error); process.exit(1) })
        JS;

    $path = tempnam(sys_get_temp_dir(), 'palette').'.js';
    file_put_contents($path, $harness."\n".$script."\n".$runner);

    try {
        $process = new Process(['node', $path]);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    } finally {
        @unlink($path);
    }
}

beforeEach(function () {
    if ((new ExecutableFinder)->find('node') === null) {
        $this->markTestSkipped('Node is not installed.');
    }
});

test('destroying the palette removes its window listeners', function () {
    $result = runPaletteScenario(<<<'JS'
        const before = listenerCount()
        const palette = make()
        palette.init()
        const during = listenerCount()
        palette.destroy()
        return { before, during, after: listenerCount() }
        JS);

    expect($result['during'])->toBeGreaterThan($result['before'])
        ->and($result['after'])->toBe($result['before']);
});

test('clicking an action records it once and runs it on the server', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        const row = { id: 'cmd_1', type: 'command', kind: 'action', label: 'Clear cache', position: 0 }
        await palette.handleClick(row, { preventDefault() {}, metaKey: false, ctrlKey: false })
        return { recents: palette.recents, calls }
        JS);

    expect($result['recents'])->toHaveCount(1)
        ->and($result['recents'][0]['count'])->toBe(1)
        ->and($result['calls'][0][0])->toBe('runCommand')
        ->and($result['calls'][0][1])->toBe('cmd_1');
});

test('clicking an event row fires the browser event instead of calling the server', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        const row = { id: 'action:theme:dark', type: 'command', kind: 'event', event: 'command-palette-set-theme', eventPayload: { theme: 'dark' }, position: 0 }
        await palette.handleClick(row, { preventDefault() {} })
        return { dispatched, calls }
        JS);

    expect($result['dispatched'])->toContain('command-palette-set-theme')
        ->and($result['calls'])->toBe([]);
});

test('shift backspace removes the highlighted recent', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        palette.commands = [{ id: 'a', type: 'link', url: '/a', label: 'Alpha', group: 'Navigation' }]
        palette.remember(palette.commands[0])
        const shown = palette.results.map((c) => c.group)
        let prevented = false
        palette.onBackspace({ shiftKey: true, preventDefault: () => { prevented = true } })
        return { shown, prevented, recents: palette.recents.length }
        JS);

    expect($result['shown'][0])->toBe('Recent')
        ->and($result['prevented'])->toBeTrue()
        ->and($result['recents'])->toBe(0);
});

test('the open event can prefill the query', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        await palette.open({ query: '#inv' })
        return { open: palette.isOpen, query: palette.query }
        JS);

    expect($result)->toBe(['open' => true, 'query' => '#inv']);
});

test('clear recents empties the stored history', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        palette.remember({ id: 'a', type: 'link' })
        window.dispatchEvent(new CustomEvent('command-palette-clear-recents'))
        return { recents: palette.recents.length, stored: JSON.parse(window.localStorage.getItem(palette.storageKey())).length }
        JS);

    expect($result)->toBe(['recents' => 0, 'stored' => 0]);
});

test('recents and pins are stored under the signed-in user', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        return { recents: palette.storageKey(), pins: palette.pinStorageKey(), userKey: palette.config.userKey }
        JS);

    expect($result['userKey'])->toMatch('/^[0-9a-f]{16}$/')
        ->and($result['recents'])->toEndWith(':'.$result['userKey'])
        ->and($result['pins'])->toEndWith(':'.$result['userKey']);
});

test('the old shared recents and pins are removed from the browser', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        const shared = ['recents', 'pins'].map((kind) => `filament-command-palette:${kind}:${palette.config.panelKey}`)
        shared.forEach((key) => window.localStorage.setItem(key, JSON.stringify([{ id: 'old', label: 'Previous user' }])))
        palette.init()
        return { shared: shared.map((key) => window.localStorage.getItem(key)), own: palette.storageKey() !== shared[0] }
        JS);

    expect($result)->toBe(['shared' => [null, null], 'own' => true]);
});

test('a submenu that fails to load puts the search back as it was', function () {
    $result = runPaletteScenario(<<<'JS'
        console.error = () => {}
        const palette = make()
        palette.init()
        const notices = []
        palette.notify = (message, status) => notices.push(status)
        palette.$wire.loadChildren = async () => { throw new Error('Forbidden') }
        palette.query = 'us'
        palette.selectedIndex = 2
        await palette.enterSubmenu({ id: 'users', label: 'Users', drillable: true, resourceScope: 'abc' })
        clearTimeout(palette.searchTimer)
        return { query: palette.query, index: palette.selectedIndex, scope: palette.searchScope, depth: palette.stack.length, loading: palette.isLoading, notices }
        JS);

    expect($result)->toBe(['query' => 'us', 'index' => 2, 'scope' => null, 'depth' => 0, 'loading' => false, 'notices' => ['danger']]);
});

test('going back while a submenu loads ignores its late response', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        await palette.open()
        palette.$wire.loadChildren = async () => ({ commands: [{ id: 'first', type: 'link', url: '/1', label: 'First' }] })
        await palette.enterSubmenu({ id: 'a', label: 'A' })
        let respond
        palette.$wire.loadChildren = () => new Promise((resolve) => { respond = resolve })
        const pending = palette.enterSubmenu({ id: 'b', label: 'B' })
        const duringLoad = palette.results.length
        palette.requestClose()
        const loading = palette.isLoading
        respond({ commands: [{ id: 'late', type: 'link', url: '/2', label: 'Late' }] })
        await pending
        return { duringLoad, loading, crumbs: palette.breadcrumbs, results: palette.results.map((c) => c.id) }
        JS);

    expect($result)->toBe(['duringLoad' => 0, 'loading' => false, 'crumbs' => ['A'], 'results' => ['first']]);
});

test('a record search still running when a submenu opens does not fill it', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        palette.config.debounce = 0
        let respond
        palette.$wire.searchRecords = () => new Promise((resolve) => { respond = resolve })
        palette.$wire.loadChildren = async () => ({ commands: [] })
        palette.query = 'ada'
        palette.queueRecordSearch()
        await new Promise((resolve) => setTimeout(resolve, 10))
        await palette.enterSubmenu({ id: 'posts', label: 'Posts', resourceScope: 'abc' })
        respond([{ id: 'record:1', type: 'link', url: '/r/1', label: 'Ada' }])
        await new Promise((resolve) => setTimeout(resolve, 10))
        return { records: palette.records.length, searching: palette.isSearchingRecords }
        JS);

    expect($result)->toBe(['records' => 0, 'searching' => false]);
});

test('going back highlights the row that was stepped into', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        palette.$wire.loadChildren = async () => ({ commands: [] })
        palette.query = 'us'
        palette.selectedIndex = 3
        await palette.enterSubmenu({ id: 'users', label: 'Users' })
        const ticks = []
        palette.$nextTick = (fn) => ticks.push(fn)
        palette.popStack()
        clearTimeout(palette.searchTimer)
        // Alpine runs the query watcher, which resets the selection, before next-tick callbacks.
        palette.selectedIndex = 0
        while (ticks.length) ticks.shift()()
        return { index: palette.selectedIndex }
        JS);

    expect($result)->toBe(['index' => 3]);
});

test('a quick action runs against the row it belongs to', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        await palette.open()
        const row = { id: 'record:1', type: 'command', kind: 'link', label: 'Ada', url: '/r/1', position: 0 }
        await palette.runQuickAction({ id: 'archive', type: 'action', label: 'Archive' }, row, {})
        await palette.runQuickAction({ id: 'suspend', type: 'filamentAction', label: 'Suspend' }, row, {})
        return { open: palette.isOpen, calls: calls.map((call) => [call[0], call[1], call[5]]) }
        JS);

    expect($result)->toBe(['open' => false, 'calls' => [
        ['runCommand', 'archive', 'record:1'],
        ['mountPaletteAction', 'suspend', 'record:1'],
    ]]);
});

test('shift tab goes back a level and never steps into a row', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        const input = { focus() {} }
        palette.$refs = { searchInput: input }
        document.activeElement = input
        let prevented = 0
        const shiftTab = { shiftKey: true, preventDefault: () => { prevented++ } }
        palette.$wire.loadChildren = async () => ({ commands: [{ id: 'child', type: 'link', url: '/c', label: 'Child', drillable: true }] })
        palette.commands = [{ id: 'users', type: 'link', url: '/u', label: 'Users', drillable: true }]
        palette.onTab(shiftTab)
        const atRoot = palette.stack.length
        await palette.enterSubmenu(palette.commands[0])
        palette.onTab(shiftTab)
        return { atRoot, afterBack: palette.stack.length, prevented }
        JS);

    expect($result)->toBe(['atRoot' => 0, 'afterBack' => 0, 'prevented' => 1]);
});

test('shortcut hints name the modifier of the platform', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        const on = (platform) => {
            Object.defineProperty(globalThis, 'navigator', { value: { platform }, configurable: true })
            return palette.modKey('P')
        }
        return [on('MacIntel'), on('Win32'), on('Linux x86_64')]
        JS);

    expect($result)->toBe(['⌘P', 'Ctrl+P', 'Ctrl+P']);
});

test('commands at any depth inside a record are looked up under that record', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        await palette.open()
        const loads = []
        palette.$wire.loadChildren = async (id, page, key, parentId) => { loads.push([id, parentId]); return { commands: [] } }
        await palette.enterSubmenu({ id: 'resource:index:users', label: 'Users' })
        await palette.enterSubmenu({ id: 'record:1', label: 'Ada' })
        await palette.enterSubmenu({ id: 'assign', label: 'Assign role' })
        await palette.run({ id: 'admin', type: 'action', label: 'Admin' })
        return { loads, ran: [calls[0][1], calls[0][5]] }
        JS);

    expect($result)->toBe([
        'loads' => [['resource:index:users', null], ['record:1', 'resource:index:users'], ['assign', 'record:1']],
        'ran' => ['admin', 'record:1'],
    ]);
});

test('tab stays inside the palette when the last button is hidden', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        const focused = []
        const element = (name, visible) => ({ name, tabIndex: 0, getClientRects: () => (visible ? [{}] : []), focus: () => focused.push(name) })
        const input = element('input', true)
        palette.$refs = { dialog: { querySelectorAll: () => [element('breadcrumb', false), input, element('clear', false)] } }
        document.activeElement = input
        let prevented = 0
        const press = (shiftKey) => palette.trapFocus({ shiftKey, preventDefault: () => { prevented++ } })
        press(false)
        press(true)
        return { focused, prevented }
        JS);

    expect($result)->toBe(['focused' => ['input', 'input'], 'prevented' => 2]);
});

test('the page is found behind the topbar and sidebar, with its record key', function () {
    $result = runPaletteScenario(<<<'JS'
        const node = (id, name, { page = false, main = false, record = null, palette = false } = {}) => ({
            getAttribute: (attribute) => (attribute === 'wire:id' ? id : JSON.stringify({ data: { record }, memo: { name } })),
            matches: () => page,
            closest: (selector) => (selector === 'main' ? main : palette) || null,
        })
        const chrome = [node('t', 'Filament\\Livewire\\Topbar'), node('s', 'filament.livewire.sidebar')]
        const palette = make()
        const discover = (nodes) => { document.querySelectorAll = () => nodes; return palette.discoverContext() }
        // Livewire stores a model as [value, meta].
        const record = [null, { class: 'App\\Models\\User', key: 7, s: 'mdl' }]
        return {
            page: discover([...chrome, node('w', 'banner', { main: true }), node('p', 'edit-user', { page: true, main: true, record })]),
            plain: discover([...chrome, node('m', 'tools', { main: true })]),
            none: discover(chrome),
        }
        JS);

    expect($result)->toBe([
        'page' => ['pageClass' => 'edit-user', 'recordKey' => 7, 'hostId' => 'p'],
        'plain' => ['pageClass' => 'tools', 'recordKey' => null, 'hostId' => 'm'],
        'none' => ['pageClass' => null, 'recordKey' => null, 'hostId' => null],
    ]);
});

test('a host action is asked for once', function (bool $hostListens, array $calls) {
    $listens = json_encode($hostListens);
    $result = runPaletteScenario(<<<JS
        const palette = make()
        const hostCalls = []
        window.Livewire = { find: (id) => ({ call: (...args) => hostCalls.push([id, ...args]) }) }
        palette.captureContext = () => {}
        palette.hostComponentId = 'page'
        palette.\$wire.runCommand = async () => ({ mountAction: 'create', arguments: { from: 'palette' }, hostListens: {$listens} })
        await palette.run({ id: 'mount:create', type: 'mountAction', label: 'Create' })
        return { hostCalls, events: dispatched.filter((type) => type.includes('trigger-action')) }
        JS);

    expect($result)->toBe(['hostCalls' => $calls, 'events' => []]);
})->with([
    'the page has no listener, so the palette calls it' => [false, [['page', 'mountAction', 'create', ['from' => 'palette']]]],
    'the page hears the event the server sent' => [true, []],
]);

test('records the server matched on another field are still shown', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        palette.init()
        palette.config.debounce = 0
        palette.commands = [{ id: 'z', type: 'link', url: '/z', label: 'Zebra crossing' }]
        palette.$wire.searchRecords = async () => [{ id: 'record:1', type: 'link', url: '/r/1', label: 'Ada Lovelace' }]
        palette.query = 'zebra'
        palette.queueRecordSearch()
        await new Promise((resolve) => setTimeout(resolve, 10))
        const found = palette.results.map((c) => c.id)
        palette.query = 'zebra c'
        const whileTyping = palette.results.map((c) => c.id)
        return { found, whileTyping }
        JS);

    expect($result)->toBe(['found' => ['z', 'record:1'], 'whileTyping' => ['z']]);
});

test('a script url saved in a pin is never followed', function () {
    $result = runPaletteScenario(<<<'JS'
        const palette = make()
        window.location = { href: 'https://app.test/admin' }
        const opened = []
        window.open = (url) => opened.push(url)
        const bad = 'java\nscript:alert(1)'
        const shown = palette.decorate({ id: 'a', label: 'A', type: 'link', url: bad }, []).url
        palette.navigateTo(bad)
        palette.navigateTo(bad, true)
        const blocked = window.location.href
        palette.navigateTo('/users')
        return { shown, blocked, opened, allowed: window.location.href }
        JS);

    expect($result)->toBe(['shown' => null, 'blocked' => 'https://app.test/admin', 'opened' => [], 'allowed' => '/users']);
});
