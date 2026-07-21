<?php

namespace Slimani\MediaManager\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Slimani\MediaManager\Form\RichEditor\Nodes\MediaImageNode;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Tests\Components\TestMediaRichEditorForm;
use Slimani\MediaManager\Tests\Models\User;

uses(TestCase::class);

beforeEach(function () {
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(null)->scopeFileQueryUsing(null);
});

it('replaces a stored image source only with an authorized media URL', function () {
    $file = File::create(['name' => 'Allowed', 'mime_type' => 'image/jpeg']);
    $file->addMedia(UploadedFile::fake()->image('allowed.jpg', 20, 20))->toMediaCollection('default');
    $node = (object) ['attrs' => (object) ['id' => $file->getKey()]];

    $rendered = app(MediaImageNode::class)->renderHTML($node, ['src' => 'https://old.example/secret.jpg']);

    expect($rendered[1]['src'])->toBe($file->getUrl());
});

it('removes an old image source when the media is refused', function () {
    $file = File::create(['name' => 'Refused', 'mime_type' => 'image/jpeg']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(fn () => null);
    $node = (object) ['attrs' => (object) ['id' => $file->getKey()]];

    $rendered = app(MediaImageNode::class)->renderHTML($node, ['src' => 'https://old.example/secret.jpg']);

    expect($rendered[1])->not->toHaveKey('src');
});

it('does not insert a partial rich editor selection when one identifier is refused', function () {
    $allowed = File::create(['name' => 'Allowed', 'mime_type' => 'image/jpeg']);
    $refused = File::create(['name' => 'Refused', 'mime_type' => 'image/jpeg']);
    $allowed->addMedia(UploadedFile::fake()->image('allowed.jpg', 20, 20))->toMediaCollection('default');
    $refused->addMedia(UploadedFile::fake()->image('refused.jpg', 20, 20))->toMediaCollection('default');
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(
        fn (string $modelClass, int|string $identifier) => (string) $identifier === (string) $allowed->getKey()
            ? $modelClass::query()->find($identifier)
            : null
    );
    $user = User::create(['name' => 'Editor']);

    Livewire::actingAs($user)
        ->test(TestMediaRichEditorForm::class)
        ->callFormComponentAction('content', 'mediaLibrary', [
            'selected_ids' => "{$allowed->getKey()},{$refused->getKey()}",
            'current_folder_id' => null,
        ])
        ->assertNotDispatched('run-rich-editor-commands')
        ->assertNotified(__('media-manager::media-manager.messages.selection_unavailable'));
});

it('keeps default rich editor insertion behavior without callbacks', function () {
    $file = File::create(['name' => 'Allowed', 'mime_type' => 'image/jpeg']);
    $file->addMedia(UploadedFile::fake()->image('allowed.jpg', 20, 20))->toMediaCollection('default');
    $user = User::create(['name' => 'Editor']);

    Livewire::actingAs($user)
        ->test(TestMediaRichEditorForm::class)
        ->callFormComponentAction('content', 'mediaLibrary', [
            'selected_ids' => (string) $file->getKey(),
            'current_folder_id' => null,
        ])
        ->assertDispatched('run-rich-editor-commands');
});
