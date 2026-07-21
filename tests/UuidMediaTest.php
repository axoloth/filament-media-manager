<?php

namespace Slimani\MediaManager\Tests;

use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use Slimani\MediaManager\Infolists\Components\MediaFileEntry;
use Slimani\MediaManager\Livewire\MediaBrowser;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;
use Slimani\MediaManager\Models\Folder;
use Slimani\MediaManager\Tests\Components\TestMediaPickerRelationshipForm;
use Slimani\MediaManager\Tests\Models\User;

uses(TestCase::class);

class UuidFile extends File
{
    protected $table = 'uuid_media_files';

    protected $fillable = [
        'id',
        'uploaded_by_user_id',
        'folder_id',
        'name',
        'caption',
        'alt_text',
        'size',
        'extension',
        'mime_type',
        'width',
        'height',
    ];

    public $incrementing = false;

    protected $keyType = 'string';
}

class UuidFolder extends Folder
{
    protected $table = 'uuid_media_folders';

    protected $fillable = ['id', 'name', 'parent_id'];

    public $incrementing = false;

    protected $keyType = 'string';
}

class UuidUser extends User
{
    public function avatar(): BelongsTo
    {
        return $this->belongsTo(UuidFile::class, 'avatar_id');
    }
}

beforeEach(function () {
    SchemaFacade::create('uuid_media_folders', function ($table) {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->uuid('parent_id')->nullable();
        $table->timestamps();
    });
    SchemaFacade::create('uuid_media_files', function ($table) {
        $table->uuid('id')->primary();
        $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
        $table->uuid('folder_id')->nullable();
        $table->string('name');
        $table->string('caption')->nullable();
        $table->string('alt_text')->nullable();
        $table->unsignedBigInteger('size')->nullable();
        $table->string('extension')->nullable();
        $table->string('mime_type')->nullable();
        $table->unsignedInteger('width')->nullable();
        $table->unsignedInteger('height')->nullable();
        $table->timestamps();
    });
    Storage::fake('public');
    config()->set('media-library.disk_name', 'public');
    /** @var MediaManagerPlugin $plugin */
    $plugin = filament('media-manager');
    $plugin
        ->fileModel(UuidFile::class)
        ->folderModel(UuidFolder::class)
        ->resolveFileUsing(null)
        ->resolveFolderUsing(null)
        ->scopeFileQueryUsing(null)
        ->scopeFolderQueryUsing(null);
});

it('supports UUID display navigation selection breadcrumbs and movement', function () {
    $root = UuidFolder::create(['id' => 'e8c92eaa-aea8-4a8f-87cf-2d58d901aa01', 'name' => 'UUID root']);
    $child = UuidFolder::create(['id' => 'e8c92eaa-aea8-4a8f-87cf-2d58d901aa02', 'name' => 'UUID child', 'parent_id' => $root->getKey()]);
    $file = UuidFile::create(['id' => 'f6c1c18a-2395-4684-bcaa-af28b577aa01', 'name' => 'UUID file']);

    $component = Livewire::test(MediaBrowser::class)
        ->assertSee('UUID root')
        ->assertSee('UUID file')
        ->call('setCurrentFolder', $root->getKey())
        ->assertSet('currentFolderId', $root->getKey())
        ->assertSet('breadcrumbs.0.id', $root->getKey())
        ->call('toggleSelection', $file->getKey())
        ->assertSet('selectedItems', ["file-{$file->getKey()}"])
        ->call('moveSelectedItems', $child->getKey());

    expect($file->fresh()->folder_id)->toBe($child->getKey())
        ->and($component->instance()->breadcrumbs[0]['id'])->toBe($root->getKey());
});

it('supports UUID picker selection and relationship persistence', function () {
    $file = UuidFile::create(['id' => 'f6c1c18a-2395-4684-bcaa-af28b577aa02', 'name' => 'UUID picker', 'mime_type' => 'image/jpeg']);
    $file->addMedia(UploadedFile::fake()->image('uuid.jpg', 20, 20))->toMediaCollection('default');

    Livewire::test(MediaBrowser::class, ['isPicker' => true, 'pickerId' => 'uuid-picker'])
        ->set('selectedItems', ["file-{$file->getKey()}"])
        ->call('selectSelectedItems')
        ->assertDispatched('media-picker-selected');

    $user = UuidUser::create(['name' => 'UUID user']);
    Livewire::actingAs($user)
        ->test(TestMediaPickerRelationshipForm::class, ['user' => $user])
        ->fillForm(['avatar_id' => $file->getKey()])
        ->call('submit');

    expect((string) $user->fresh()->avatar_id)->toBe($file->getKey());
});

it('resolves UUID identifiers in Infolists', function () {
    $file = UuidFile::create([
        'id' => 'f6c1c18a-2395-4684-bcaa-af28b577aa03',
        'name' => 'UUID infolist.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 1024,
        'extension' => 'jpg',
    ]);
    $file->addMedia(UploadedFile::fake()->image('uuid-infolist.jpg', 20, 20))->toMediaCollection('default');
    $dummyLivewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $component = MediaFileEntry::make('file')
        ->container(Schema::make($dummyLivewire)->record($file))
        ->state($file->getKey());

    expect(Blade::render($component->toHtml()))->toContain('UUID infolist.jpg');
});
