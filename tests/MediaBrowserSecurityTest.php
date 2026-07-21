<?php

namespace Slimani\MediaManager\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Slimani\MediaManager\Livewire\MediaBrowser;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Models\Folder;

uses(TestCase::class);

/**
 * Return the Media Manager plugin with its concrete type for static analysis.
 */
function mediaBrowserSecurityPlugin(): MediaManagerPlugin
{
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');

    return $plugin;
}

beforeEach(function () {
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin
        ->resolveFileUsing(null)
        ->resolveFolderUsing(null)
        ->scopeFileQueryUsing(null)
        ->scopeFolderQueryUsing(null);
});

it('limits displayed files and folders with query scopes while preserving eager data', function () {
    $visibleFile = File::create(['name' => 'Visible file']);
    File::create(['name' => 'Refused file']);
    $visibleFolder = Folder::create(['name' => 'Visible folder']);
    $visibleChild = Folder::create(['name' => 'Visible child', 'parent_id' => $visibleFolder->id]);
    $visibleChildFile = File::create(['name' => 'Visible child file', 'folder_id' => $visibleFolder->id]);
    Folder::create(['name' => 'Refused folder']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin
        ->scopeFileQueryUsing(fn ($query) => $query->whereKey([$visibleFile->id, $visibleChildFile->id]))
        ->scopeFolderQueryUsing(fn ($query) => $query->whereKey([$visibleFolder->id, $visibleChild->id]));

    $component = Livewire::test(MediaBrowser::class)
        ->assertSee('Visible file')
        ->assertSee('Visible folder')
        ->assertDontSee('Refused file')
        ->assertDontSee('Refused folder');

    $folder = $component->instance()->getFoldersProperty()->first();
    $file = $component->instance()->getMediaFilesProperty()->first();

    expect($folder->children_count)->toBe(1)
        ->and($folder->files_count)->toBe(1)
        ->and($folder->relationLoaded('tags'))->toBeTrue()
        ->and($file->relationLoaded('tags'))->toBeTrue();
});

it('refuses file selection and details when the file resolver denies access', function () {
    $file = File::create(['name' => 'Refused file']);
    mediaBrowserSecurityPlugin()->resolveFileUsing(fn () => null);

    Livewire::test(MediaBrowser::class, ['isPicker' => true])
        ->call('selectFile', $file->id)
        ->assertSet('selectedItems', [])
        ->set('selectedItems', ["file-{$file->id}"])
        ->assertSet('selectedItemsData', []);
});

it('refuses a current folder supplied by Livewire or the query state', function () {
    $folder = Folder::create(['name' => 'Refused folder']);
    File::create(['name' => 'Hidden child', 'folder_id' => $folder->id]);
    mediaBrowserSecurityPlugin()->resolveFolderUsing(fn () => null);

    Livewire::test(MediaBrowser::class, ['currentFolderId' => $folder->id])
        ->assertSet('currentFolderId', $folder->id)
        ->assertSet('currentFolder', null)
        ->assertDontSee('Hidden child');
});

it('does not delete a file refused by the resolver', function () {
    $file = File::create(['name' => 'Refused file']);
    mediaBrowserSecurityPlugin()->resolveFileUsing(fn () => null);

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["file-{$file->id}"])
        ->call('deleteSelectedItems');

    $this->assertDatabaseHas('media_files', ['id' => $file->id]);
});

it('does not partially delete a mixed selection containing a refused file', function () {
    $allowed = File::create(['name' => 'Allowed']);
    $refused = File::create(['name' => 'Refused']);
    mediaBrowserSecurityPlugin()->resolveFileUsing(
        fn (string $modelClass, int|string $identifier) => (string) $identifier === (string) $allowed->id
            ? $modelClass::query()->find($identifier)
            : null
    );

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["file-{$allowed->id}", "file-{$refused->id}"])
        ->call('deleteSelectedItems');

    $this->assertDatabaseHas('media_files', ['id' => $allowed->id]);
    $this->assertDatabaseHas('media_files', ['id' => $refused->id]);
});

it('does not recursively delete a folder tree containing a refused descendant', function () {
    $root = Folder::create(['name' => 'Root']);
    $child = Folder::create(['name' => 'Refused child', 'parent_id' => $root->id]);
    $file = File::create(['name' => 'Child file', 'folder_id' => $child->id]);
    mediaBrowserSecurityPlugin()->resolveFolderUsing(
        fn (string $modelClass, int|string $identifier) => (string) $identifier === (string) $root->id
            ? $modelClass::query()->find($identifier)
            : null
    );

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["folder-{$root->id}"])
        ->call('deleteSelectedItems');

    $this->assertDatabaseHas('media_folders', ['id' => $root->id]);
    $this->assertDatabaseHas('media_folders', ['id' => $child->id]);
    $this->assertDatabaseHas('media_files', ['id' => $file->id]);
});

it('does not remove physical files before the complete folder graph is validated', function () {
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    $root = Folder::create(['name' => 'Root']);
    $child = Folder::create(['name' => 'Child', 'parent_id' => $root->id]);
    $allowed = File::create(['name' => 'Allowed', 'folder_id' => $root->id]);
    $refused = File::create(['name' => 'Refused', 'folder_id' => $child->id]);
    $allowed->addMediaFromString('allowed')->usingFileName('allowed.txt')->toMediaCollection('default');
    $refused->addMediaFromString('refused')->usingFileName('refused.txt')->toMediaCollection('default');
    $pathsBefore = Storage::disk('public')->allFiles();
    mediaBrowserSecurityPlugin()->resolveFileUsing(
        fn (string $modelClass, int|string $identifier) => (string) $identifier === (string) $allowed->id
            ? $modelClass::query()->find($identifier)
            : null
    );

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["folder-{$root->id}"])
        ->call('deleteSelectedItems')
        ->assertNotified(__('media-manager::media-manager.messages.selection_unavailable'));

    expect(Storage::disk('public')->allFiles())->toBe($pathsBefore);
    $this->assertDatabaseHas('media_folders', ['id' => $root->id]);
    $this->assertDatabaseHas('media_folders', ['id' => $child->id]);
    $this->assertDatabaseHas('media_files', ['id' => $allowed->id]);
    $this->assertDatabaseHas('media_files', ['id' => $refused->id]);
});

it('deletes a fully validated recursive graph from the database and storage', function () {
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    $root = Folder::create(['name' => 'Root']);
    $child = Folder::create(['name' => 'Child', 'parent_id' => $root->id]);
    $file = File::create(['name' => 'Child file', 'folder_id' => $child->id]);
    $file->addMediaFromString('content')->usingFileName('child.txt')->toMediaCollection('default');

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["folder-{$root->id}"])
        ->call('deleteSelectedItems');

    $this->assertDatabaseMissing('media_folders', ['id' => $root->id]);
    $this->assertDatabaseMissing('media_folders', ['id' => $child->id]);
    $this->assertDatabaseMissing('media_files', ['id' => $file->id]);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('does not move any selected file when one file is refused', function () {
    $target = Folder::create(['name' => 'Target']);
    $allowed = File::create(['name' => 'Allowed']);
    $refused = File::create(['name' => 'Refused']);
    mediaBrowserSecurityPlugin()->resolveFileUsing(
        fn (string $modelClass, int|string $identifier) => (string) $identifier === (string) $allowed->id
            ? $modelClass::query()->find($identifier)
            : null
    );

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["file-{$allowed->id}", "file-{$refused->id}"])
        ->call('moveSelectedItems', $target->id);

    expect($allowed->fresh()->folder_id)->toBeNull()
        ->and($refused->fresh()->folder_id)->toBeNull();
});

it('does not move any selected file to a refused target folder', function () {
    $target = Folder::create(['name' => 'Refused target']);
    $first = File::create(['name' => 'First']);
    $second = File::create(['name' => 'Second']);
    mediaBrowserSecurityPlugin()->resolveFolderUsing(fn () => null);

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["file-{$first->id}", "file-{$second->id}"])
        ->call('moveSelectedItems', $target->id);

    expect($first->fresh()->folder_id)->toBeNull()
        ->and($second->fresh()->folder_id)->toBeNull();
});

it('rejects an entire move when a folder targets itself', function () {
    $folder = Folder::create(['name' => 'Folder']);
    $file = File::create(['name' => 'Other selected file']);

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["folder-{$folder->id}", "file-{$file->id}"])
        ->call('moveSelectedItems', $folder->id)
        ->assertNotified(__('media-manager::media-manager.messages.invalid_move'));

    expect($folder->fresh()->parent_id)->toBeNull()
        ->and($file->fresh()->folder_id)->toBeNull();
});

it('rejects an entire move when a folder targets its descendant', function () {
    $folder = Folder::create(['name' => 'Folder']);
    $child = Folder::create(['name' => 'Child', 'parent_id' => $folder->id]);
    $file = File::create(['name' => 'Other selected file']);

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["folder-{$folder->id}", "file-{$file->id}"])
        ->call('moveSelectedItems', $child->id)
        ->assertNotified(__('media-manager::media-manager.messages.invalid_move'));

    expect($folder->fresh()->parent_id)->toBeNull()
        ->and($file->fresh()->folder_id)->toBeNull();
});

it('refuses folder creation under an unavailable parent', function () {
    $parent = Folder::create(['name' => 'Refused parent']);
    mediaBrowserSecurityPlugin()->resolveFolderUsing(fn () => null);

    Livewire::test(MediaBrowser::class, ['currentFolderId' => $parent->id])
        ->callAction('createFolder', ['name' => 'Must not exist']);

    $this->assertDatabaseMissing('media_folders', ['name' => 'Must not exist']);
});

it('refuses upload into an unavailable folder', function () {
    $parent = Folder::create(['name' => 'Refused parent']);
    mediaBrowserSecurityPlugin()->resolveFolderUsing(fn () => null);
    Storage::fake(filament('media-manager')->getDisk());

    Livewire::test(MediaBrowser::class, ['currentFolderId' => $parent->id])
        ->callAction('upload', [
            'files' => [UploadedFile::fake()->image('refused.jpg')],
        ]);

    $this->assertDatabaseMissing('media_files', ['name' => 'refused']);
});
