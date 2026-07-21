<?php

namespace Slimani\MediaManager\Form\RichEditor;

use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\FileAttachmentProviders\Contracts\FileAttachmentProvider;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\HasFileAttachmentProvider;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\HasToolbarButtons;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Livewire;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Log;
use Slimani\MediaManager\Exceptions\UnresolvableMediaSelection;
use Slimani\MediaManager\Form\RichEditor\FileAttachmentProviders\MediaManagerFileAttachmentProvider;
use Slimani\MediaManager\Form\RichEditor\Nodes\MediaFileNode;
use Slimani\MediaManager\Form\RichEditor\Nodes\MediaImageNode;
use Slimani\MediaManager\MediaManagerPlugin;

class MediaManagerRichContentPlugin implements HasFileAttachmentProvider, HasToolbarButtons, RichContentPlugin
{
    protected array $acceptedFileTypes = [];

    public static function make(): static
    {
        return app(static::class);
    }

    public function acceptedFileTypes(array $types): static
    {
        $this->acceptedFileTypes = $types;

        return $this;
    }

    public function getAcceptedFileTypes(): array
    {
        return $this->acceptedFileTypes;
    }

    public function getFileAttachmentProvider(): ?FileAttachmentProvider
    {
        return MediaManagerFileAttachmentProvider::make();
    }

    public function getTipTapPhpExtensions(): array
    {
        return [
            app(MediaFileNode::class),
            app(MediaImageNode::class),
        ];
    }

    public function getTipTapJsExtensions(): array
    {
        return [];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('mediaLibrary')
                ->label(__('media-manager::media-manager.messages.library'))
                ->icon(Heroicon::Photo)
                ->action(),
        ];
    }

    public function getEditorActions(): array
    {
        return [
            Action::make('mediaLibrary')
                ->label(__('media-manager::media-manager.messages.library'))
                ->modalWidth(Width::SixExtraLarge)
                ->modalSubmitActionLabel(__('media-manager::media-manager.actions.insert'))
                ->schema(function (RichEditor $component, Action $action): array {
                    /** @var MediaManagerPlugin $plugin */
                    $plugin = filament('media-manager');
                    $pickerId = $component->getStatePath();
                    // Identify the correct state path inside the action modal
                    $actionIndex = $action->getNestingIndex() ?? array_key_last($action->getLivewire()->mountedActions);
                    $statePath = "mountedActions.{$actionIndex}.data.selected_ids";
                    $folderStatePath = "mountedActions.{$actionIndex}.data.current_folder_id";

                    $actionData = $action->getLivewire()->mountedActions[$actionIndex]['data'] ?? [];
                    $selectedIds = $actionData['selected_ids'] ?? '';
                    $currentFolderId = $actionData['current_folder_id'] ?? null;

                    $items = array_map(fn ($id) => "file-{$id}", array_filter(explode(',', $selectedIds)));

                    return [
                        Livewire::make($plugin->getMediaBrowser(), [
                            'isPicker' => true,
                            'pickerId' => $pickerId,
                            'statePath' => $statePath,
                            'multiple' => true,
                            'selectedItems' => $items,
                            'acceptedFileTypes' => $this->getAcceptedFileTypes(),
                            'currentFolderId' => (is_int($currentFolderId) || is_string($currentFolderId)) && $currentFolderId !== ''
                                ? $currentFolderId
                                : null,
                        ])->key("media-browser-{$pickerId}-{$actionIndex}"),
                        Hidden::make('selected_ids')
                            ->extraAttributes(fn ($component) => [
                                'x-on:sync-picker-ids.window' => "\$event.detail.statePath === '{$statePath}' ? \$wire.set('{$component->getStatePath()}', \$event.detail.ids) : null",
                            ]),
                        Hidden::make('current_folder_id')
                            ->extraAttributes(fn ($component) => [
                                'x-on:media-folder-changed.window' => "\$event.detail.statePath === '{$statePath}' ? \$wire.set('{$component->getStatePath()}', \$event.detail.folderId) : null",
                            ]),
                    ];
                })
                ->action(function (array $data, RichEditor $component, array $arguments): void {
                    $ids = array_filter(explode(',', $data['selected_ids'] ?? ''));

                    if (empty($ids)) {
                        return;
                    }

                    /** @var MediaManagerPlugin $plugin */
                    $plugin = filament('media-manager');
                    try {
                        $files = $plugin->resolveFilesOrFail($ids);
                    } catch (UnresolvableMediaSelection) {
                        Notification::make()
                            ->danger()
                            ->title(__('media-manager::media-manager.messages.selection_unavailable'))
                            ->send();

                        return;
                    }
                    $commands = [];

                    $acceptedTypes = $this->getAcceptedFileTypes();

                    foreach ($files as $file) {
                        // Validate if the file is accepted if we have restrictions
                        if (! empty($acceptedTypes)) {
                            $isAccepted = false;
                            foreach ($acceptedTypes as $type) {
                                $typePattern = str_replace(['/', '*'], ["\/", '.*'], $type);
                                if (preg_match("/^{$typePattern}$/i", $file->mime_type)) {
                                    $isAccepted = true;
                                    break;
                                }
                            }

                            if (! $isAccepted) {
                                Notification::make()
                                    ->danger()
                                    ->title(__('media-manager::media-manager.messages.selection_unavailable'))
                                    ->send();

                                return;
                            }
                        }

                        Log::info('Media Manager Rich Editor Inserting File', [
                            'id' => $file->getKey(),
                            'mime_type' => $file->mime_type,
                        ]);

                        $isImage = str($file->mime_type)->startsWith('image/');

                        if ($isImage) {
                            $url = $file->getUrl();

                            if (! $url) {
                                Notification::make()
                                    ->danger()
                                    ->title(__('media-manager::media-manager.messages.selection_unavailable'))
                                    ->send();

                                return;
                            }

                            $commands[] = EditorCommand::make(
                                'insertContent',
                                arguments: [
                                    [
                                        'type' => 'image',
                                        'attrs' => [
                                            'src' => $url,
                                            'alt' => $file->alt_text ?? $file->name,
                                            'title' => $file->caption ?? $file->name,
                                            'id' => $file->getKey(),
                                        ],
                                    ],
                                ],
                            );
                        } else {

                            $commands[] = EditorCommand::make(
                                'insertContent',
                                arguments: [
                                    [
                                        'type' => 'mediaFile',
                                        'attrs' => [
                                            'id' => $file->getKey(),
                                            'name' => $file->name,
                                            'extension' => $file->extension,
                                            'size' => $file->size,
                                        ],
                                    ],
                                ],
                            );
                        }
                    }

                    $component->runCommands($commands, $arguments['editorSelection'] ?? null);
                }),
        ];
    }

    public function getEnabledToolbarButtons(): array
    {
        return ['mediaLibrary'];
    }

    public function getDisabledToolbarButtons(): array
    {
        return [];
    }
}
