<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Concerns;

use Genie\EloquentToolkit\Support\Position;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps a model's position contiguous, optionally within one or more group columns.
 *
 * The consuming model may define `protected string|array $positionGroup`.
 * The position column defaults to `position`.
 *
 * @phpstan-require-extends Model
 */
trait HasPosition
{
    protected static function bootHasPosition(): void
    {
        static::creating(function (self $model): void {
            $model->positionManager()->creating();
        });

        static::updating(function (self $model): void {
            $model->positionManager()->updating();
        });

        static::deleting(function (self $model): void {
            $model->positionManager()->deleting();
        });

        static::registerModelEvent('restoring', function (self $model): void {
            $model->positionManager()->restoring();
        });
    }

    private function positionManager(): Position
    {
        $properties = get_object_vars($this);
        $groups = $properties['positionGroup'] ?? [];

        $position = Position::create($this);

        if (is_string($groups) && $groups !== '') {
            return $position->groupBy($groups);
        }

        if (is_array($groups) && $groups !== []) {
            return $position->groupBy($groups);
        }

        return $position;
    }
}
