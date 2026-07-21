<?php

namespace Slimani\MediaManager\Tests\Components;

use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Slimani\MediaManager\Infolists\Components\MediaFileEntry;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Storage::fake('public');
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(null)->scopeFileQueryUsing(null);
});

it('can render an image file thumbnail', function () {
    $file = File::create([
        'name' => 'test-image.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 1024,
        'extension' => 'jpg',
    ]);
    $file->addMediaFromString('fake')->toMediaCollection('default');

    $dummyLivewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $component = MediaFileEntry::make('file')
        ->container(Schema::make($dummyLivewire)->record($file))
        ->state($file->id);

    $html = Blade::render($component->toHtml());

    expect($html)
        ->toContain('test-image.jpg')
        ->toContain('<img');
});

it('can render a non-image file thumbnail', function () {
    $file = File::create([
        'name' => 'test-pdf.pdf',
        'mime_type' => 'application/pdf',
        'size' => 2048,
        'extension' => 'pdf',
    ]);
    $file->addMediaFromString('fake')->toMediaCollection('default');

    $dummyLivewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $component = MediaFileEntry::make('file')
        ->container(Schema::make($dummyLivewire)->record($file))
        ->state($file->id);

    $html = Blade::render($component->toHtml());

    expect($html)
        ->toContain('test-pdf.pdf')
        ->toContain('2')
        ->toContain('KB');
});

it('can render multiple files', function () {
    $file1 = File::create([
        'name' => 'image1.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 1024,
        'extension' => 'jpg',
    ]);
    $file1->addMediaFromString('fake')->toMediaCollection('default');

    $file2 = File::create([
        'name' => 'doc1.pdf',
        'mime_type' => 'application/pdf',
        'size' => 2048,
        'extension' => 'pdf',
    ]);
    $file2->addMediaFromString('fake')->toMediaCollection('default');

    $dummyLivewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $component = MediaFileEntry::make('files')
        ->container(Schema::make($dummyLivewire)->record($file1))
        ->state([$file1->id, $file2->id]);

    $html = Blade::render($component->toHtml());

    expect($html)
        ->toContain('image1.jpg')
        ->toContain('doc1.pdf')
        ->toContain('2')
        ->toContain('KB');
});

it('can handle File model in state', function () {
    $file = File::create([
        'name' => 'model-file.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 1024,
        'extension' => 'jpg',
    ]);
    $file->addMediaFromString('fake')->toMediaCollection('default');

    $dummyLivewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $component = MediaFileEntry::make('file')
        ->container(Schema::make($dummyLivewire)->record($file))
        ->state($file);

    $html = Blade::render($component->toHtml());

    expect($html)->toContain('model-file.jpg');
});

it('can handle Collection of File models in state', function () {
    $file1 = File::create([
        'name' => 'file1.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 1024,
        'extension' => 'jpg',
    ]);
    $file1->addMediaFromString('fake')->toMediaCollection('default');

    $file2 = File::create([
        'name' => 'file2.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 1024,
        'extension' => 'jpg',
    ]);
    $file2->addMediaFromString('fake')->toMediaCollection('default');

    $dummyLivewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $component = MediaFileEntry::make('files')
        ->container(Schema::make($dummyLivewire)->record($file1))
        ->state(collect([$file1, $file2]));

    $html = Blade::render($component->toHtml());

    expect($html)
        ->toContain('file1.jpg')
        ->toContain('file2.jpg');
});

it('revalidates model states and does not render a refused model', function () {
    $file = File::create(['name' => 'secret-file.jpg', 'mime_type' => 'image/jpeg', 'size' => 1024, 'extension' => 'jpg']);
    $file->addMediaFromString('fake')->toMediaCollection('default');
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(fn () => null);
    $dummyLivewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $component = MediaFileEntry::make('file')
        ->container(Schema::make($dummyLivewire)->record($file))
        ->state($file);

    expect(Blade::render($component->toHtml()))->not->toContain('secret-file.jpg');
});

it('renders only validated records from a partially refused collection', function () {
    $allowed = File::create(['name' => 'allowed-file.jpg', 'mime_type' => 'image/jpeg', 'size' => 1024, 'extension' => 'jpg']);
    $refused = File::create(['name' => 'refused-file.jpg', 'mime_type' => 'image/jpeg', 'size' => 1024, 'extension' => 'jpg']);
    $allowed->addMediaFromString('allowed')->toMediaCollection('default');
    $refused->addMediaFromString('refused')->toMediaCollection('default');
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin->resolveFileUsing(fn (string $modelClass, int|string $id) => (string) $id === (string) $allowed->id ? $modelClass::query()->find($id) : null);
    $dummyLivewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $component = MediaFileEntry::make('files')
        ->container(Schema::make($dummyLivewire)->record($allowed))
        ->state(collect([$allowed, $refused]));
    $html = Blade::render($component->toHtml());

    expect($html)->toContain('allowed-file.jpg')->not->toContain('refused-file.jpg');
});
