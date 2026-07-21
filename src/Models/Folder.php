<?php

namespace Slimani\MediaManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Slimani\MediaManager\MediaManagerPlugin;

/**
 * @property int|string $id
 * @property string $name
 * @property int|string|null $parent_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Folder extends Model
{
    protected $table = 'media_folders';

    protected $fillable = [
        'name',
        'parent_id',
    ];

    public function tags(): MorphToMany
    {
        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');

        return $this->morphToMany($plugin->getTagModel(), 'taggable', 'media_taggables');
    }

    public function parent(): BelongsTo
    {
        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');

        return $this->belongsTo($plugin->getFolderModel(), 'parent_id');
    }

    public function children(): HasMany
    {
        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');

        return $this->hasMany($plugin->getFolderModel(), 'parent_id');
    }

    public function files(): HasMany
    {
        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');

        return $this->hasMany($plugin->getFileModel(), 'folder_id');
    }

    /**
     * Fetch all child folder IDs beneath this folder using a high-performance Recursive CTE.
     * This executes a single raw SQL query to get infinite depth instead of N+1 PHP recursion.
     */
    public function getAllDescendantIds(): array
    {
        $folderTable = $this->getTable();
        $folderKey = $this->getKeyName();

        $query = "
            WITH RECURSIVE FolderHierarchy AS (
                SELECT {$folderKey} AS model_key, parent_id FROM {$folderTable} WHERE {$folderKey} = ?
                UNION ALL
                SELECT f.{$folderKey} AS model_key, f.parent_id FROM {$folderTable} f
                INNER JOIN FolderHierarchy fh ON fh.model_key = f.parent_id
            )
            SELECT model_key FROM FolderHierarchy WHERE model_key != ?
        ";

        $results = DB::select($query, [$this->getKey(), $this->getKey()]);

        return array_column($results, 'model_key');
    }

    /**
     * Get recursive statistics for this folder (total size and files count across all levels).
     */
    public function getRecursiveStats(): array
    {
        $folderTable = $this->getTable();
        $folderKey = $this->getKeyName();
        /** @var MediaManagerPlugin $plugin */
        $plugin = filament('media-manager');
        $fileTable = (new ($plugin->getFileModel()))->getTable();
        $fileKey = (new ($plugin->getFileModel()))->getKeyName();

        $query = "
            WITH RECURSIVE FolderHierarchy AS (
                SELECT {$folderKey} AS model_key FROM {$folderTable} WHERE {$folderKey} = ?
                UNION ALL
                SELECT f.{$folderKey} AS model_key FROM {$folderTable} f
                INNER JOIN FolderHierarchy fh ON fh.model_key = f.parent_id
            )
            SELECT 
                COUNT(DISTINCT {$fileTable}.{$fileKey}) as files_count,
                SUM({$fileTable}.size) as total_size,
                (SELECT COUNT(*) FROM FolderHierarchy WHERE model_key != ?) as folders_count
            FROM FolderHierarchy
            LEFT JOIN {$fileTable} ON {$fileTable}.folder_id = FolderHierarchy.model_key
        ";

        $result = DB::selectOne($query, [$this->getKey(), $this->getKey()]);

        return [
            'files_count' => (int) ($result->files_count ?? 0),
            'folders_count' => (int) ($result->folders_count ?? 0),
            'total_size' => (int) ($result->total_size ?? 0),
        ];
    }
}
