<?php

namespace Slimani\MediaManager\Infolists\Components;

use Filament\Infolists\Components\ImageEntry;
use Hugomyb\FilamentMediaAction\Actions\MediaAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Slimani\MediaManager\MediaManagerPlugin;

class MediaFileEntry extends ImageEntry
{
    protected string $view = 'media-manager::infolists.components.media-file-entry';

    protected string|\Closure|null $conversion = null;

    public function conversion(string|\Closure|null $name): static
    {
        $this->conversion = $name;

        return $this;
    }

    public function getConversion(): ?string
    {
        return $this->evaluate($this->conversion) ?? '';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->action(
            MediaAction::make('preview')
                ->slideOver()
                ->media(fn (array $arguments) => $arguments['url'] ?? null),
        );
    }

    public function getFileRecords(): Collection
    {
        $state = $this->getState();

        if (blank($state)) {
            return collect();
        }

        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');
        $fileModel = $plugin->getFileModel();
        $values = $state instanceof Collection ? $state->all() : (is_array($state) ? $state : [$state]);
        $ids = collect($values)
            ->map(function (mixed $value) use ($fileModel): int|string|null {
                if ($value instanceof Model) {
                    return $value instanceof $fileModel ? $value->getKey() : null;
                }

                return is_int($value) || is_string($value) ? $value : null;
            })
            ->filter(fn (mixed $identifier): bool => is_int($identifier) || (is_string($identifier) && $identifier !== ''))
            ->values()
            ->all();

        if (empty($ids)) {
            return collect();
        }

        return $plugin->resolveFiles($ids);
    }

    public function getFileRecord(): ?Model
    {
        return $this->getFileRecords()->first();
    }
}
