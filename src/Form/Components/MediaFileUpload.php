<?php

namespace Slimani\MediaManager\Form\Components;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Slimani\MediaManager\Exceptions\UnresolvableMediaSelection;
use Slimani\MediaManager\MediaManagerPlugin;

class MediaFileUpload extends FileUpload
{
    protected string|Closure|null $collection = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->getUploadedFileUsing(static function (MediaFileUpload $component, $file): ?array {
            if (! $file) {
                return null;
            }

            /** @var MediaManagerPlugin $plugin */
            $plugin = filament('media-manager');
            $fileModel = $plugin->resolveFile($file);

            if (! $fileModel) {
                return null;
            }

            return [
                'name' => $fileModel->name,
                'size' => $fileModel->size,
                'type' => $fileModel->mime_type,
                'url' => $fileModel->getUrl(),
            ];
        });

        $this->saveUploadedFileUsing(static function (MediaFileUpload $component, TemporaryUploadedFile $file, ?Model $record): ?string {
            /** @var MediaManagerPlugin $plugin */
            $plugin = filament('media-manager');
            $fileModelClass = $plugin->getFileModel();
            $fileModel = $fileModelClass::create([
                'name' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'uploaded_by_user_id' => auth()->id(),
            ]);

            $media = $fileModel->addMediaFromString($file->get())
                ->usingFileName($file->getClientOriginalName())
                ->toMediaCollection('default');

            $fileModel->update([
                'name' => $media->file_name,
                'size' => $media->size,
                'mime_type' => $media->mime_type,
                'extension' => $media->extension,
                'width' => $media->getCustomProperty('width'),
                'height' => $media->getCustomProperty('height'),
            ]);

            return (string) $fileModel->getKey();
        });

        $this->hintAction(
            Action::make('browse')
                ->label(__('media-manager::media-manager.actions.browse_media'))
                ->icon('heroicon-m-folder')
                ->modalContent(fn (MediaFileUpload $component) => view(/** @var view-string */ 'media-manager::forms.components.media-browser-modal', [
                    'statePath' => $component->getStatePath(),
                ]))
                ->modalSubmitAction(false)
                ->modalCancelAction(false)
                ->extraModalWindowAttributes(['class' => 'media-browser-modal'])
        );

        $this->registerActions([
            Action::make('selectMedia')
                ->hidden()
                ->action(function (array $data, MediaFileUpload $component) {
                    /** @var MediaManagerPlugin $plugin */
                    $plugin = filament('media-manager');
                    try {
                        $file = $plugin->resolveFilesOrFail([$data['file']])->first();
                    } catch (UnresolvableMediaSelection) {
                        Notification::make()
                            ->danger()
                            ->title(__('media-manager::media-manager.messages.selection_unavailable'))
                            ->send();

                        return;
                    }

                    $component->state($file?->getKey());
                }),
        ]);
    }

    public function collection(string|Closure|null $collection): static
    {
        $this->collection = $collection;

        return $this;
    }

    public function getCollection(): ?string
    {
        return $this->evaluate($this->collection);
    }
}
