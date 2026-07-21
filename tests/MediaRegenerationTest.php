<?php

namespace Slimani\MediaManager\Tests;

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Slimani\MediaManager\Livewire\MediaBrowser;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Pages\MediaManager;

uses(TestCase::class);

beforeEach(function () {
    app()->instance('tests.original-console-kernel', Artisan::getFacadeRoot());

    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(null)->scopeFileQueryUsing(null);
});

afterEach(function () {
    Artisan::swap(app('tests.original-console-kernel'));
});

it('renders media manager page', function () {
    Livewire::test(MediaManager::class)
        ->assertStatus(200);
});

it('media browser dispatches selection sync event', function () {
    $file = File::create(['name' => 'Test File']);

    Livewire::test(MediaBrowser::class)
        ->set('selectedItems', ["file-{$file->id}"])
        ->assertDispatched('media-selection-synced', ids: [$file->id]);
});

it('media manager updates selection when event is received', function () {
    Livewire::test(MediaManager::class)
        ->dispatch('media-selection-synced', ids: [1, 2, 3])
        ->assertSet('selectedFileIds', [1, 2, 3]);
});

it('can call regenerate conversions action on media manager', function () {
    Livewire::test(MediaManager::class)
        ->set('selectedFileIds', [1])
        ->callAction('regenerate_conversions', [
            'conversions' => [],
            'only_missing' => true,
            'force' => false,
            'with_responsive_images' => false,
        ])
        ->assertNotified();
});

it('keeps historical global regeneration without a custom query scope', function () {
    $kernel = \Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')
        ->once()
        ->with('media-library:regenerate', \Mockery::on(fn (array $parameters): bool => ! array_key_exists('--ids', $parameters)))
        ->andReturn(0);
    Artisan::swap($kernel);

    Livewire::test(MediaManager::class)
        ->callAction('regenerate_conversions', [
            'conversions' => [],
            'only_missing' => true,
            'force' => false,
            'with_responsive_images' => false,
        ]);
});

it('passes only scoped identifiers when regenerating without a selection', function () {
    $allowed = File::create(['name' => 'Allowed']);
    File::create(['name' => 'Refused']);
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->scopeFileQueryUsing(fn ($query) => $query->whereKey($allowed->getKey()));
    $kernel = \Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')
        ->once()
        ->with('media-library:regenerate', \Mockery::on(
            fn (array $parameters): bool => ($parameters['--ids'] ?? null) === (string) $allowed->getKey()
        ))
        ->andReturn(0);
    Artisan::swap($kernel);

    Livewire::test(MediaManager::class)
        ->callAction('regenerate_conversions', [
            'conversions' => [],
            'only_missing' => true,
            'force' => false,
            'with_responsive_images' => false,
        ]);
});

it('does not run a global regeneration when a custom scope returns no identifiers', function () {
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->scopeFileQueryUsing(fn ($query) => $query->whereRaw('1 = 0'));
    $kernel = \Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->never();
    Artisan::swap($kernel);

    Livewire::test(MediaManager::class)
        ->callAction('regenerate_conversions', [
            'conversions' => [],
            'only_missing' => true,
            'force' => false,
            'with_responsive_images' => false,
        ]);
});
