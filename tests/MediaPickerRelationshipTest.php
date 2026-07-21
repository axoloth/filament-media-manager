<?php

namespace Slimani\MediaManager\Tests;

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Tests\Components\TestMediaPickerRelationshipForm;
use Slimani\MediaManager\Tests\Models\User;

uses(TestCase::class);

beforeEach(function () {
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(null);
});

it('hydrates id from integer id', function () {
    $file = File::create(['name' => 'Avatar']);

    $user = User::create(['name' => 'Test User', 'avatar_id' => $file->id]);

    Livewire::actingAs($user)
        ->test(TestMediaPickerRelationshipForm::class, ['user' => $user])
        ->assertSet('data.avatar_id', fn ($state) => (int) $state === (int) $file->id);
});

it('dehydrates integer id', function () {
    $file = File::create(['name' => 'Avatar']);

    $user = User::create(['name' => 'Test User']);

    Livewire::actingAs($user)
        ->test(TestMediaPickerRelationshipForm::class, ['user' => $user])
        ->fillForm(['avatar_id' => $file->id])
        ->call('submit');

    expect($user->fresh()->avatar_id)->toBe($file->id);
});

it('handles multiple relationship mapping', function () {
    $file1 = File::create(['name' => 'Doc 1']);
    $file2 = File::create(['name' => 'Doc 2']);

    $user = User::create(['name' => 'Test User']);

    Livewire::actingAs($user)
        ->test(TestMediaPickerRelationshipForm::class, ['user' => $user])
        ->fillForm(['documents' => [$file1->id, $file2->id]])
        ->call('submit');

    expect($user->fresh()->documents)->toHaveCount(2);
    expect($user->fresh()->documents->pluck('id'))->toContain($file1->id, $file2->id);
});

it('refuses a single unresolved selection without changing the existing relationship', function () {
    $existing = File::create(['name' => 'Existing avatar']);
    $refused = File::create(['name' => 'Refused avatar']);
    $user = User::create(['name' => 'Test User', 'avatar_id' => $existing->id]);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(
        fn (string $modelClass, int|string $identifier) => (string) $identifier === (string) $existing->id
            ? $modelClass::query()->find($identifier)
            : null
    );

    Livewire::actingAs($user)
        ->test(TestMediaPickerRelationshipForm::class, ['user' => $user])
        ->fillForm(['avatar_id' => $refused->id])
        ->call('submit')
        ->assertNotified(__('media-manager::media-manager.messages.selection_unavailable'));

    expect($user->fresh()->avatar_id)->toBe($existing->id);
});

it('refuses a mixed multiple selection without changing existing pivot rows', function () {
    $existing = File::create(['name' => 'Existing document']);
    $allowed = File::create(['name' => 'Allowed document']);
    $refused = File::create(['name' => 'Refused document']);
    $user = User::create(['name' => 'Test User']);
    $user->documents()->attach($existing->id, ['collection' => 'documents', 'sort_order' => 0]);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(
        fn (string $modelClass, int|string $identifier) => in_array((string) $identifier, [(string) $existing->id, (string) $allowed->id], true)
            ? $modelClass::query()->find($identifier)
            : null
    );

    Livewire::actingAs($user)
        ->test(TestMediaPickerRelationshipForm::class, ['user' => $user])
        ->fillForm(['documents' => [$allowed->id, $refused->id]])
        ->call('submit')
        ->assertNotified(__('media-manager::media-manager.messages.selection_unavailable'));

    expect(DB::table('user_documents')->where('user_id', $user->id)->pluck('file_id')->all())
        ->toBe([$existing->id]);
});

it('persists validated multiple selection order in sort_order', function () {
    $first = File::create(['name' => 'First document']);
    $second = File::create(['name' => 'Second document']);
    $user = User::create(['name' => 'Test User']);

    Livewire::actingAs($user)
        ->test(TestMediaPickerRelationshipForm::class, ['user' => $user])
        ->fillForm(['documents' => [$second->id, $first->id]])
        ->call('submit');

    $rows = DB::table('user_documents')
        ->where('user_id', $user->id)
        ->orderBy('sort_order')
        ->get(['file_id', 'sort_order']);

    expect($rows->pluck('file_id')->all())->toBe([$second->id, $first->id])
        ->and($rows->pluck('sort_order')->all())->toBe([0, 1]);
});
