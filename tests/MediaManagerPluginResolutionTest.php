<?php

namespace Slimani\MediaManager\Tests;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use Slimani\MediaManager\Exceptions\InvalidFileModelClass;
use Slimani\MediaManager\Exceptions\InvalidFolderModelClass;
use Slimani\MediaManager\Exceptions\InvalidMediaBrowserClass;
use Slimani\MediaManager\Exceptions\InvalidMediaQueryScope;
use Slimani\MediaManager\Exceptions\InvalidResolvedFileModel;
use Slimani\MediaManager\Exceptions\InvalidResolvedFolderModel;
use Slimani\MediaManager\Exceptions\UnresolvableMediaSelection;
use Slimani\MediaManager\Livewire\MediaBrowser;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Models\Folder;
use Slimani\MediaManager\Pages\MediaManager;
use Slimani\MediaManager\Tests\Components\TestMediaFileUploadForm;
use Slimani\MediaManager\Tests\Components\TestMediaRichEditorForm;
use Slimani\MediaManager\Tests\Models\User;

uses(TestCase::class);

/**
 * Supplies a distinguishable valid MediaBrowser implementation for integration tests.
 */
class ConfiguredMediaBrowser extends MediaBrowser {}

class PanelAMediaBrowser extends MediaBrowser {}

class PanelBMediaBrowser extends MediaBrowser {}

/**
 * Verifies that configurable file models remain compatible with default resolution.
 */
class ConfiguredFile extends File {}

/**
 * Return the Media Manager plugin with its concrete type for static analysis.
 */
function mediaManagerResolutionPlugin(): MediaManagerPlugin
{
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');

    return $plugin;
}

beforeEach(function () {
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin
        ->mediaBrowser(MediaBrowser::class)
        ->fileModel(File::class)
        ->folderModel(Folder::class)
        ->resolveFileUsing(null)
        ->resolveFolderUsing(null)
        ->scopeFileQueryUsing(null)
        ->scopeFolderQueryUsing(null);
});

it('uses the default media browser class', function () {
    expect(mediaManagerResolutionPlugin()->getMediaBrowser())->toBe(MediaBrowser::class);
});

it('accepts a valid custom media browser class or closure', function () {
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');

    expect($plugin->mediaBrowser(ConfiguredMediaBrowser::class)->getMediaBrowser())
        ->toBe(ConfiguredMediaBrowser::class)
        ->and($plugin->mediaBrowser(fn (): string => ConfiguredMediaBrowser::class)->getMediaBrowser())
        ->toBe(ConfiguredMediaBrowser::class);
});

it('rejects an invalid media browser class', function () {
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');

    expect(fn () => $plugin->mediaBrowser(\stdClass::class)->getMediaBrowser())
        ->toThrow(InvalidMediaBrowserClass::class);
});

it('uses the configured browser on the page', function () {
    mediaManagerResolutionPlugin()->mediaBrowser(ConfiguredMediaBrowser::class);

    Livewire::test(MediaManager::class)
        ->assertSeeLivewire(ConfiguredMediaBrowser::class);
});

it('uses the configured browser in the picker', function () {
    mediaManagerResolutionPlugin()->mediaBrowser(ConfiguredMediaBrowser::class);
    $user = User::create(['name' => 'Test User']);

    Livewire::actingAs($user)
        ->test(TestMediaFileUploadForm::class)
        ->mountFormComponentAction('avatar_id', 'browse_media')
        ->assertSeeLivewire(ConfiguredMediaBrowser::class);
});

it('uses the configured browser in the rich editor', function () {
    mediaManagerResolutionPlugin()->mediaBrowser(ConfiguredMediaBrowser::class);
    $user = User::create(['name' => 'Test User']);

    Livewire::actingAs($user)
        ->test(TestMediaRichEditorForm::class)
        ->mountFormComponentAction('content', 'mediaLibrary')
        ->assertSeeLivewire(ConfiguredMediaBrowser::class);
});

it('keeps the global alias default while separate panels render their configured browsers', function () {
    $panelA = Panel::make('browser-a')
        ->id('browser-a')
        ->plugin(MediaManagerPlugin::make()->mediaBrowser(PanelAMediaBrowser::class));
    $panelB = Panel::make('browser-b')
        ->id('browser-b')
        ->plugin(MediaManagerPlugin::make()->mediaBrowser(PanelBMediaBrowser::class));
    Filament::registerPanel($panelA);
    Filament::registerPanel($panelB);

    Filament::setCurrentPanel($panelA);
    Livewire::test(MediaManager::class)->assertSeeLivewire(PanelAMediaBrowser::class);

    Filament::setCurrentPanel($panelB);
    Livewire::test(MediaManager::class)->assertSeeLivewire(PanelBMediaBrowser::class);

    expect(Livewire::new('media-browser'))->toBeInstanceOf(MediaBrowser::class)
        ->not->toBeInstanceOf(PanelAMediaBrowser::class)
        ->not->toBeInstanceOf(PanelBMediaBrowser::class);
});

it('resolves existing and missing files with the default query', function () {
    $file = File::create(['name' => 'Visible']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');

    expect($plugin->resolveFile($file->id)?->is($file))->toBeTrue()
        ->and($plugin->resolveFile(999999))->toBeNull();
});

it('allows and refuses files through a custom resolver', function () {
    $allowed = File::create(['name' => 'Allowed']);
    $refused = File::create(['name' => 'Refused']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(
        fn (string $modelClass, int|string $identifier) => (string) $identifier === (string) $allowed->id
            ? $modelClass::query()->find($identifier)
            : null
    );

    expect($plugin->resolveFile($allowed->id)?->is($allowed))->toBeTrue()
        ->and($plugin->resolveFile($refused->id))->toBeNull();
});

it('rejects a file resolver returning the wrong model', function () {
    $folder = Folder::create(['name' => 'Wrong type']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(fn () => $folder);

    expect(fn () => $plugin->resolveFile(1))->toThrow(InvalidResolvedFileModel::class);
});

it('strictly resolves files in order and removes duplicates', function () {
    $first = File::create(['name' => 'First']);
    $second = File::create(['name' => 'Second']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');

    expect($plugin->resolveFilesOrFail([$second->id, $first->id, (string) $second->id])->modelKeys())
        ->toBe([$second->id, $first->id]);
});

it('rejects an entire strict file selection without exposing the identifier', function () {
    $file = File::create(['name' => 'Existing']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $exception = null;

    try {
        $plugin->resolveFilesOrFail([$file->id, 'secret-refused-id']);
    } catch (UnresolvableMediaSelection $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(UnresolvableMediaSelection::class)
        ->and($exception?->getMessage())->not->toContain('secret-refused-id');
});

it('resolves folders by default and through allow or refuse callbacks', function () {
    $allowed = Folder::create(['name' => 'Allowed']);
    $refused = Folder::create(['name' => 'Refused']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');

    expect($plugin->resolveFolder($allowed->id)?->is($allowed))->toBeTrue();

    $plugin->resolveFolderUsing(
        fn (string $modelClass, int|string $identifier) => (string) $identifier === (string) $allowed->id
            ? $modelClass::query()->find($identifier)
            : null
    );

    expect($plugin->resolveFolder($allowed->id)?->is($allowed))->toBeTrue()
        ->and($plugin->resolveFolder($refused->id))->toBeNull();
});

it('rejects a folder resolver returning the wrong model', function () {
    $file = File::create(['name' => 'Wrong type']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFolderUsing(fn () => $file);

    expect(fn () => $plugin->resolveFolder(1))->toThrow(InvalidResolvedFolderModel::class);
});

it('keeps custom file models compatible with default resolution', function () {
    $file = ConfiguredFile::create(['name' => 'Custom']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->fileModel(ConfiguredFile::class);

    expect($plugin->resolveFile($file->id))->toBeInstanceOf(ConfiguredFile::class);
});

it('leaves file and folder queries unchanged without callbacks', function () {
    $plugin = mediaManagerResolutionPlugin();
    $fileQuery = File::query();
    $folderQuery = Folder::query();

    expect($plugin->scopeFileQuery($fileQuery))->toBe($fileQuery)
        ->and($plugin->scopeFolderQuery($folderQuery))->toBe($folderQuery)
        ->and($plugin->hasCustomFileQueryScope())->toBeFalse()
        ->and($plugin->hasCustomFolderQueryScope())->toBeFalse();
});

it('applies file and folder query scopes before execution', function () {
    $visibleFile = File::create(['name' => 'Visible file']);
    File::create(['name' => 'Hidden file']);
    $visibleFolder = Folder::create(['name' => 'Visible folder']);
    Folder::create(['name' => 'Hidden folder']);
    $receivedModels = [];
    $plugin = mediaManagerResolutionPlugin()
        ->scopeFileQueryUsing(function (Builder $query, string $modelClass) use ($visibleFile, &$receivedModels): Builder {
            $receivedModels[] = $modelClass;

            return $query->whereKey($visibleFile->getKey());
        })
        ->scopeFolderQueryUsing(function (Builder $query, string $modelClass) use ($visibleFolder, &$receivedModels): Builder {
            $receivedModels[] = $modelClass;

            return $query->whereKey($visibleFolder->getKey());
        });

    expect($plugin->scopeFileQuery(File::query())->pluck('name')->all())->toBe(['Visible file'])
        ->and($plugin->scopeFolderQuery(Folder::query())->pluck('name')->all())->toBe(['Visible folder'])
        ->and($receivedModels)->toBe([File::class, Folder::class]);
});

it('rejects an invalid query scope return type', function () {
    $plugin = mediaManagerResolutionPlugin()->scopeFileQueryUsing(fn (): Model => new File);

    expect(fn () => $plugin->scopeFileQuery(File::query()))
        ->toThrow(InvalidMediaQueryScope::class, 'file query scope');
});

it('validates configured file and folder model contracts', function () {
    $plugin = mediaManagerResolutionPlugin();

    expect(fn () => $plugin->fileModel(\stdClass::class)->getFileModel())
        ->toThrow(InvalidFileModelClass::class)
        ->and(fn () => $plugin->fileModel(File::class)->folderModel(\stdClass::class)->getFolderModel())
        ->toThrow(InvalidFolderModelClass::class);
});
