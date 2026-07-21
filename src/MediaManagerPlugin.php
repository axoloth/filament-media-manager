<?php

namespace Slimani\MediaManager;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Slimani\MediaManager\Exceptions\InvalidFileModelClass;
use Slimani\MediaManager\Exceptions\InvalidFolderModelClass;
use Slimani\MediaManager\Exceptions\InvalidMediaBrowserClass;
use Slimani\MediaManager\Exceptions\InvalidMediaQueryScope;
use Slimani\MediaManager\Exceptions\InvalidResolvedFileModel;
use Slimani\MediaManager\Exceptions\InvalidResolvedFolderModel;
use Slimani\MediaManager\Exceptions\UnresolvableMediaSelection;
use Slimani\MediaManager\Livewire\MediaBrowser;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Models\Folder;
use Slimani\MediaManager\Models\MediaAttachment;
use Slimani\MediaManager\Models\Tag;
use Slimani\MediaManager\Pages\MediaManager;

class MediaManagerPlugin implements Plugin
{
    use EvaluatesClosures;

    protected string|Closure $page = MediaManager::class;

    protected string|Closure $fileModel = File::class;

    protected string|Closure $folderModel = Folder::class;

    protected string|Closure $tagModel = Tag::class;

    protected string|Closure $attachmentModel = MediaAttachment::class;

    protected string|Closure $mediaBrowser = MediaBrowser::class;

    protected ?Closure $fileResolver = null;

    protected ?Closure $folderResolver = null;

    protected ?Closure $fileQueryScope = null;

    protected ?Closure $folderQueryScope = null;

    protected string|Closure|null $disk = null;

    protected string|Closure|null $navigationGroup = null;

    protected string|Closure|null $navigationLabel = null;

    protected string|Closure|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected int|Closure|null $navigationSort = null;

    protected bool|Closure $shouldRegisterNavigation = true;

    protected bool|Closure $withVideoThumbnails = false;

    protected array|Closure $headerWidgets = [];

    protected array|Closure $footerWidgets = [];

    protected View|Closure|null $header = null;

    protected View|Closure|null $footer = null;

    public function getId(): string
    {
        return 'media-manager';
    }

    public function register(Panel $panel): void
    {
        $panel->pages([
            $this->getPage(),
        ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }

    public static function make(): static
    {
        return app(static::class);
    }

    /*
     * Customize the Media Manager page or replace it entirely.
     *
     * @param  string|Closure  $page
     */
    public function mediaManagerPage(string|Closure $page): static
    {
        $this->page = $page;

        return $this;
    }

    public function getPage(): string
    {
        return (string) $this->evaluate($this->page);
    }

    public function fileModel(string|Closure $model): static
    {
        $this->fileModel = $model;

        return $this;
    }

    public function getFileModel(): string
    {
        $model = $this->evaluate($this->fileModel);

        if (! is_string($model) || ! class_exists($model) || ($model !== File::class && ! is_subclass_of($model, File::class))) {
            throw new InvalidFileModelClass('The configured file model must be a valid class extending '.File::class.'.');
        }

        return $model;
    }

    public function folderModel(string|Closure $model): static
    {
        $this->folderModel = $model;

        return $this;
    }

    public function getFolderModel(): string
    {
        $model = $this->evaluate($this->folderModel);

        if (! is_string($model) || ! class_exists($model) || ($model !== Folder::class && ! is_subclass_of($model, Folder::class))) {
            throw new InvalidFolderModelClass('The configured folder model must be a valid class extending '.Folder::class.'.');
        }

        return $model;
    }

    public function tagModel(string|Closure $model): static
    {
        $this->tagModel = $model;

        return $this;
    }

    public function getTagModel(): string
    {
        return (string) $this->evaluate($this->tagModel);
    }

    public function attachmentModel(string|Closure $model): static
    {
        $this->attachmentModel = $model;

        return $this;
    }

    public function getAttachmentModel(): string
    {
        return (string) $this->evaluate($this->attachmentModel);
    }

    /**
     * Configure the Livewire component class used to browse media.
     */
    public function mediaBrowser(string|Closure $mediaBrowser): static
    {
        $this->mediaBrowser = $mediaBrowser;

        return $this;
    }

    /**
     * Resolve and validate the configured media browser class.
     */
    public function getMediaBrowser(): string
    {
        $mediaBrowser = $this->evaluate($this->mediaBrowser);

        if (! is_string($mediaBrowser) || ! class_exists($mediaBrowser) || ($mediaBrowser !== MediaBrowser::class && ! is_subclass_of($mediaBrowser, MediaBrowser::class))) {
            throw new InvalidMediaBrowserClass('The configured media browser must be a valid class extending '.MediaBrowser::class.'.');
        }

        return $mediaBrowser;
    }

    /**
     * Configure the callback used to resolve file identifiers.
     */
    public function resolveFileUsing(?Closure $callback): static
    {
        $this->fileResolver = $callback;

        return $this;
    }

    public function scopeFileQueryUsing(?Closure $callback): static
    {
        $this->fileQueryScope = $callback;

        return $this;
    }

    public function scopeFileQuery(Builder $query): Builder
    {
        return $this->applyQueryScope($query, $this->fileQueryScope, $this->getFileModel(), 'file');
    }

    public function hasCustomFileQueryScope(): bool
    {
        return $this->fileQueryScope !== null;
    }

    /**
     * Resolve a file identifier through the configured resolver or default model query.
     */
    public function resolveFile(int|string $identifier): ?File
    {
        $modelClass = $this->getFileModel();
        $file = $this->fileResolver
            ? ($this->fileResolver)($modelClass, $identifier)
            : $this->scopeFileQuery($modelClass::query())->find($identifier);

        if ($file !== null && (! $file instanceof File || ! $file instanceof $modelClass)) {
            throw new InvalidResolvedFileModel("The file resolver must return an instance of {$modelClass} or null.");
        }

        if ($file !== null && $this->fileResolver && $this->hasCustomFileQueryScope() && ! $this->scopeFileQuery($modelClass::query())->whereKey($file->getKey())->exists()) {
            return null;
        }

        return $file;
    }

    /**
     * Configure the callback used to resolve folder identifiers.
     */
    public function resolveFolderUsing(?Closure $callback): static
    {
        $this->folderResolver = $callback;

        return $this;
    }

    public function scopeFolderQueryUsing(?Closure $callback): static
    {
        $this->folderQueryScope = $callback;

        return $this;
    }

    public function scopeFolderQuery(Builder $query): Builder
    {
        return $this->applyQueryScope($query, $this->folderQueryScope, $this->getFolderModel(), 'folder');
    }

    public function hasCustomFolderQueryScope(): bool
    {
        return $this->folderQueryScope !== null;
    }

    /**
     * Resolve a folder identifier through the configured resolver or default model query.
     */
    public function resolveFolder(int|string $identifier): ?Folder
    {
        $modelClass = $this->getFolderModel();
        $folder = $this->folderResolver
            ? ($this->folderResolver)($modelClass, $identifier)
            : $this->scopeFolderQuery($modelClass::query())->find($identifier);

        if ($folder !== null && (! $folder instanceof Folder || ! $folder instanceof $modelClass)) {
            throw new InvalidResolvedFolderModel("The folder resolver must return an instance of {$modelClass} or null.");
        }

        if ($folder !== null && $this->folderResolver && $this->hasCustomFolderQueryScope() && ! $this->scopeFolderQuery($modelClass::query())->whereKey($folder->getKey())->exists()) {
            return null;
        }

        return $folder;
    }

    /**
     * Resolve every unique file identifier without permitting a partial selection.
     *
     * @return EloquentCollection<int, File>
     */
    public function resolveFilesOrFail(array $identifiers): EloquentCollection
    {
        $identifiers = $this->normalizeIdentifiers($identifiers);

        if ($this->fileResolver === null) {
            $modelClass = $this->getFileModel();
            $filesByKey = $this->scopeFileQuery($modelClass::query())
                ->whereKey($identifiers)
                ->get()
                ->keyBy(fn (Model $file): string => (string) $file->getKey());

            if ($filesByKey->count() !== count($identifiers)) {
                throw new UnresolvableMediaSelection('One or more selected media files are unavailable.');
            }

            $orderedFiles = [];

            foreach ($identifiers as $identifier) {
                $file = $filesByKey->get((string) $identifier);

                if (! $file instanceof File) {
                    throw new UnresolvableMediaSelection('One or more selected media files are unavailable.');
                }

                $orderedFiles[] = $file;
            }

            return new EloquentCollection($orderedFiles);
        }

        $files = [];

        foreach ($identifiers as $identifier) {
            $file = $this->resolveFile($identifier);

            if (! $file) {
                throw new UnresolvableMediaSelection('One or more selected media files are unavailable.');
            }

            $files[] = $file;
        }

        return new EloquentCollection($files);
    }

    /**
     * Resolve every existing file while tolerating unavailable identifiers.
     *
     * @return EloquentCollection<int, File>
     */
    public function resolveFiles(array $identifiers): EloquentCollection
    {
        $identifiers = $this->normalizeIdentifiers($identifiers);

        if ($this->fileResolver === null) {
            $modelClass = $this->getFileModel();
            $filesByKey = $this->scopeFileQuery($modelClass::query())
                ->whereKey($identifiers)
                ->get()
                ->keyBy(fn (Model $file): string => (string) $file->getKey());

            $orderedFiles = [];

            foreach ($identifiers as $identifier) {
                $file = $filesByKey->get((string) $identifier);

                if ($file instanceof File) {
                    $orderedFiles[] = $file;
                }
            }

            return new EloquentCollection($orderedFiles);
        }

        $files = [];

        foreach ($identifiers as $identifier) {
            if ($file = $this->resolveFile($identifier)) {
                $files[] = $file;
            }
        }

        return new EloquentCollection($files);
    }

    /**
     * Resolve every unique folder identifier without permitting a partial selection.
     *
     * @return EloquentCollection<int, Folder>
     */
    public function resolveFoldersOrFail(array $identifiers): EloquentCollection
    {
        $identifiers = $this->normalizeIdentifiers($identifiers);

        if ($this->folderResolver === null) {
            $modelClass = $this->getFolderModel();
            $foldersByKey = $this->scopeFolderQuery($modelClass::query())
                ->whereKey($identifiers)
                ->get()
                ->keyBy(fn (Model $folder): string => (string) $folder->getKey());

            if ($foldersByKey->count() !== count($identifiers)) {
                throw new UnresolvableMediaSelection('One or more selected media folders are unavailable.');
            }

            $orderedFolders = [];

            foreach ($identifiers as $identifier) {
                $folder = $foldersByKey->get((string) $identifier);

                if (! $folder instanceof Folder) {
                    throw new UnresolvableMediaSelection('One or more selected media folders are unavailable.');
                }

                $orderedFolders[] = $folder;
            }

            return new EloquentCollection($orderedFolders);
        }

        $folders = [];

        foreach ($identifiers as $identifier) {
            $folder = $this->resolveFolder($identifier);

            if (! $folder) {
                throw new UnresolvableMediaSelection('One or more selected media folders are unavailable.');
            }

            $folders[] = $folder;
        }

        return new EloquentCollection($folders);
    }

    protected function applyQueryScope(Builder $query, ?Closure $scope, string $modelClass, string $type): Builder
    {
        if ($scope === null) {
            return $query;
        }

        $scopedQuery = $scope($query, $modelClass);

        if (! $scopedQuery instanceof Builder || ! $scopedQuery->getModel() instanceof $modelClass) {
            throw new InvalidMediaQueryScope("The {$type} query scope must return an Eloquent builder for {$modelClass}.");
        }

        return $scopedQuery;
    }

    /**
     * Normalize scalar identifiers and remove duplicates while preserving their order.
     *
     * @return array<int, int|string>
     */
    protected function normalizeIdentifiers(array $identifiers): array
    {
        $normalized = [];
        $seen = [];

        foreach ($identifiers as $identifier) {
            if (! is_int($identifier) && ! is_string($identifier)) {
                throw new UnresolvableMediaSelection('One or more selected media files are unavailable.');
            }

            $identifier = is_string($identifier) ? trim($identifier) : $identifier;

            if ($identifier === '') {
                throw new UnresolvableMediaSelection('One or more selected media files are unavailable.');
            }

            $key = (string) $identifier;

            if (array_key_exists($key, $seen)) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = $identifier;
        }

        return $normalized;
    }

    public function disk(string|Closure $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    public function getDisk(): string
    {
        return $this->evaluate($this->disk) ?? config('media-library.disk_name', 'media');
    }

    public function navigationGroup(string|Closure|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): string
    {
        return $this->evaluate($this->navigationGroup)
            ?? __('media-manager::media-manager.navigation.group');
    }

    public function navigationLabel(string|Closure|null $label): static
    {
        $this->navigationLabel = $label;

        return $this;
    }

    public function getNavigationLabel(): string
    {
        return $this->evaluate($this->navigationLabel)
            ?? __('media-manager::media-manager.navigation.label');
    }

    public function navigationIcon(string|Closure|\BackedEnum|null $icon): static
    {
        $this->navigationIcon = $icon;

        return $this;
    }

    public function getNavigationIcon(): string|\BackedEnum|null
    {
        return $this->evaluate($this->navigationIcon);
    }

    public function navigationSort(int|Closure|null $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function getNavigationSort(): ?int
    {
        return $this->evaluate($this->navigationSort);
    }

    public function shouldRegisterNavigation(bool|Closure $condition = true): static
    {
        $this->shouldRegisterNavigation = $condition;

        return $this;
    }

    public function getShouldRegisterNavigation(): bool
    {
        return (bool) $this->evaluate($this->shouldRegisterNavigation);
    }

    public function withVideoThumbnails(bool|Closure $condition = true): static
    {
        $this->withVideoThumbnails = $condition;

        return $this;
    }

    public function videoThumbnails(bool|Closure $condition = true): static
    {
        return $this->withVideoThumbnails($condition);
    }

    public function getWithVideoThumbnails(): bool
    {
        return (bool) $this->evaluate($this->withVideoThumbnails);
    }

    public function headerWidgets(array|Closure $widgets): static
    {
        $this->headerWidgets = $widgets;

        return $this;
    }

    public function getHeaderWidgets(): array
    {
        return $this->evaluate($this->headerWidgets);
    }

    public function footerWidgets(array|Closure $widgets): static
    {
        $this->footerWidgets = $widgets;

        return $this;
    }

    public function getFooterWidgets(): array
    {
        return $this->evaluate($this->footerWidgets);
    }

    public function header(View|Closure|null $header): static
    {
        $this->header = $header;

        return $this;
    }

    public function getHeader(): ?View
    {
        return $this->evaluate($this->header);
    }

    public function footer(View|Closure|null $footer): static
    {
        $this->footer = $footer;

        return $this;
    }

    public function getFooter(): ?View
    {
        return $this->evaluate($this->footer);
    }
}
