<?php

namespace Slimani\MediaManager\Livewire;

use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Hugomyb\FilamentMediaAction\Actions\MediaAction;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Slimani\MediaManager\Components\MediaItem;
use Slimani\MediaManager\Exceptions\UnresolvableMediaSelection;
use Slimani\MediaManager\Infolists\Components\RepeatableEntry as CustomRepeatableEntry;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Models\Folder;

/**
 * @property-read Collection $items
 * @property-read EloquentCollection<int, Model> $tags
 *
 *
 * no need to add HasSchemas because interface HasForms extends HasSchemas
 */
class MediaBrowser extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms, InteractsWithSchemas {
        InteractsWithForms::getCachedSchemas insteadof InteractsWithSchemas;
        InteractsWithSchemas::getCachedSchemas as getBaseCachedSchemas;
    }
    use WithFileUploads;
    use WithPagination;

    public ?string $serializedOnSelect = null;

    public function clearCachedSchemas(): void
    {
        $this->cachedSchemas = [];
    }

    public ?Folder $currentFolder = null;

    /**
     * Return the active Media Manager plugin instance.
     */
    protected function getPlugin(): MediaManagerPlugin
    {
        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');

        return $plugin;
    }

    protected function getFileModel(): string
    {
        return $this->getPlugin()->getFileModel();
    }

    protected function getFolderModel(): string
    {
        return $this->getPlugin()->getFolderModel();
    }

    protected function getTagModel(): string
    {
        return $this->getPlugin()->getTagModel();
    }

    // UI State
    public string $search = '';

    public string $sortField = '';

    public string $sortDirection = 'asc';

    public int|string|null $currentFolderId = null;

    public array $breadcrumbs = [];

    // Tag State
    public bool $isEditingTags = false;

    public array $activeTags = [];

    public int|string|null $editingFolderId = null;

    public int|string|null $selectedFileId = null;

    // Picker State
    public bool $showDetails = true;

    public bool $isPicker = false;

    public bool $multiple = false;

    public ?string $pickerId = null;

    // Filters State
    public bool $showFilters = false;

    public bool $showSelectedOnly = false;

    public array $filterTags = [];

    public ?string $filterType = null;

    public ?string $filterSizeMin = null;

    public ?string $filterSizeMax = null;

    public array $selectedItems = [];

    public int|string $perPage = 10;

    public function getPageName(): string
    {
        return 'media_browser_page';
    }

    public function boot()
    {
        if (app()->runningUnitTests()) {
            \Livewire\store($this)->set('forceRender', true);
        }
    }

    public function queryString(): array
    {
        if ($this->isPicker) {
            return [];
        }

        return [
            'sortField' => ['as' => 'sort_by', 'history' => true],
            'sortDirection' => ['as' => 'sort_dir', 'history' => true],
            'currentFolderId' => ['as' => 'folder', 'history' => true],
            'perPage' => ['history' => true],
            'showSelectedOnly' => ['history' => true],
            'paginators.'.$this->getPageName() => ['as' => $this->getPageName(), 'history' => true],
        ];
    }

    public ?string $statePath = null;

    public ?Collection $files = null;

    public ?array $acceptedFileTypes = [];

    public function updatedSortField(): void
    {
        $this->clearCachedSchemas();
        $this->setPage(1, $this->getPageName());
    }

    public function updatedSortDirection(): void
    {
        $this->clearCachedSchemas();
        $this->setPage(1, $this->getPageName());
    }

    public function updatedSearch(): void
    {
        $this->clearCachedSchemas();
        $this->setPage(1, $this->getPageName());
    }

    public function updatedFilterTags(): void
    {
        $this->clearCachedSchemas();
        $this->setPage(1, $this->getPageName());
    }

    public function updatedFilterType(): void
    {
        $this->clearCachedSchemas();
        $this->setPage(1, $this->getPageName());
    }

    public function updatedFilterSizeMin(): void
    {
        $this->clearCachedSchemas();
        $this->setPage(1, $this->getPageName());
    }

    public function updatedFilterSizeMax(): void
    {
        $this->clearCachedSchemas();
        $this->setPage(1, $this->getPageName());
    }

    public function mount(
        bool $isPicker = false,
        bool $multiple = false,
        ?string $pickerId = null,
        array $selectedItems = [],
        ?string $onSelect = null,
        ?string $statePath = null,
        ?array $acceptedFileTypes = [],
        int|string|null $currentFolderId = null
    ): void {
        $this->isPicker = $isPicker;
        $this->multiple = $multiple;
        $this->pickerId = $pickerId;
        $this->selectedItems = $selectedItems;
        $this->serializedOnSelect = $onSelect;
        $this->statePath = $statePath;
        $this->acceptedFileTypes = $acceptedFileTypes;

        if (! $this->isPicker && is_null($currentFolderId)) {
            $currentFolderId = request()->query('folder');
        }

        if ($this->serializedOnSelect) {
            $this->executeOnSelect();
        }

        $this->setCurrentFolder($currentFolderId);
    }

    /**
     * Validate folder identifiers assigned directly through Livewire or the query string.
     */
    public function updatedCurrentFolderId(int|string|null $identifier): void
    {
        if ($identifier === null || $identifier === '' || $identifier === 0 || $identifier === '0') {
            $this->currentFolderId = null;
            $this->currentFolder = null;
            $this->generateBreadcrumbs();

            return;
        }

        $folder = $this->getPlugin()->resolveFolder($identifier);

        if (! $folder) {
            $this->currentFolderId = $identifier;
            $this->currentFolder = null;
            $this->generateBreadcrumbs();

            return;
        }

        $this->currentFolderId = $folder->getKey();
        $this->currentFolder = $this->loadFolderForDisplay($folder);
        $this->generateBreadcrumbs();
    }

    #[On('open-media-browser')]
    public function openMediaBrowser(string $pickerId, bool $multiple = false, array $selectedItems = []): void
    {
        $this->isPicker = true;
        $this->multiple = $multiple;
        $this->selectedItems = collect($selectedItems)
            ->map(fn ($id) => (is_string($id) && (str_starts_with($id, 'file-') || str_starts_with($id, 'folder-'))) ? $id : "file-{$id}")
            ->toArray();
        $this->pickerId = $pickerId;

        $resolvedItems = $this->resolveSelectedItems();
        $this->selectedItems = $resolvedItems === null
            ? []
            : array_column($resolvedItems, 'key');

        if (count($this->selectedItems) === 1) {
            $this->locateItem(reset($this->selectedItems));
        } else {
            $this->resetPage($this->getPageName());
        }

        $this->clearCachedSchemas();
        $this->dispatch('open-modal', id: 'media-browser-modal');
    }

    public function updatedSelectedItems(): void
    {
        $this->syncState();
    }

    /**
     * Parse a client-provided selection key into a supported media type and identifier.
     *
     * @return array{0: 'file'|'folder', 1: int|string}|null
     */
    protected function parseItemKey(mixed $itemKey): ?array
    {
        if (is_int($itemKey)) {
            return ['file', $itemKey];
        }

        if (! is_string($itemKey) || $itemKey === '') {
            return null;
        }

        foreach (['file', 'folder'] as $type) {
            $prefix = "{$type}-";

            if (str_starts_with($itemKey, $prefix)) {
                $identifier = substr($itemKey, strlen($prefix));

                return $identifier === '' ? null : [$type, $identifier];
            }
        }

        // Unprefixed keys are file identifiers because the caller already knows the expected type.
        return ['file', $itemKey];
    }

    /**
     * Resolve one client-provided selection key through the configured resolvers.
     *
     * @return array{type: 'file'|'folder', model: File|Folder, key: string}|null
     */
    protected function resolveItemKey(mixed $itemKey): ?array
    {
        $parsed = $this->parseItemKey($itemKey);

        if (! $parsed) {
            return null;
        }

        [$type, $identifier] = $parsed;
        $model = $type === 'file'
            ? $this->getPlugin()->resolveFile($identifier)
            : $this->getPlugin()->resolveFolder($identifier);

        if (! $model) {
            return null;
        }

        return [
            'type' => $type,
            'model' => $model,
            'key' => "{$type}-{$model->getKey()}",
        ];
    }

    /**
     * Resolve the complete current selection without allowing partial results.
     *
     * @return array<int, array{type: 'file'|'folder', model: File|Folder, key: string}>|null
     */
    protected function resolveSelectedItems(): ?array
    {
        $resolved = [];

        foreach ($this->selectedItems as $itemKey) {
            $item = $this->resolveItemKey($itemKey);

            if (! $item) {
                return null;
            }

            $resolved[$item['key']] = $item;
        }

        return array_values($resolved);
    }

    /**
     * Resolve the current folder again immediately before a read or mutation.
     */
    protected function resolveCurrentFolder(): ?Folder
    {
        if ($this->currentFolderId === null) {
            return null;
        }

        $folder = $this->getPlugin()->resolveFolder($this->currentFolderId);

        if (! $folder) {
            throw new UnresolvableMediaSelection('One or more selected media items are unavailable.');
        }

        return $folder;
    }

    /**
     * Notify the user that an operation was rejected without exposing an identifier.
     */
    protected function notifyUnavailableSelection(): void
    {
        Notification::make()
            ->title(__('media-manager::media-manager.messages.selection_unavailable'))
            ->warning()
            ->send();
    }

    protected function notifyInvalidMove(): void
    {
        Notification::make()
            ->title(__('media-manager::media-manager.messages.invalid_move'))
            ->warning()
            ->send();
    }

    protected function getResolvableFolderQuery(): Builder
    {
        $folderModel = $this->getFolderModel();

        return $this->getPlugin()->scopeFolderQuery($folderModel::query());
    }

    protected function getScopedFileQuery(): Builder
    {
        $fileModel = $this->getFileModel();

        return $this->getPlugin()->scopeFileQuery($fileModel::query());
    }

    protected function loadFolderForDisplay(Folder $folder): Folder
    {
        $plugin = $this->getPlugin();

        return $folder
            ->load(['tags'])
            ->loadCount([
                'children' => fn (Builder $query): Builder => $plugin->scopeFolderQuery($query),
                'files' => fn (Builder $query): Builder => $plugin->scopeFileQuery($query),
            ]);
    }

    /**
     * Return only descendant identifiers admitted by the configured folder query scope.
     *
     * @return array<int, int|string>
     */
    protected function getScopedDescendantFolderIds(Folder $folder): array
    {
        $identifiers = $folder->getAllDescendantIds();

        if ($identifiers === []) {
            return [];
        }

        $folderModel = $this->getFolderModel();
        $keyName = (new $folderModel)->getKeyName();

        return $this->getPlugin()
            ->scopeFolderQuery($folderModel::query())
            ->whereKey($identifiers)
            ->pluck($keyName)
            ->all();
    }

    /**
     * Calculate folder details only after every contributing model has been resolved.
     *
     * @return array{files_count: int, folders_count: int, total_size: int}
     */
    protected function getResolvedFolderStats(Folder $folder): array
    {
        $descendantIds = $this->getScopedDescendantFolderIds($folder);

        $folderIds = array_merge([$folder->getKey()], $descendantIds);
        $files = $this->getScopedFileQuery()
            ->whereIn('folder_id', $folderIds)
            ->get();

        return [
            'files_count' => $files->count(),
            'folders_count' => count($descendantIds),
            'total_size' => (int) $files->sum('size'),
        ];
    }

    public function getActions(): array
    {
        return [
            $this->createFolderAction(),
            $this->uploadAction(),
            $this->bulkMoveAction(),
            $this->bulkDeleteAction(),
        ];
    }

    public function toggleDetailsAction(): Action
    {
        return Action::make('toggleDetails')
            ->label(__('media-manager::media-manager.actions.details'))
            ->icon('heroicon-o-information-circle')
            ->hiddenLabel()
            ->color(fn () => $this->showDetails ? 'primary' : 'gray')
            ->action(function () {
                $this->showDetails = ! $this->showDetails;
                $this->clearCachedSchemas();
            });
    }

    public function toggleFiltersAction(): Action
    {
        return Action::make('toggleFilters')
            ->label(__('media-manager::media-manager.actions.filters'))
            ->hiddenLabel()
            ->icon('heroicon-o-funnel')
            ->color(fn () => $this->showFilters || $this->hasActiveFilters() ? 'primary' : 'gray')
            ->badge(fn () => $this->getActiveFiltersCount() ?: null)
            ->action(function () {
                $this->showFilters = ! $this->showFilters;
                $this->clearCachedSchemas();
            });
    }

    public function toggleSortDirectionAction(): Action
    {
        return Action::make('toggleSortDirection')
            ->label(__('media-manager::media-manager.actions.sort_direction'))
            ->hiddenLabel()
            ->icon(fn () => $this->sortDirection === 'asc' ? 'heroicon-o-bars-arrow-up' : 'heroicon-o-bars-arrow-down')
            ->color('gray')
            ->action(function () {
                $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
                $this->clearCachedSchemas();
            });
    }

    public function hasActiveFilters(): bool
    {
        return $this->getActiveFiltersCount() > 0;
    }

    public function getActiveFiltersCount(): int
    {
        $count = 0;

        if (! empty($this->filterTags)) {
            $count++;
        }

        if ($this->filterType !== null && $this->filterType !== '') {
            $count++;
        }

        if ($this->filterSizeMin !== null && $this->filterSizeMin !== '') {
            $count++;
        }

        if ($this->filterSizeMax !== null && $this->filterSizeMax !== '') {
            $count++;
        }

        return $count;
    }

    public function schema(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Grid::make(['default' => 1, 'lg' => 4])
                    ->schema([
                        Flex::make(fn () => [
                            Flex::make([
                                $this->createFolderAction(),
                                $this->uploadAction(),
                                $this->clearSelectionAction()
                                    ->visible(fn () => count($this->selectedItems) > 1),
                            ])->extraAttributes([
                                'class' => 'gap-2',
                            ]),

                            Flex::make([
                                TextInput::make('search')
                                    ->live()
                                    ->debounce()
                                    ->hiddenLabel()
                                    ->placeholder(__('media-manager::media-manager.fields.search_files'))
                                    ->prefixIcon('heroicon-m-magnifying-glass')
                                    ->columnSpan(1),
                                Flex::make([
                                    Select::make('sortField')
                                        ->hiddenLabel()
                                        ->options([
                                            'name' => __('media-manager::media-manager.sort.name'),
                                            'created_at' => __('media-manager::media-manager.sort.created_at'),
                                            'size' => __('media-manager::media-manager.sort.size'),
                                            'mime_type' => __('media-manager::media-manager.sort.mime_type'),
                                        ])
                                        ->placeholder(__('media-manager::media-manager.fields.sort'))
                                        ->live()
                                        ->extraAttributes([
                                            'class' => 'md:w-32',
                                        ])->grow(),
                                    $this->toggleSortDirectionAction(),
                                    $this->toggleFiltersAction(),
                                    $this->toggleDetailsAction(),
                                ])->extraAttributes([
                                    'class' => 'gap-4',
                                ])->alignEnd()
                                    ->grow(false),
                            ])->extraAttributes([
                                'class' => 'md:gap-4',
                            ])->from('md')
                                ->alignEnd()
                                ->grow(false),
                        ])->columnSpanFull()
                            ->from('md'),

                        Section::make()
                            ->schema([
                                Grid::make(['default' => 1, 'md' => 4])->schema([
                                    Select::make('filterType')
                                        ->label(__('media-manager::media-manager.fields.file_type'))
                                        ->options([
                                            'image' => __('media-manager::media-manager.types.image'),
                                            'video' => __('media-manager::media-manager.types.video'),
                                            'audio' => __('media-manager::media-manager.types.audio'),
                                            'document' => __('media-manager::media-manager.types.document'),
                                            'archive' => __('media-manager::media-manager.types.archive'),
                                        ])
                                        ->placeholder(__('media-manager::media-manager.fields.all_types'))
                                        ->live()
                                        ->columnSpan(1),
                                    Select::make('filterTags')
                                        ->label(__('media-manager::media-manager.fields.tags'))
                                        ->multiple()
                                        ->options($this->getTagModel()::pluck('name', 'id'))
                                        ->live()
                                        ->searchable()
                                        ->columnSpan(1),
                                    TextInput::make('filterSizeMin')
                                        ->label(__('media-manager::media-manager.fields.min_size_mb'))
                                        ->numeric()
                                        ->live()
                                        ->debounce()
                                        ->columnSpan(1),
                                    TextInput::make('filterSizeMax')
                                        ->label(__('media-manager::media-manager.fields.max_size_mb'))
                                        ->numeric()
                                        ->live()
                                        ->debounce()
                                        ->columnSpan(1),
                                ]),
                                Flex::make([
                                    Action::make('closeFilter')
                                        ->label('Close')
                                        ->icon(Heroicon::XCircle)
                                        ->color('danger')
                                        ->action(function () {
                                            $this->showFilters = ! $this->showFilters;
                                            $this->clearCachedSchemas();
                                        }),
                                    Action::make('clearFilters')
                                        ->label('Clear Filters')
                                        ->color('danger')
                                        ->outlined()
                                        ->disabled(fn () => ! $this->hasActiveFilters())
                                        ->action(function () {
                                            $this->reset(['filterTags', 'filterType', 'filterSizeMin', 'filterSizeMax']);
                                            $this->clearCachedSchemas();
                                            $this->resetPage();
                                        }),
                                ]),
                            ])
                            ->visible(fn () => $this->showFilters)
                            ->columnSpanFull(),
                        \Slimani\MediaManager\Components\Section::make()
                            ->heading(view('media-manager::components.breadcrumbs', ['breadcrumbs' => $this->breadcrumbs]))
                            ->columnSpan(fn () => ['lg' => $this->showDetails ? 3 : 4]) // Dynamic Column Span
                            ->extraAttributes([
                                'class' => 'fi-media-grid-container',
                            ])
                            ->schema([

                                CustomRepeatableEntry::make('items')
                                    ->hiddenLabel()
                                    ->state($this->getItemsProperty())
                                    ->contained(false)
                                    ->schema(fn (CustomRepeatableEntry $component) => [
                                        MediaItem::make($item = $component->getItem())
                                            ->isPicker($this->isPicker)
                                            ->isAccepted(! ($this->isPicker && $item instanceof ($this->getFileModel())) || $this->isAccepted($item)),
                                    ])
                                    ->extraAttributes([
                                        'class' => 'fi-media-grid',
                                    ])
                                    ->visible(fn () => $this->getItemsProperty()->isNotEmpty()),

                                EmptyState::make(__('media-manager::media-manager.messages.no_files_found'))
                                    ->description(__('media-manager::media-manager.messages.upload_or_create'))
                                    ->icon(Heroicon::Document)
                                    ->contained(false)
                                    ->footer([
                                        $this->createFolderAction(),
                                        $this->uploadAction(),
                                    ])
                                    ->visible(fn () => $this->getItemsProperty()->isEmpty()),

                                ViewEntry::make('pagination')
                                    ->view('media-manager::filament.pages.media-manager.pagination')
                                    ->viewData(['paginator' => $this->getItemsProperty()])
                                    ->visible(fn () => $this->getItemsProperty()->total() > 0),
                            ])
                            ->contained(false),

                        \Slimani\MediaManager\Components\Section::make()
                            ->heading(__('media-manager::media-manager.actions.details'))
                            ->extraAttributes([
                                'class' => 'flex h-full no-negative-header-margin',
                            ])
                            ->columnSpan(['lg' => 1])
                            ->visible(fn () => $this->showDetails)
                            ->schema([
                                // 1. SELECTION DETAILS (1 or more items)
                                Grid::make(1)
                                    ->visible(fn () => count($this->selectedItems) > 0)
                                    ->schema(function () {
                                        if (count($this->selectedItems) > 1) {
                                            $data = $this->getSelectedItemsDataProperty();
                                            $items = $data['items'] ?? [];

                                            return [
                                                TextEntry::make('selection_title')
                                                    ->hiddenLabel()
                                                    ->state(fn () => trans_choice(
                                                        'media-manager::media-manager.common.items_selected',
                                                        count($this->selectedItems),
                                                        ['count' => count($this->selectedItems)]
                                                    ))
                                                    ->weight(FontWeight::Bold)
                                                    ->size(TextSize::Large),

                                                Grid::make(1)->schema(fn () => collect($items)->map(function ($item) {
                                                    $type = $item instanceof ($this->getFolderModel()) ? 'folder' : 'file';
                                                    $itemKey = "{$type}-{$item->getKey()}";

                                                    return TextEntry::make('item_'.$itemKey)
                                                        ->hiddenLabel()
                                                        ->badge()
                                                        ->state($item->name)
                                                        ->icon($item instanceof ($this->getFolderModel()) ? 'heroicon-m-folder' : 'heroicon-m-document')
                                                        ->iconColor($item instanceof ($this->getFolderModel()) ? 'amber' : 'gray')
                                                        ->belowContent(function () use ($item) {
                                                            if ($item instanceof ($this->getFolderModel())) {
                                                                $itemsCount = $item->children_count + $item->files_count;

                                                                return TextEntry::make('items_count')
                                                                    ->hiddenLabel()
                                                                    ->state(trans_choice(
                                                                        'media-manager::media-manager.common.item_count',
                                                                        $itemsCount,
                                                                        ['count' => $itemsCount]
                                                                    ))
                                                                    ->size(TextSize::ExtraSmall)
                                                                    ->color('gray')
                                                                    ->badge();
                                                            } else {
                                                                return Flex::make([
                                                                    TextEntry::make('extension')
                                                                        ->hiddenLabel()
                                                                        ->state(filled($item->extension) ? str($item->extension)->upper() : 'FILE')
                                                                        ->size(TextSize::ExtraSmall)
                                                                        ->badge(),
                                                                    TextEntry::make('size')
                                                                        ->hiddenLabel()
                                                                        ->state(Number::fileSize($item->size ?? 0))
                                                                        ->size(TextSize::ExtraSmall)
                                                                        ->color('gray')
                                                                        ->badge(),
                                                                ])->extraAttributes([
                                                                    'class' => 'gap-1',
                                                                ]);
                                                            }
                                                        })
                                                        ->suffixActions([
                                                            Action::make('deselect')
                                                                ->iconButton()
                                                                ->icon(Heroicon::XMark)
                                                                ->color('danger')
                                                                ->action(fn () => $this->toggleSelection($itemKey)),
                                                            Action::make('locate')
                                                                ->iconButton()
                                                                ->icon(Heroicon::OutlinedMagnifyingGlassCircle)
                                                                ->action(fn () => $this->locateItem($itemKey)),
                                                            MediaAction::make($item->name)
                                                                ->iconButton()
                                                                ->slideOver()
                                                                ->icon(Heroicon::OutlinedEye)
                                                                ->media(fn () => $item->getUrl())
                                                                ->visible($item instanceof ($this->getFileModel())),
                                                            Action::make('open_url')
                                                                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                                                                ->iconButton()
                                                                ->url(fn () => $item->getUrl(), true)
                                                                ->visible($item instanceof ($this->getFileModel())),
                                                        ]);
                                                })->toArray())
                                                    ->extraAttributes([
                                                        'class' => 'multi-item-select',
                                                    ]),

                                                TextEntry::make('selection_size')
                                                    ->label(__('media-manager::media-manager.details.total_size'))
                                                    ->state(fn () => Number::fileSize($this->getSelectedItemsDataProperty()['size'] ?? 0))
                                                    ->badge(),

                                                Flex::make([
                                                    TextEntry::make('selection_files')
                                                        ->label(__('media-manager::media-manager.details.files'))
                                                        ->state(fn () => collect($this->selectedItems)->filter(fn ($i) => str_starts_with($i, 'file-'))->count())
                                                        ->badge(),
                                                    TextEntry::make('selection_folders')
                                                        ->label(__('media-manager::media-manager.details.folders'))
                                                        ->state(fn () => $this->getSelectedItemsDataProperty()['folders_count'] ?? 0)
                                                        ->visible(fn () => ($this->getSelectedItemsDataProperty()['folders_count'] ?? 0) > 0)
                                                        ->badge(),
                                                ]),

                                            ];
                                        }

                                        $itemKey = reset($this->selectedItems);

                                        if (! $itemKey) {
                                            return [];
                                        }

                                        if (! str_contains($itemKey, '-')) {
                                            $itemKey = "file-{$itemKey}";
                                        }

                                        $item = $this->resolveItemKey($itemKey);

                                        if (! $item) {
                                            return [];
                                        }

                                        if ($item['type'] === 'file' && $item['model'] instanceof File) {
                                            return $this->fileDetailsSchema($item['model']);
                                        }

                                        if ($item['type'] === 'folder' && $item['model'] instanceof Folder) {
                                            return $this->folderDetailsSchema($item['model']);
                                        }

                                        return [];
                                    }),

                                // 2. NO SELECTION FALLBACK (Current Folder or Root)
                                Grid::make(1)
                                    ->visible(fn () => empty($this->selectedItems))
                                    ->schema(function () {
                                        if ($this->currentFolder) {
                                            return $this->folderDetailsSchema($this->currentFolder);
                                        }

                                        return [
                                            TextEntry::make('root_info')
                                                ->hiddenLabel()
                                                ->label(__('media-manager::media-manager.messages.library'))
                                                ->weight(FontWeight::Bold)
                                                ->size(TextSize::Large),

                                            TextEntry::make('root_desc')
                                                ->hiddenLabel()
                                                ->state(__('media-manager::media-manager.messages.select_file_or_folder'))
                                                ->color('gray'),
                                        ];
                                    }),
                            ])
                            ->footerActions([
                                $this->bulkMoveAction()
                                    ->visible(fn () => count($this->selectedItems) > 0),
                                $this->bulkDeleteAction()
                                    ->visible(fn () => count($this->selectedItems) > 0),
                                $this->clearSelectionAction()
                                    ->visible(fn () => count($this->selectedItems) > 0),
                            ]),
                    ]),
            ]);
    }

    public function deleteFile(int|string $id): void
    {
        $file = $this->getPlugin()->resolveFile($id);

        if (! $file) {
            $this->notifyUnavailableSelection();

            return;
        }

        $idToRemove = "file-{$file->getKey()}";
        $this->selectedItems = collect($this->selectedItems)
            ->reject(fn ($item) => $item === $idToRemove)
            ->values()
            ->toArray();

        $file->delete();
        $this->selectedFileId = null;
        $this->clearCachedSchemas();
        $this->dispatch('media-deleted');
        $this->syncState();
    }

    public function selectFile(int|string $id): void
    {
        $file = $this->getPlugin()->resolveFile($id);

        if (! $file) {
            $this->notifyUnavailableSelection();

            return;
        }

        if ($this->isPicker && ! $this->isAccepted($file)) {
            return;
        }

        $id = $file->getKey();
        $this->selectedFileId = $id;

        if ($this->isPicker && ! $this->multiple) {
            $this->selectedItems = ["file-{$id}"];
        } else {
            $this->toggleSelection("file-{$id}");

            return;
        }

        $this->clearCachedSchemas();

        $this->syncState();
    }

    public function toggleSelection($id): void
    {
        $item = $this->resolveItemKey($id);

        if (! $item) {
            $this->notifyUnavailableSelection();

            return;
        }

        $id = $item['key'];

        if ($this->isPicker && $item['type'] === 'file' && ! $this->isAccepted($item['model'])) {
            return;
        }

        if (collect($this->selectedItems)->contains($id)) {
            $this->selectedItems = collect($this->selectedItems)->reject(fn ($item) => $item === $id)->toArray();
        } else {
            if ($this->isPicker && ! $this->multiple) {
                $this->selectedItems = [$id];
            } else {
                $this->selectedItems[] = $id;
            }
        }

        $this->isEditingTags = false;
        $this->editingFolderId = null;
        $this->clearCachedSchemas();

        $this->syncState();
    }

    public function addToSelection(string $id): void
    {
        $item = $this->resolveItemKey($id);

        if (! $item) {
            $this->notifyUnavailableSelection();

            return;
        }

        $id = $item['key'];

        if ($this->isPicker && $item['type'] === 'file' && ! $this->isAccepted($item['model'])) {
            return;
        }

        if (! in_array($id, $this->selectedItems)) {
            if ($this->isPicker && ! $this->multiple) {
                $this->selectedItems = [$id];
            } else {
                $this->selectedItems[] = $id;
            }
            $this->isEditingTags = false;
            $this->editingFolderId = null;
            $this->clearCachedSchemas();

            $this->syncState();
        }
    }

    protected function executeOnSelect(): void
    {
        if (! $this->serializedOnSelect) {
            return;
        }

        try {
            /** @var \Closure $callback */
            $callback = unserialize($this->serializedOnSelect)->getClosure();

            $items = $this->resolveSelectedItems();

            if ($items === null) {
                $this->notifyUnavailableSelection();

                return;
            }

            $fileIds = collect($items)
                ->where('type', 'file')
                ->map(fn (array $item) => $item['model']->getKey())
                ->all();
            $files = $this->getPlugin()->resolveFilesOrFail($fileIds);

            $callback($files, $this);
        } catch (UnresolvableMediaSelection) {
            $this->notifyUnavailableSelection();
        } catch (\Throwable $e) {
            Log::error('Failed to execute onSelect closure: '.$e->getMessage());
        }
    }

    protected function syncState(): void
    {
        $items = $this->resolveSelectedItems();

        if ($items === null) {
            return;
        }

        $ids = collect($items)
            ->where('type', 'file')
            ->map(fn (array $item): int|string => $item['model']->getKey())
            ->values()
            ->all();

        if ($this->statePath) {
            $this->dispatch('sync-picker-ids',
                statePath: $this->statePath,
                ids: implode(',', $ids),
            );
        }

        $this->dispatch('media-selection-synced', ids: $ids);

        $this->executeOnSelect();
    }

    public function isAccepted(Model $file): bool
    {
        /** @var File $file */
        if (empty($this->acceptedFileTypes)) {
            return true;
        }

        foreach ($this->acceptedFileTypes as $type) {
            $typePattern = str_replace(['/', '*'], ['\/', '.*'], $type);
            if (preg_match("/^{$typePattern}$/i", $file->mime_type)) {
                return true;
            }
        }

        return false;
    }

    public function clearSelection(): void
    {
        $this->selectedItems = [];
        $this->clearCachedSchemas();
        $this->syncState();
    }

    /**
     * @param  ImageEntry  $component
     */
    public function getRepeaterItemKey(Entry $component, string $prefix, string $suffix): string
    {
        return str($component->getStatePath())
            ->replaceFirst($prefix, '')
            ->replaceEnd($suffix, '')
            ->toString();
    }

    protected function applySearchAndFiltersAndDeepSearchToQuery($query, $isFolder = false)
    {
        $column = $isFolder ? 'parent_id' : 'folder_id';

        try {
            $currentFolder = $this->resolveCurrentFolder();
        } catch (UnresolvableMediaSelection) {
            return $query->whereRaw('1 = 0');
        }

        $currentFolderId = $currentFolder?->getKey();

        if ($this->search || $this->hasActiveFilters()) {
            // 1. Recursive Tree Scope
            if ($currentFolderId !== null) {
                // Fetch current folder + all recursive descendants
                $folderIds = array_merge(
                    [$currentFolderId],
                    $this->getScopedDescendantFolderIds($currentFolder)
                );
                $query->whereIn($column, $folderIds);
            }
            // If currentFolderId is null, we are at Root.
            // By default, every folder is either at Root (parent_id null) or is a descendant.
            // So we don't need a strict whereIn at root as it would be the entire table.

            // 2. Search Keyword
            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('name', 'like', "%{$this->search}%")
                        ->orWhereHas('tags', fn ($t) => $t->where('name', 'like', "%{$this->search}%"));
                });
            }

            // 3. Filter Tags
            if (! empty($this->filterTags)) {
                /** @var MediaManagerPlugin $plugin */
                $plugin = filament('media-manager');
                $tagTable = (new ($plugin->getTagModel()))->getTable();
                $query->whereHas('tags', function ($q) use ($tagTable) {
                    $q->whereIn("{$tagTable}.id", $this->filterTags);
                });
            }
        } else {
            // Not searching/filtering: only show direct children of the current folder
            $query->where($column, $currentFolderId);
        }

        return $query;
    }

    public function getFoldersProperty()
    {
        // Don't fetch folders if user specifically filters by file types or sizes
        if (($this->filterType || ($this->filterSizeMin !== null && $this->filterSizeMin !== '') || ($this->filterSizeMax !== null && $this->filterSizeMax !== '')) && ($this->search || $this->hasActiveFilters())) {
            return collect();
        }

        $query = $this->getResolvableFolderQuery()
            ->with(['tags'])
            ->withCount([
                'children' => fn (Builder $query): Builder => $this->getPlugin()->scopeFolderQuery($query),
                'files' => fn (Builder $query): Builder => $this->getPlugin()->scopeFileQuery($query),
            ]);

        $query = $this->applySearchAndFiltersAndDeepSearchToQuery($query, true);

        return $query->get();
    }

    public function getMediaFilesProperty()
    {
        $query = $this->getScopedFileQuery()->with(['tags']);

        $query = $this->applySearchAndFiltersAndDeepSearchToQuery($query, false);

        // Apply file-specific criteria
        if ($this->search || $this->hasActiveFilters()) {
            if ($this->filterType) {
                if ($this->filterType === 'document') {
                    $query->whereIn('mime_type', ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain']);
                } elseif ($this->filterType === 'archive') {
                    $query->whereIn('mime_type', ['application/zip', 'application/x-rar-compressed', 'application/x-7z-compressed', 'application/x-tar']);
                } else {
                    $query->where('mime_type', 'like', "{$this->filterType}/%");
                }
            }

            if ($this->filterSizeMin !== null && $this->filterSizeMin !== '') {
                $query->where('size', '>=', (float) $this->filterSizeMin * 1024 * 1024); // MB to Bytes
            }

            if ($this->filterSizeMax !== null && $this->filterSizeMax !== '') {
                $query->where('size', '<=', (float) $this->filterSizeMax * 1024 * 1024); // MB to Bytes
            }
        }

        return $query->get();
    }

    public function getItemsProperty()
    {
        if ($this->showSelectedOnly) {
            $resolvedItems = $this->resolveSelectedItems() ?? [];
            $folders = collect($resolvedItems)
                ->where('type', 'folder')
                ->map(fn (array $item) => $this->loadFolderForDisplay($item['model']))
                ->values();
            $files = collect($resolvedItems)
                ->where('type', 'file')
                ->map(fn (array $item) => $item['model']->load(['tags']))
                ->values();
            $allItems = $folders->concat($files);
        } else {
            $folders = $this->getFoldersProperty();
            $files = $this->getMediaFilesProperty();
            $allItems = $folders->concat($files);
        }

        $sortProperty = $this->sortField ?: 'name';
        if ($sortProperty === 'mime_type') {
            $allItems = $allItems->map(function ($item) {
                $item->sort_type = $item instanceof ($this->getFolderModel()) ? 'folder' : $item->mime_type;

                return $item;
            });
            $sortProperty = 'sort_type';
        }

        $sortFlags = $sortProperty === 'name' ? (SORT_NATURAL | SORT_FLAG_CASE) : SORT_REGULAR;

        $sortCallback = function ($item) use ($sortProperty) {
            if ($sortProperty === 'created_at') {
                return $item->created_at?->timestamp ?? 0;
            }

            return $item->{$sortProperty} ?? '';
        };

        $allItems = $allItems->sort(function ($a, $b) use ($sortProperty, $sortCallback) {
            // Folders always first (priority 0) then files (priority 1)
            $aPriority = $a instanceof ($this->getFolderModel()) ? 0 : 1;
            $bPriority = $b instanceof ($this->getFolderModel()) ? 0 : 1;

            if ($aPriority !== $bPriority) {
                return $aPriority <=> $bPriority;
            }

            // Same category? Apply standard sort
            $valA = $sortCallback($a);
            $valB = $sortCallback($b);

            $result = ($sortProperty === 'name')
                ? strnatcasecmp((string) $valA, (string) $valB)
                : $valA <=> $valB;

            return $this->sortDirection === 'desc' ? -$result : $result;
        });

        $allItems = $allItems->values();

        // Manual pagination logic
        $page = $this->getPage($this->getPageName());
        $perPage = $this->perPage;

        if ($perPage === 'all') {
            $items = $allItems->mapWithKeys(fn ($item) => [
                ($item instanceof ($this->getFolderModel()) ? 'folder-' : 'file-').$item->getKey() => $item,
            ]);

            return new LengthAwarePaginator(
                $items,
                $allItems->count(),
                $allItems->count() ?: 1,
                1,
                [
                    'path' => Paginator::resolveCurrentPath(),
                    'pageName' => $this->getPageName(),
                ]
            );
        }
        $items = $allItems->forPage($page, $perPage)
            ->mapWithKeys(fn ($item) => [
                ($item instanceof ($this->getFolderModel()) ? 'folder-' : 'file-').$item->getKey() => $item,
            ]);

        return new LengthAwarePaginator(
            $items,
            $allItems->count(),
            $perPage,
            $page,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => $this->getPageName(),
            ]
        );
    }

    public function getSelectedFileProperty(): ?File
    {
        if (count($this->selectedItems) !== 1) {
            return null;
        }

        $item = $this->resolveItemKey(reset($this->selectedItems));

        if (! $item || $item['type'] !== 'file') {
            return null;
        }

        return $item['model'] instanceof File ? $item['model'] : null;
    }

    public function getSelectedItemsDataProperty(): array
    {
        if (empty($this->selectedItems)) {
            return [];
        }

        $filesCount = 0;
        $foldersCount = 0;
        $totalSize = 0;
        $items = [];

        $resolvedItems = $this->resolveSelectedItems();

        if ($resolvedItems === null) {
            return [];
        }

        foreach ($resolvedItems as $item) {
            $type = $item['type'];

            if ($type === 'folder') {
                $folder = $item['model'];

                if (! $folder instanceof Folder) {
                    return [];
                }

                $items[] = $folder;
                $descendantIds = $this->getScopedDescendantFolderIds($folder);
                $allFolderIdsInThisSelection = array_merge([$folder->getKey()], $descendantIds);

                // Add all folders found in this branch to the total count
                $foldersCount += count($allFolderIdsInThisSelection);

                // Add all files found in this branch
                $folderFiles = $this->getScopedFileQuery()
                    ->whereIn('folder_id', $allFolderIdsInThisSelection)
                    ->get();

                $filesCount += $folderFiles->count();
                $totalSize += (int) $folderFiles->sum('size');
            } else {
                // It's a single file selection
                $file = $item['model'];

                if (! $file instanceof File) {
                    return [];
                }

                $items[] = $file;
                $filesCount++;
                $totalSize += $file->size;
            }
        }

        return [
            'files_count' => $filesCount,
            'folders_count' => $foldersCount,
            'size' => $totalSize,
            'items' => $items,
        ];
    }

    protected function fileDetailsSchema(File $file): array
    {
        return [
            ImageEntry::make('sel_preview')
                ->hiddenLabel()
                ->state(static function () use ($file) {
                    $url = $file->getUrl('preview');

                    return str($url)->replace('–', '%E2%80%93')->toString();
                })
                ->imageWidth('100%')
                ->imageHeight('auto')
                ->extraImgAttributes(['class' => 'object-contain w-full'])
                ->visible(static function () use ($file) {
                    $mimeType = $file->mime_type;

                    return str($mimeType)->startsWith('image/') || str($mimeType)->startsWith('video/');
                }),

            TextEntry::make('sel_thumb')
                ->hiddenLabel()
                ->state(new HtmlString(Blade::render('<div class="flex items-center justify-center bg-gray-100 dark:bg-gray-800 rounded-lg h-32"><x-heroicon-o-document-text class="w-12 h-12 text-gray-400" /></div>')))
                ->html()
                ->visible(! str($file->mime_type)->startsWith('image/') && ! str($file->mime_type)->startsWith('video/')),

            TextEntry::make('sel_name')
                ->hiddenLabel()
                ->state($file->name.($file->extension ? '.'.$file->extension : ''))
                ->weight(FontWeight::Bold),

            Flex::make([
                TextEntry::make('sel_size')
                    ->label(__('media-manager::media-manager.details.size'))
                    ->state(Number::fileSize($file->size ?? 0))
                    ->badge(),
                TextEntry::make('sel_type')
                    ->label(__('media-manager::media-manager.details.type'))
                    ->state($file->mime_type)
                    ->badge(),
            ]),

            TextEntry::make('sel_caption')
                ->label(__('media-manager::media-manager.fields.caption'))
                ->state(fn () => $file->caption ?? __('media-manager::media-manager.messages.no_caption'))
                ->color(fn () => $file->caption ? null : 'gray')
                ->hintAction(
                    Action::make('editFileDetails')
                        ->label(__('media-manager::media-manager.actions.edit'))
                        ->icon('heroicon-m-pencil-square')
                        ->schema([
                            TextInput::make('caption')
                                ->label(__('media-manager::media-manager.fields.caption')),
                            TextInput::make('alt_text')
                                ->label(__('media-manager::media-manager.fields.alt_text')),
                        ])
                        ->fillForm(fn () => [
                            'caption' => $file->caption,
                            'alt_text' => $file->alt_text,
                        ])
                        ->action(fn (array $data) => $this->saveFileDetails($data))
                ),

            TextEntry::make('alt_text')
                ->label(__('media-manager::media-manager.fields.alt_text'))
                ->state(fn () => $file->alt_text ?? __('media-manager::media-manager.messages.no_alt_text'))
                ->color(fn () => $file->alt_text ? null : 'gray'),

            TextEntry::make('sel_path')
                ->label(__('media-manager::media-manager.details.public_url'))
                ->state($file->getUrl())
                ->copyable()
                ->limit(30)
                ->hintActions([
                    Action::make('locate')
                        ->iconButton()
                        ->icon(Heroicon::OutlinedMagnifyingGlassCircle)
                        ->action(fn () => $this->locateItem("file-{$file->getKey()}")),
                    MediaAction::make($file->name)
                        ->iconButton()
                        ->slideOver()
                        ->icon(Heroicon::OutlinedEye)
                        ->media($file->getUrl()),
                    Action::make('open_url')
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->iconButton()
                        ->url($file->getUrl(), true),
                ]),

            TextEntry::make('sel_created_at')
                ->label(__('media-manager::media-manager.details.uploaded'))
                ->state($file->created_at)
                ->since()
                ->color('gray'),

            TagsInput::make('activeTags')
                ->label(__('media-manager::media-manager.details.tags'))
                ->suggestions($this->getTagModel()::pluck('name')->toArray())
                ->live()
                ->visible(fn () => $this->isEditingTags)
                ->hintAction(
                    Action::make('saveTags')
                        ->icon('heroicon-m-check')
                        ->color('success')
                        ->action(fn () => $this->saveTags())
                ),

            TextEntry::make('tags_display')
                ->label(__('media-manager::media-manager.details.tags'))
                ->state($file->tags->pluck('name')->isNotEmpty()
                    ? $file->tags->pluck('name')
                    : __('media-manager::media-manager.messages.no_tags'))
                ->visible(fn () => ! $this->isEditingTags)
                ->badge()
                ->hintAction(
                    Action::make('editTags')
                        ->icon('heroicon-m-pencil-square')
                        ->action(function () use ($file) {
                            $this->selectedFileId = $file->getKey();
                            $this->editingFolderId = null;
                            $this->activeTags = $file->tags->pluck('name')->toArray();
                            $this->isEditingTags = true;
                            $this->clearCachedSchemas();
                        })
                ),

        ];
    }

    protected function folderDetailsSchema(Folder $folder): array
    {
        try {
            $recursiveStats = $this->getResolvedFolderStats($folder);
        } catch (UnresolvableMediaSelection) {
            return [];
        }

        return [
            TextEntry::make('sel_folder_name')
                ->label(__('media-manager::media-manager.details.folder'))
                ->state($folder->name)
                ->weight(FontWeight::Bold)
                ->size(TextSize::Large),

            TextEntry::make('sel_folder_created_at')
                ->label(__('media-manager::media-manager.details.created'))
                ->state($folder->created_at)
                ->date(),

            TextEntry::make('sel_folder_total_size')
                ->label(__('media-manager::media-manager.details.total_size'))
                ->state(Number::fileSize($recursiveStats['total_size']))
                ->badge()
                ->color('success'),

            Flex::make([
                /*TextEntry::make('sel_folder_items')
                    ->label('Children')
                    ->state(($folder->children_count ?? 0) + ($folder->files_count ?? 0))
                    ->suffix(' items'),*/

                /* TextEntry::make('sel_folder_recursive_items')
                     ->label('Total Items')
                     ->state($recursiveStats['files_count'] + $recursiveStats['folders_count'])
                     ->suffix(' items')
                     ->badge(),*/

                // Separated Files Count
                TextEntry::make('sel_folder_recursive_files')
                    ->label(__('media-manager::media-manager.details.files'))
                    ->state($recursiveStats['files_count'])
                    ->badge(),

                // Separated Folders Count (Nested sub-folders)
                TextEntry::make('sel_folder_recursive_folders')
                    ->label(__('media-manager::media-manager.details.folders'))
                    ->state($recursiveStats['folders_count'])
                    ->badge(),
            ]),

            TagsInput::make('activeTags')
                ->label(__('media-manager::media-manager.details.tags'))
                ->suggestions($this->getTagModel()::pluck('name')->toArray())
                ->live()
                ->visible(fn () => $this->isEditingTags)
                ->hintAction(
                    Action::make('saveFolderTags')
                        ->icon('heroicon-m-check')
                        ->color('success')
                        ->action(fn () => $this->saveTags())
                ),

            TextEntry::make('folder_tags_display')
                ->label(__('media-manager::media-manager.details.tags'))
                ->state($folder->tags->pluck('name')->isNotEmpty()
                    ? $folder->tags->pluck('name')
                    : __('media-manager::media-manager.messages.no_tags'))
                ->visible(fn () => ! $this->isEditingTags)
                ->badge()
                ->hintAction(
                    Action::make('editFolderTags')
                        ->icon('heroicon-m-pencil-square')
                        ->action(function () use ($folder) {
                            $this->editingFolderId = $folder->getKey();
                            $this->selectedFileId = null;
                            $this->activeTags = $folder->tags->pluck('name')->toArray();
                            $this->isEditingTags = true;
                            $this->clearCachedSchemas();
                        })
                ),
        ];
    }

    public function locateItem(string $itemKey): void
    {
        $this->search = '';

        $item = $this->resolveItemKey($itemKey);

        if (! $item) {
            $this->notifyUnavailableSelection();

            return;
        }

        $type = $item['type'];
        $id = $item['model']->getKey();
        $parentId = $type === 'folder'
            ? $item['model']->getAttribute('parent_id')
            : $item['model']->getAttribute('folder_id');

        // 1. Move to the correct folder
        $this->setCurrentFolder($parentId);

        // 2. Clear "Show Selected Only" to see the context
        $this->showSelectedOnly = false;

        // 3. Calculate page
        $perPage = (int) $this->perPage;
        if ($perPage > 0) {
            $folders = $this->getFoldersProperty();
            $files = $this->getMediaFilesProperty();
            $allItems = $folders->concat($files);

            // Re-apply sorting to match getItemsProperty
            $sortProperty = $this->sortField ?: 'name';
            if ($sortProperty === 'mime_type') {
                $allItems = $allItems->map(function ($item) {
                    $item->sort_type = $item instanceof ($this->getFolderModel()) ? 'folder' : $item->mime_type;

                    return $item;
                });
                $sortProperty = 'sort_type';
            }

            $sortCallback = function ($item) use ($sortProperty) {
                if ($sortProperty === 'created_at') {
                    return $item->created_at?->timestamp ?? 0;
                }

                return $item->{$sortProperty} ?? '';
            };

            $allItems = $allItems->sort(function ($a, $b) use ($sortProperty, $sortCallback) {
                $aPriority = $a instanceof ($this->getFolderModel()) ? 0 : 1;
                $bPriority = $b instanceof ($this->getFolderModel()) ? 0 : 1;

                if ($aPriority !== $bPriority) {
                    return $aPriority <=> $bPriority;
                }

                $valA = $sortCallback($a);
                $valB = $sortCallback($b);

                $result = ($sortProperty === 'name')
                    ? strnatcasecmp((string) $valA, (string) $valB)
                    : $valA <=> $valB;

                return $this->sortDirection === 'desc' ? -$result : $result;
            })->values();

            $index = $allItems->search(function ($item) use ($type, $id) {
                return ($item instanceof ($this->getFolderModel()) ? 'folder' : 'file') === $type && (string) $item->getKey() === (string) $id;
            });

            if ($index !== false) {
                $page = floor($index / $perPage) + 1;
                $this->setPage($page, $this->getPageName());
            }
        }

        $this->clearCachedSchemas();
    }

    public function setCurrentFolder(int|string|null $id): void
    {
        if ($id === null || $id === '' || $id === 0 || $id === '0') {
            $folder = null;
        } else {
            $folder = $this->getPlugin()->resolveFolder($id);

            if (! $folder) {
                $this->currentFolderId = $id;
                $this->currentFolder = null;
                $this->editingFolderId = null;
                $this->isEditingTags = false;
                $this->generateBreadcrumbs();

                return;
            }
        }

        $this->currentFolderId = $folder?->getKey();
        $this->currentFolder = $folder ? $this->loadFolderForDisplay($folder) : null;
        $this->editingFolderId = null;
        $this->isEditingTags = false;
        $this->generateBreadcrumbs();
        $this->setPage(1, $this->getPageName());

        $this->dispatch('media-folder-changed', folderId: $this->currentFolderId, statePath: $this->statePath);
    }

    public function saveFileDetails(array $data): void
    {
        if (count($this->selectedItems) === 1) {
            $item = $this->resolveItemKey(reset($this->selectedItems));

            if ($item && $item['type'] === 'file') {
                $file = $item['model'];

                $file->update([
                    'caption' => $data['caption'] ?? null,
                    'alt_text' => $data['alt_text'] ?? null,
                ]);

                $this->clearCachedSchemas();

                Notification::make()
                    ->title(__('media-manager::media-manager.messages.file_updated_successfully'))
                    ->success()
                    ->send();

                return;
            }
        }

        $this->notifyUnavailableSelection();
    }

    public function saveTags(): void
    {
        $model = null;

        if (count($this->selectedItems) === 1) {
            $item = $this->resolveItemKey(reset($this->selectedItems));
            $model = $item['model'] ?? null;
        } elseif ($this->editingFolderId) {
            $model = $this->getPlugin()->resolveFolder($this->editingFolderId);
        } elseif ($this->currentFolderId) {
            $model = $this->getPlugin()->resolveFolder($this->currentFolderId);
        }

        if ($model) {
            $tagIds = collect($this->activeTags)->map(function ($name) {
                return $this->getTagModel()::firstOrCreate(['name' => $name])->id;
            })->toArray();

            $model->tags()->sync($tagIds);
        } else {
            $this->notifyUnavailableSelection();
        }

        $this->isEditingTags = false;
        $this->editingFolderId = null;
        $this->clearCachedSchemas();
    }

    public function generateBreadcrumbs(): void
    {
        $breadcrumbs = [];
        $folder = $this->currentFolder;

        while ($folder) {
            array_unshift($breadcrumbs, [
                'id' => $folder->getKey(),
                'name' => $folder->name,
            ]);
            $parentId = $folder->getAttribute('parent_id');
            $folder = $parentId === null
                ? null
                : $this->getPlugin()->resolveFolder($parentId);
        }

        $this->breadcrumbs = $breadcrumbs;
    }

    public function clearSelectionAction(): Action
    {
        return Action::make('clearSelection')
            ->label(__('media-manager::media-manager.actions.clear'))
            ->icon(Heroicon::XMark)
            ->color('danger')
            ->outlined()
            ->action(fn () => $this->clearSelection());
    }

    public function bulkDeleteAction(): Action
    {
        return Action::make('bulkDelete')
            ->label(__('media-manager::media-manager.actions.delete'))
            ->icon(Heroicon::Trash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('media-manager::media-manager.messages.delete_selected_heading'))
            ->modalDescription(__('media-manager::media-manager.messages.delete_selected_description'))
            ->modalSubmitActionLabel(__('media-manager::media-manager.messages.yes_delete_them'))
            ->action(fn () => $this->deleteSelectedItems());
    }

    public function bulkMoveAction(): Action
    {
        return Action::make('bulkMove')
            ->label(__('media-manager::media-manager.actions.move'))
            ->icon(Heroicon::ArrowsRightLeft)
            ->schema([
                SelectTree::make('folder_id')
                    ->label(__('media-manager::media-manager.fields.target_folder'))
                    ->query($this->getResolvableFolderQuery()->orderBy('name'), 'name', 'parent_id')
                    ->prepend([
                        'name' => __('media-manager::media-manager.messages.root'),
                        'value' => 0,
                    ])
                    ->enableBranchNode()
                    ->withCount()
                    ->required()
                    ->searchable(),
            ])
            ->action(fn (array $data) => $this->moveSelectedItems($data['folder_id']));
    }

    protected function getFolderTreePath(Model $folder): string
    {
        /** @var Folder $folder */
        $path = [$folder->name];
        $parentId = $folder->getAttribute('parent_id');

        while ($parentId !== null && ($parent = $this->getPlugin()->resolveFolder($parentId))) {
            array_unshift($path, $parent->name);
            $parentId = $parent->getAttribute('parent_id');
        }

        return implode(' / ', $path);
    }

    public function createFolderAction(): Action
    {
        return Action::make('createFolder')
            ->label(__('media-manager::media-manager.actions.create_folder'))
            ->icon(Heroicon::OutlinedFolderPlus)
            ->schema([
                TextInput::make('name')
                    ->label(__('media-manager::media-manager.fields.folder_name'))
                    ->required(),
            ])
            ->action(function (array $data) {
                try {
                    $parent = $this->resolveCurrentFolder();
                } catch (UnresolvableMediaSelection) {
                    $this->notifyUnavailableSelection();

                    return;
                }

                $this->getFolderModel()::create([
                    'name' => $data['name'],
                    'parent_id' => $parent?->getKey(),
                ]);

                $this->dispatch('media-uploaded');
                $this->clearCachedSchemas();
            });
    }

    public function goUpAction(): Action
    {
        return Action::make('goUp')
            ->label(__('media-manager::media-manager.actions.go_up'))
            ->icon('heroicon-m-arrow-left')
            ->iconButton()
            ->color('gray')
            ->action(function () {
                if ($this->currentFolder) {
                    $this->setCurrentFolder($this->currentFolder->parent_id);
                }

                $this->dispatch('media-uploaded');
                $this->clearCachedSchemas();
            })->visible(fn () => $this->currentFolderId !== null);
    }

    public function uploadAction(): Action
    {
        return Action::make('upload')
            ->label(__('media-manager::media-manager.actions.upload'))
            ->icon('heroicon-m-arrow-up-tray')
            ->schema([
                FileUpload::make('files')
                    ->label(__('media-manager::media-manager.fields.files'))
                    ->multiple()
                    ->preserveFilenames()
                    ->disk(fn () => filament('media-manager')->getDisk())
                    ->required(),
                TagsInput::make('tags')
                    ->label(__('media-manager::media-manager.fields.tags'))
                    ->suggestions($this->getTagModel()::pluck('name')->toArray()),
                TextInput::make('caption')
                    ->label(__('media-manager::media-manager.fields.caption')),
                TextInput::make('alt_text')
                    ->label(__('media-manager::media-manager.fields.alt_text')),
            ])
            ->action(function (array $data) {
                try {
                    $folder = $this->resolveCurrentFolder();
                } catch (UnresolvableMediaSelection) {
                    $this->notifyUnavailableSelection();

                    return;
                }

                foreach ($data['files'] as $file) {
                    $filename = $file instanceof UploadedFile
                        ? $file->getClientOriginalName()
                        : basename($file);

                    $name = pathinfo($filename, PATHINFO_FILENAME);

                    $fileModel = $this->getFileModel()::create([
                        'name' => $name,
                        'uploaded_by_user_id' => auth()->id(),
                        'folder_id' => $folder?->getKey(),
                        'caption' => $data['caption'] ?? null,
                        'alt_text' => $data['alt_text'] ?? null,
                    ]);

                    if (isset($data['tags'])) {
                        $tagIds = collect($data['tags'])->map(function ($name) {
                            return $this->getTagModel()::firstOrCreate(['name' => $name])->id;
                        })->toArray();

                        $fileModel->tags()->sync($tagIds);
                    }

                    try {
                        $diskName = filament('media-manager')->getDisk();

                        if ($file instanceof UploadedFile) {
                            $media = $fileModel->addMediaFromString($file->get())
                                ->usingFileName($filename)
                                ->toMediaCollection('default', $diskName);
                        } else {
                            // $file is a path representing a temporarily uploaded file string from Livewire FileUpload
                            $disk = Storage::disk($diskName);

                            // Try to find the actual path by checking existence
                            // Some S3 providers return 403 for HeadObject if file doesn't exist or permissions are tight
                            $pathsToTry = [
                                $file,
                                'livewire-tmp/'.$file,
                            ];

                            $actualPath = $file;
                            foreach ($pathsToTry as $candidate) {
                                try {
                                    if ($disk->exists($candidate)) {
                                        $actualPath = $candidate;
                                        break;
                                    }
                                } catch (\Throwable $e) {
                                    // If exists() fails, we'll try the next candidate or let addMediaFromDisk fail
                                    continue;
                                }
                            }

                            try {
                                $media = $fileModel->addMediaFromDisk($actualPath, $diskName)
                                    ->usingFileName($filename)
                                    ->toMediaCollection('default', $diskName);
                            } catch (\Throwable $e) {
                                // Fallback: If addMediaFromDisk fails, try getting the content directly
                                // (sometimes GetObject works when HeadObject/exists fails)
                                try {
                                    $content = $disk->get($actualPath);
                                    $media = $fileModel->addMediaFromString($content)
                                        ->usingFileName($filename)
                                        ->toMediaCollection('default', $diskName);
                                } catch (\Throwable $finalError) {
                                    // Re-throw the original error if fallback also fails
                                    throw $e;
                                }
                            }
                        }

                        $fileModel->update([
                            'size' => $media->size,
                            'mime_type' => $media->mime_type,
                            'extension' => $media->extension,
                            'width' => $media->getCustomProperty('width'),
                            'height' => $media->getCustomProperty('height'),
                        ]);
                    } catch (\Throwable $e) {
                        // Log error or handle gracefully
                        Log::error('Media Manager Upload Error: '.$e->getMessage());

                        // We still have the record but media was not attached.
                        // We might want to delete the record if media fails
                        $fileModel->delete();

                        $this->dispatch('media-upload-error', message: $e->getMessage());
                    }
                }

                $this->dispatch('media-uploaded');
                $this->clearCachedSchemas();
            });
    }

    public function selectSelectedItems(): void
    {
        if (! $this->isPicker) {
            return;
        }

        $items = $this->resolveSelectedItems();

        if ($items === null) {
            $this->notifyUnavailableSelection();

            return;
        }

        $fileIds = collect($items)
            ->where('type', 'file')
            ->map(fn (array $item) => $item['model']->getKey())
            ->all();

        // If no items are selected in multiple, check if a single file is being viewed
        if (empty($fileIds) && $this->selectedFileId) {
            $fileIds = [$this->selectedFileId];
        }

        if (empty($fileIds)) {
            Notification::make()
                ->title(__('media-manager::media-manager.messages.please_select_at_least_one_file'))
                ->warning()
                ->send();

            return;
        }

        try {
            $files = $this->getPlugin()->resolveFilesOrFail($fileIds)->load('media');
        } catch (UnresolvableMediaSelection) {
            $this->notifyUnavailableSelection();

            return;
        }

        $uuids = $files->map(fn ($file) => $file->getFirstMedia('default')?->uuid)->filter()->values()->toArray();

        $this->dispatch('media-picker-selected', [
            'pickerId' => $this->pickerId,
            'uuids' => $uuids,
        ]);

        $this->dispatch('close-modal', id: 'media-browser-modal');
    }

    public function deleteSelectedItems(): void
    {
        $items = $this->resolveSelectedItems();

        if ($items === null) {
            $this->notifyUnavailableSelection();

            return;
        }

        try {
            $plan = $this->buildDeletionPlan($items);
        } catch (UnresolvableMediaSelection) {
            $this->notifyUnavailableSelection();

            return;
        }

        // Authorization is fully validated before the first mutation. The SQL transaction cannot
        // restore a physical file that a model deletion has already removed from storage.
        DB::transaction(function () use ($plan): void {
            $deletedFileKeys = [];
            $deletedFolderKeys = [];

            foreach ($plan['root_folders'] as $folder) {
                $this->recursiveDeleteFolder($folder, $deletedFileKeys, $deletedFolderKeys);
            }

            foreach ($plan['files'] as $file) {
                $key = (string) $file->getKey();

                if (! isset($deletedFileKeys[$key])) {
                    $file->delete();
                    $deletedFileKeys[$key] = true;
                }
            }
        });

        $this->selectedItems = [];
        $this->clearCachedSchemas();
        $this->syncState();
        $this->dispatch('media-updated');

        Notification::make()
            ->title(__('media-manager::media-manager.messages.items_deleted_successfully'))
            ->success()
            ->send();
    }

    /**
     * @param  array<string, bool>  $deletedFileKeys
     * @param  array<string, bool>  $deletedFolderKeys
     */
    protected function recursiveDeleteFolder(Folder $folder, array &$deletedFileKeys, array &$deletedFolderKeys): void
    {
        $folderKey = (string) $folder->getKey();

        if (isset($deletedFolderKeys[$folderKey])) {
            return;
        }

        foreach ($folder->getRelation('children') as $subFolder) {
            $this->recursiveDeleteFolder($subFolder, $deletedFileKeys, $deletedFolderKeys);
        }

        foreach ($folder->getRelation('files') as $file) {
            $fileKey = (string) $file->getKey();

            if (! isset($deletedFileKeys[$fileKey])) {
                $file->delete();
                $deletedFileKeys[$fileKey] = true;
            }
        }

        $folder->delete();
        $deletedFolderKeys[$folderKey] = true;
    }

    /**
     * Build and validate the complete deletion graph before any database or storage mutation.
     *
     * @param  array<int, array{type: 'file'|'folder', model: File|Folder, key: string}>  $items
     * @return array{files: EloquentCollection<int, File>, root_folders: EloquentCollection<int, Folder>}
     */
    protected function buildDeletionPlan(array $items): array
    {
        $plugin = $this->getPlugin();
        $plannedFiles = [];
        $plannedFolders = [];
        $selectedFolderKeys = [];

        foreach ($items as $item) {
            if ($item['type'] === 'file') {
                $file = $item['model'];

                if (! $file instanceof File) {
                    throw new UnresolvableMediaSelection('One or more selected media items are unavailable.');
                }

                $plannedFiles[(string) $file->getKey()] = $file;

                continue;
            }

            $folder = $item['model'];

            if (! $folder instanceof Folder) {
                throw new UnresolvableMediaSelection('One or more selected media items are unavailable.');
            }

            $selectedFolderKeys[(string) $folder->getKey()] = true;
            $folderIds = array_merge([$folder->getKey()], $folder->getAllDescendantIds());
            $folderModel = $this->getFolderModel();
            $scopedFolderIds = $plugin->scopeFolderQuery($folderModel::query())
                ->whereKey($folderIds)
                ->pluck((new $folderModel)->getKeyName())
                ->all();

            if (! $this->containSameIdentifiers($folderIds, $scopedFolderIds)) {
                throw new UnresolvableMediaSelection('One or more selected media items are unavailable.');
            }

            foreach ($plugin->resolveFoldersOrFail($folderIds) as $resolvedFolder) {
                $plannedFolders[(string) $resolvedFolder->getKey()] = $resolvedFolder;
            }

            $fileModel = $this->getFileModel();
            $fileKeyName = (new $fileModel)->getKeyName();

            // The unscoped key query detects hidden graph members without hydrating their models.
            $fileIds = $fileModel::query()
                ->whereIn('folder_id', $folderIds)
                ->pluck($fileKeyName)
                ->all();
            $scopedFileIds = $plugin->scopeFileQuery($fileModel::query())
                ->whereKey($fileIds)
                ->pluck($fileKeyName)
                ->all();

            if (! $this->containSameIdentifiers($fileIds, $scopedFileIds)) {
                throw new UnresolvableMediaSelection('One or more selected media items are unavailable.');
            }

            foreach ($plugin->resolveFilesOrFail($fileIds) as $resolvedFile) {
                $plannedFiles[(string) $resolvedFile->getKey()] = $resolvedFile;
            }
        }

        $folderCollection = new EloquentCollection(array_values($plannedFolders));
        $fileCollection = new EloquentCollection(array_values($plannedFiles));

        foreach ($folderCollection as $folder) {
            $folder->setRelation('children', $folderCollection
                ->filter(fn (Model $candidate): bool => (string) $candidate->getAttribute('parent_id') === (string) $folder->getKey())
                ->values());
            $folder->setRelation('files', $fileCollection
                ->filter(fn (Model $file): bool => (string) $file->getAttribute('folder_id') === (string) $folder->getKey())
                ->values());
        }

        $rootFolders = $folderCollection->filter(function (Folder $folder) use ($plannedFolders, $selectedFolderKeys): bool {
            $parentId = $folder->getAttribute('parent_id');

            while ($parentId !== null && isset($plannedFolders[(string) $parentId])) {
                if (isset($selectedFolderKeys[(string) $parentId])) {
                    return false;
                }

                $parentId = $plannedFolders[(string) $parentId]->getAttribute('parent_id');
            }

            return isset($selectedFolderKeys[(string) $folder->getKey()]);
        })->values();

        return ['files' => $fileCollection, 'root_folders' => $rootFolders];
    }

    protected function containSameIdentifiers(array $expected, array $actual): bool
    {
        $normalize = static function (array $identifiers): array {
            $identifiers = array_values(array_unique(array_map('strval', $identifiers)));
            sort($identifiers);

            return $identifiers;
        };

        return $normalize($expected) === $normalize($actual);
    }

    public function moveSelectedItems(int|string|null $targetFolderId): void
    {
        // Treat 0 as null (Root)
        $targetFolderId = ($targetFolderId === 0 || $targetFolderId === '0' || $targetFolderId === null) ? null : $targetFolderId;
        $targetFolder = $targetFolderId === null
            ? null
            : $this->getPlugin()->resolveFolder($targetFolderId);
        $items = $this->resolveSelectedItems();

        if (($targetFolderId !== null && ! $targetFolder) || $items === null) {
            $this->notifyUnavailableSelection();

            return;
        }

        $resolvedTargetFolderId = $targetFolder?->getKey();

        foreach ($items as $item) {
            if ($item['type'] !== 'folder') {
                continue;
            }

            $folder = $item['model'];

            if (! $folder instanceof Folder) {
                $this->notifyUnavailableSelection();

                return;
            }

            $targetKey = $resolvedTargetFolderId === null ? null : (string) $resolvedTargetFolderId;
            $descendantKeys = array_map('strval', $folder->getAllDescendantIds());

            if ($targetKey === (string) $folder->getKey() || ($targetKey !== null && in_array($targetKey, $descendantKeys, true))) {
                $this->notifyInvalidMove();

                return;
            }
        }

        DB::transaction(function () use ($items, $resolvedTargetFolderId): void {
            foreach ($items as $item) {
                if ($item['type'] === 'folder') {
                    $folder = $item['model'];

                    $folder->update(['parent_id' => $resolvedTargetFolderId]);
                } else {
                    $item['model']->update(['folder_id' => $resolvedTargetFolderId]);
                }
            }
        });

        $this->selectedItems = [];
        $this->clearCachedSchemas();
        $this->syncState();
        $this->dispatch('media-updated');

        Notification::make()
            ->title(__('media-manager::media-manager.messages.items_moved_successfully'))
            ->success()
            ->send();
    }

    public function render(): View
    {
        return view('media-manager::livewire.media-browser');
    }
}
