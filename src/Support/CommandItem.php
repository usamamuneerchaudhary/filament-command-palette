<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support;

use Closure;
use Filament\Actions\Action;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CommandItem implements Arrayable
{
    public const string TYPE_LINK = 'link';

    public const string TYPE_ACTION = 'action';

    public const string TYPE_EVENT = 'event';

    public const string TYPE_MOUNT_ACTION = 'mountAction';

    public const string TYPE_FILAMENT_ACTION = 'filamentAction';

    public const string TYPE_SUBMENU = 'submenu';

    public const string TYPE_COPY = 'copy';

    public const int MAX_SUBMENU_DEPTH = 8;

    /** More than this leaves no room for the record's title. The rest stay in the submenu. */
    public const int MAX_QUICK_ACTIONS = 3;

    public string $label;

    public ?string $url = null;

    public string $group = 'Navigation';

    public string|\BackedEnum|null $icon = null;

    public bool $openInNewTab = false;

    public ?string $description = null;

    /** @var array<int, string> */
    public array $keywords = [];

    /** @var array<string, string>|null */
    public ?array $preview = null;

    /**
     * Higher sorts earlier when scores tie. Frecency already orders most commands.
     */
    public int $priority = 0;

    public ?string $badge = null;

    protected ?string $id = null;

    protected Closure|string|null $action = null;

    protected ?string $event = null;

    protected ?string $copyText = null;

    protected bool $requiresConfirmation = false;

    protected ?string $confirmationHeading = null;

    protected ?string $confirmationDescription = null;

    /** @var array<string, mixed> */
    protected array $eventPayload = [];

    protected Closure|bool $visible = true;

    protected Closure|bool $authorize = true;

    protected ?string $htmlLabel = null;

    /** @var array<int, array{label: string, url: string, openInNewTab: bool}> */
    protected array $resultActions = [];

    protected bool $quick = false;

    /** @var array<int, self> */
    protected array $quickActions = [];

    protected ?string $mountAction = null;

    /** @var array<string, mixed> */
    protected array $mountActionArguments = [];

    protected Closure|array|null $children = null;

    protected Closure|array|null $drillDown = null;

    protected Closure|Action|null $filamentAction = null;

    protected ?string $resourceScope = null;

    protected ?string $chord = null;

    protected bool $requiresRecord = false;

    protected bool $requiresTableSelection = false;

    protected bool $context = false;

    protected int $submenuDepth = 0;

    protected mixed $boundRecord = null;

    public function __construct(string $label)
    {
        $this->label = $label;
    }

    /**
     * @param  array<int, string>  $keywords
     */
    public static function make(
        string $label,
        ?string $url = null,
        ?string $group = 'Navigation',
        string|\BackedEnum|null $icon = null,
        bool $openInNewTab = false,
        array $keywords = [],
    ): static {
        $item = new static($label);

        $item->url = $url;
        $item->group = $group ?? 'Navigation';
        $item->icon = $icon;
        $item->openInNewTab = $openInNewTab;
        $item->keywords = $keywords;

        return $item;
    }

    public function id(string $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getId(): string
    {
        return $this->id ??= 'cmd_'.substr(
            hash('xxh128', $this->group.'|'.$this->label.'|'.($this->url ?? 'action')),
            0,
            16,
        );
    }

    public function url(?string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function group(string $group): static
    {
        $this->group = $group;

        return $this;
    }

    public function icon(string|\BackedEnum|null $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function openInNewTab(bool $openInNewTab = true): static
    {
        $this->openInNewTab = $openInNewTab;

        return $this;
    }

    public function description(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Extra terms that match this command without appearing in its label.
     *
     * Useful for synonyms ("new client" finding "Create customer") and for
     * keeping search usable once labels are translated.
     *
     * @param  array<int, string>|string  $keywords
     */
    public function keywords(array|string $keywords): static
    {
        $this->keywords = array_values(array_filter(
            array_map('strval', (array) $keywords),
        ));

        return $this;
    }

    public function badge(?string $badge): static
    {
        $this->badge = $badge;

        return $this;
    }

    public function priority(int $priority): static
    {
        $this->priority = $priority;

        return $this;
    }

    /**
     * @param  array<string, string>  $preview
     */
    public function preview(array $preview): static
    {
        $this->preview = $preview;

        return $this;
    }

    /**
     * Sanitized HTML shown in the preview pane. The plain `label` is still
     * used for fuzzy matching and list highlighting.
     */
    public function htmlLabel(?string $html): static
    {
        $this->htmlLabel = $html === null ? null : SafeHtml::label($html);

        return $this;
    }

    public function getHtmlLabel(): ?string
    {
        return $this->htmlLabel;
    }

    /**
     * Stores preview links that use a site path or an http(s) url.
     *
     * @param  array<int, array{label: string, url: string, openInNewTab?: bool}>  $actions
     */
    public function resultActions(array $actions): static
    {
        $this->resultActions = [];

        foreach ($actions as $action) {
            $url = $action['url'] ?? null;
            $label = $action['label'] ?? null;

            if (! is_string($url) || ! is_string($label) || $label === '' || ! self::isNavigableUrl($url)) {
                continue;
            }

            $this->resultActions[] = [
                'label' => $label,
                'url' => $url,
                'openInNewTab' => (bool) ($action['openInNewTab'] ?? false),
            ];
        }

        return $this;
    }

    /**
     * Also shows this command as a button on the record's row in search
     * results. Applies to commands from `getPaletteRecordActions()`. Commands
     * with their own submenu are only shown after stepping in.
     */
    public function quick(bool $condition = true): static
    {
        $this->quick = $condition;

        return $this;
    }

    public function isQuick(): bool
    {
        return $this->quick;
    }

    /**
     * The commands shown as buttons on this row.
     *
     * @param  array<int, self>  $actions
     */
    public function quickActions(array $actions): static
    {
        $this->quickActions = $actions;

        return $this;
    }

    /**
     * @return array<int, self>
     */
    public function getQuickActions(): array
    {
        return $this->quickActions;
    }

    /**
     * Runs a closure or invokable class instead of navigating. A returned string becomes the redirect.
     *
     * @param  Closure|class-string|null  $action
     */
    public function action(Closure|string|null $action): static
    {
        $this->action = $action;

        return $this;
    }

    public function getAction(): Closure|string|null
    {
        return $this->action;
    }

    /**
     * Ask the host Filament page to `mountAction()` after this command is
     * authorized. The palette never renders the modal itself.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function mountAction(string $name, array $arguments = []): static
    {
        $this->mountAction = $name;
        $this->mountActionArguments = $arguments;

        return $this;
    }

    public function getMountAction(): ?string
    {
        return $this->mountAction;
    }

    /**
     * @return array<string, mixed>
     */
    public function getMountActionArguments(): array
    {
        return $this->mountActionArguments;
    }

    /**
     * Nested options shown after this command is selected. Closures are
     * resolved on the server; the client only ever receives `hasChildren`.
     *
     * @param  Closure(self $item=): (iterable<int, self>|Collection<int, self>)|array<int, self>|null  $children
     */
    public function children(Closure|array|null $children): static
    {
        $this->children = $children;

        return $this;
    }

    public function hasChildren(): bool
    {
        return $this->children !== null && $this->children !== [];
    }

    /**
     * Nested options that do not change this command's type.
     *
     * @param  Closure(self $item=): (iterable<int, self>|Collection<int, self>)|array<int, self>|null  $children
     */
    public function drillDown(Closure|array|null $children): static
    {
        $this->drillDown = $children;

        return $this;
    }

    public function isDrillable(): bool
    {
        return $this->hasChildren()
            || ($this->drillDown !== null && $this->drillDown !== []);
    }

    /**
     * Scopes record search to one resource after this command is opened.
     */
    public function resourceScope(?string $scope): static
    {
        $this->resourceScope = $scope;

        return $this;
    }

    public function getResourceScope(): ?string
    {
        return $this->resourceScope;
    }

    /**
     * Mount a native Filament Action on the palette component itself.
     *
     * @param  Closure(self $item=, mixed $record=): Action|Action  $action
     */
    public function filamentAction(Closure|Action $action): static
    {
        $this->filamentAction = $action;

        return $this;
    }

    /**
     * Resolves the Filament Action, or null when the factory fails.
     */
    public function resolveFilamentAction(): ?Action
    {
        if ($this->filamentAction === null && $this->isConfirmationRequired()) {
            return $this->confirmationAction();
        }

        $action = $this->filamentAction;

        if ($action instanceof Closure) {
            try {
                $action = $this->callInvokable($action, $this->boundRecord);
            } catch (\Throwable $e) {
                ErrorReporter::report($e);

                return null;
            }
        }

        return $action instanceof Action ? $action : null;
    }

    /**
     * The modal behind `requiresConfirmation()`. The closure runs only after
     * the palette has re-authorized the command for the submitted request.
     */
    protected function confirmationAction(): Action
    {
        $action = Action::make('palette')
            ->label($this->label)
            ->requiresConfirmation()
            ->modalHeading($this->confirmationHeading ?? $this->label)
            ->action(function (Action $action): void {
                $result = $this->execute();

                if (is_string($result) && filled($result)) {
                    $action->redirect($result);
                }
            });

        if ($this->confirmationDescription !== null) {
            $action->modalDescription($this->confirmationDescription);
        }

        if ($this->icon !== null) {
            $action->modalIcon($this->icon);
        }

        return $action;
    }

    /**
     * @return array<int, self>
     */
    public function resolveChildren(): array
    {
        $source = $this->children ?? $this->drillDown;

        if ($source instanceof Closure) {
            try {
                $result = $source($this);
            } catch (\Throwable $e) {
                ErrorReporter::report($e);

                return [];
            }
        } else {
            $result = $source ?? [];
        }

        if ($result instanceof Collection) {
            $result = $result->all();
        }

        if (! is_array($result)) {
            return [];
        }

        return array_values(array_filter(
            $result,
            fn (mixed $item): bool => $item instanceof self,
        ));
    }

    public function submenuDepth(int $depth): static
    {
        $this->submenuDepth = max(0, $depth);

        return $this;
    }

    public function getSubmenuDepth(): int
    {
        return $this->submenuDepth;
    }

    /**
     * Two-stroke shortcut, written as `"g c"`. Ignored while typing in a field.
     */
    public function chord(?string $chord): static
    {
        $this->chord = self::normalizeChord($chord);

        return $this;
    }

    public function getChord(): ?string
    {
        return $this->chord;
    }

    public static function normalizeChord(?string $chord): ?string
    {
        if ($chord === null) {
            return null;
        }

        $parts = preg_split('/[\s+]+/', strtolower(trim($chord))) ?: [];
        $parts = array_values(array_filter($parts, fn (string $part): bool => $part !== ''));

        if (count($parts) !== 2) {
            return null;
        }

        return $parts[0].' '.$parts[1];
    }

    public function requiresRecord(bool $condition = true): static
    {
        $this->requiresRecord = $condition;

        return $this;
    }

    public function requiresTableSelection(bool $condition = true): static
    {
        $this->requiresTableSelection = $condition;

        return $this;
    }

    public function context(bool $condition = true): static
    {
        $this->context = $condition;

        return $this;
    }

    public function isContext(): bool
    {
        return $this->context;
    }

    public function bindRecord(mixed $record): static
    {
        $this->boundRecord = $record;

        return $this;
    }

    public function getBoundRecord(): mixed
    {
        return $this->boundRecord;
    }

    /**
     * Fires a browser event instead of calling the server.
     *
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(string $event, array $payload = []): static
    {
        $this->event = $event;
        $this->eventPayload = $payload;

        return $this;
    }

    /**
     * Copies text to the clipboard in the browser. The text is sent with the
     * command, so only use it for values the user may already see.
     */
    public function copy(?string $text): static
    {
        $this->copyText = $text;

        return $this;
    }

    public function getCopyText(): ?string
    {
        return $this->copyText;
    }

    /**
     * Ask before running an `action()` closure. The palette mounts a
     * confirmation modal, then runs the closure on the server once confirmed.
     */
    public function requiresConfirmation(
        bool $condition = true,
        ?string $heading = null,
        ?string $description = null,
    ): static {
        $this->requiresConfirmation = $condition;
        $this->confirmationHeading = $heading;
        $this->confirmationDescription = $description;

        return $this;
    }

    public function isConfirmationRequired(): bool
    {
        return $this->requiresConfirmation && $this->action !== null;
    }

    public function getType(): string
    {
        return match (true) {
            $this->hasChildren() => self::TYPE_SUBMENU,
            $this->filamentAction !== null => self::TYPE_FILAMENT_ACTION,
            $this->isConfirmationRequired() => self::TYPE_FILAMENT_ACTION,
            $this->mountAction !== null => self::TYPE_MOUNT_ACTION,
            $this->event !== null => self::TYPE_EVENT,
            $this->copyText !== null => self::TYPE_COPY,
            $this->action !== null => self::TYPE_ACTION,
            default => self::TYPE_LINK,
        };
    }

    public function visible(Closure|bool $condition = true): static
    {
        $this->visible = $condition;

        return $this;
    }

    public function hidden(Closure|bool $condition = true): static
    {
        $this->visible = is_bool($condition)
            ? ! $condition
            : fn (): bool => ! (bool) $condition($this);

        return $this;
    }

    /**
     * Checked when the palette is built and again immediately before an action
     * runs, so a stale client payload can never execute anything.
     */
    public function authorize(Closure|bool $condition = true): static
    {
        $this->authorize = $condition;

        return $this;
    }

    public function isVisible(): bool
    {
        if (! $this->evaluate($this->visible)) {
            return false;
        }

        return $this->isAuthorized();
    }

    public function isAuthorized(): bool
    {
        return $this->evaluate($this->authorize);
    }

    public function needsRecord(): bool
    {
        if ($this->requiresRecord) {
            return true;
        }

        return $this->typedRecordParameterIsRequired($this->action)
            || $this->typedRecordParameterIsRequired($this->authorize)
            || $this->typedRecordParameterIsRequired($this->visible);
    }

    /**
     * Run the server action. Closures and invokable classes both land here.
     */
    public function execute(mixed $record = null): mixed
    {
        $record ??= $this->boundRecord;
        $action = $this->action;

        if (is_string($action)) {
            if (! class_exists($action)) {
                return null;
            }

            $instance = app($action);

            if (! is_callable($instance)) {
                return null;
            }

            return $this->callInvokable($instance, $record);
        }

        if (! $action instanceof Closure) {
            return null;
        }

        return $this->callInvokable($action, $record);
    }

    /**
     * Everything the browser needs and nothing it does not. Closures never
     * cross this boundary.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->getId(),
            'type' => $this->getType(),
            'label' => $this->label,
            'url' => self::safeUrl($this->url),
            'group' => $this->group,
            'icon' => $this->icon instanceof \BackedEnum ? $this->icon->value : $this->icon,
            'openInNewTab' => $this->openInNewTab,
            'description' => $this->description,
            'keywords' => $this->keywords,
            'badge' => $this->badge,
            'priority' => $this->priority,
            'preview' => $this->preview,
            'event' => $this->event,
            'eventPayload' => (object) $this->eventPayload,
            'copyText' => $this->copyText,
            'requiresConfirmation' => $this->isConfirmationRequired(),
            'hasChildren' => $this->hasChildren(),
            'drillable' => $this->isDrillable(),
            'resourceScope' => $this->resourceScope,
            'chord' => $this->chord,
            'htmlLabel' => $this->htmlLabel,
            'resultActions' => $this->resultActions,
            'quickActions' => array_map(fn (self $action): array => $action->toArray(), $this->quickActions),
            'mountAction' => $this->mountAction,
            'mountActionArguments' => (object) $this->mountActionArguments,
            'requiresTableSelection' => $this->requiresTableSelection,
            'context' => $this->context,
        ];
    }

    /**
     * The url, or null when following it would run a script. Browsers ignore
     * whitespace and control characters in a scheme, so they are ignored here.
     */
    public static function safeUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $compact = (string) preg_replace('/[\x00-\x20]+/', '', $url);

        return preg_match('/^(?:javascript|data|vbscript):/i', $compact) === 1 ? null : $url;
    }

    /**
     * Accepts a root-relative path or an http(s) url.
     */
    protected static function isNavigableUrl(string $url): bool
    {
        if (preg_match('/[\s\x00-\x1F]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true);
    }

    protected function evaluate(Closure|bool $condition): bool
    {
        if (is_bool($condition)) {
            return $condition;
        }

        try {
            return (bool) $this->callInvokable($condition, $this->boundRecord);
        } catch (\Throwable $e) {
            ErrorReporter::report($e);

            return false;
        }
    }

    protected function callInvokable(callable $action, mixed $record): mixed
    {
        $reflection = $action instanceof Closure
            ? new \ReflectionFunction($action)
            : new \ReflectionMethod($action, '__invoke');

        $count = $reflection->getNumberOfParameters();

        return match (true) {
            $count >= 2 => $action($this, $record),
            $count === 1 => $action($this),
            default => $action(),
        };
    }

    protected function typedRecordParameterIsRequired(mixed $callback): bool
    {
        if ($callback instanceof Closure) {
            $parameters = (new \ReflectionFunction($callback))->getParameters();
        } elseif (is_string($callback) && class_exists($callback) && method_exists($callback, '__invoke')) {
            $parameters = (new \ReflectionMethod($callback, '__invoke'))->getParameters();
        } else {
            return false;
        }

        $parameter = $parameters[1] ?? null;

        if ($parameter === null || $parameter->allowsNull() || $parameter->isDefaultValueAvailable()) {
            return false;
        }

        $type = $parameter->getType();

        if (! $type instanceof \ReflectionNamedType || $type->isBuiltin()) {
            return false;
        }

        return is_a($type->getName(), Model::class, true);
    }
}
