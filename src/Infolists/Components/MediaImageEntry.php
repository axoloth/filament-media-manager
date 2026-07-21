<?php

namespace Slimani\MediaManager\Infolists\Components;

use Filament\Infolists\Components\ImageEntry;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Slimani\MediaManager\MediaManagerPlugin;
use Slimani\MediaManager\Models\File;

class MediaImageEntry extends ImageEntry
{
    protected string|\Closure|null $conversion = null;

    public function conversion(string|\Closure|null $name): static
    {
        $this->conversion = $name;

        return $this;
    }

    public function getConversion(): ?string
    {
        return $this->evaluate($this->conversion) ?? 'thumb';
    }

    public function getImageUrl(mixed $state = null): ?string
    {
        if (blank($state)) {
            $state = $this->getState();
        }

        return $this->resolveFilesFromState($state)->first()?->getUrl($this->getConversion());
    }

    public function getState(): mixed
    {
        $state = parent::getState();
        $identifiers = $this->resolveFilesFromState($state)->modelKeys();

        return ($state instanceof Collection || is_array($state))
            ? $identifiers
            : ($identifiers[0] ?? null);
    }

    /**
     * Reduce every supported state value to an identifier before resolving it again.
     *
     * @return EloquentCollection<int, File>
     */
    protected function resolveFilesFromState(mixed $state): EloquentCollection
    {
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

        return $plugin->resolveFiles($ids);
    }
}
