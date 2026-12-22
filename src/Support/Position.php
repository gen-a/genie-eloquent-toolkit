<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Maintains contiguous, one-based positions for a model, optionally within groups.
 */
class Position
{
    /** @var list<string> */
    private array $groupNames = [];

    public function __construct(
        private readonly Model $model,
        private readonly string $name = 'position',
    ) {
        if ($name === '') {
            throw new InvalidArgumentException('The position column name cannot be empty.');
        }
    }

    public static function create(Model $model, string $name = 'position'): self
    {
        return new self($model, $name);
    }

    /** @param string|array<array-key, mixed> $name */
    public function groupBy(string|array $name): self
    {
        $names = is_array($name) ? array_values($name) : [$name];
        foreach ($names as $group) {
            if (! is_string($group) || $group === '') {
                throw new InvalidArgumentException('Group column names must be non-empty strings.');
            }
        }

        $this->groupNames = $names;

        return $this;
    }

    public function creating(): void
    {
        $this->transaction(function (): void {
            $attributes = $this->model->getAttributes();
            $groups = $this->groupValues($attributes);
            $maximum = $this->maximum($groups);
            $requested = $attributes[$this->name] ?? null;
            $position = $requested === null || (int) $requested < 1
                ? $maximum + 1
                : min((int) $requested, $maximum + 1);

            $this->shiftUpFrom($position, $groups);
            $this->model->setAttribute($this->name, $position);
        });
    }

    public function deleting(): void
    {
        $this->transaction(function (): void {
            $original = $this->model->getOriginal();
            $position = (int) ($original[$this->name] ?? 0);

            if ($position > 0) {
                $this->shiftDownAfter($position, $this->groupValues($original));
            }
        });
    }

    /**
     * Reinsert a soft-deleted model into its original position when restored.
     */
    public function restoring(): void
    {
        $this->transaction(function (): void {
            $attributes = $this->model->getAttributes();
            $groups = $this->groupValues($attributes);
            $maximum = $this->maximum($groups);
            $requested = $attributes[$this->name] ?? null;
            $position = $requested === null || (int) $requested < 1
                ? $maximum + 1
                : min((int) $requested, $maximum + 1);

            $this->shiftUpFrom($position, $groups);
            $this->model->setAttribute($this->name, $position);
        });
    }

    public function updating(): void
    {
        $this->transaction(function (): void {
            $original = $this->model->getOriginal();
            $current = $this->model->getAttributes();
            $from = (int) ($original[$this->name] ?? 0);
            $fromGroups = $this->groupValues($original);
            $toGroups = $this->groupValues($current);
            $sameGroup = $this->sameGroups($fromGroups, $toGroups);
            $positionChanged = $this->model->isDirty($this->name);
            $groupChanged = ! $sameGroup;

            if (! $positionChanged && ! $groupChanged) {
                return;
            }

            if ($from > 0) {
                $this->shiftDownAfter($from, $fromGroups);
            }

            $maximum = $this->maximum($toGroups, true);
            $requested = $positionChanged ? ($current[$this->name] ?? null) : $from;
            $to = $requested === null || (int) $requested < 1
                ? $maximum + 1
                : min((int) $requested, $maximum + 1);

            $this->shiftUpFrom($to, $toGroups, true);
            $this->model->setAttribute($this->name, $to);
        });
    }

    /** @param array<string, mixed> $groups */
    private function maximum(array $groups, bool $excludeCurrent = false): int
    {
        $query = $this->baseQuery($groups, $excludeCurrent);

        return (int) ($query->max($this->name) ?? 0);
    }

    /** @param array<string, mixed> $groups */
    private function shiftUpFrom(int $position, array $groups, bool $excludeCurrent = false): void
    {
        $this->baseQuery($groups, $excludeCurrent)->where($this->name, '>=', $position)->increment($this->name);
    }

    /** @param array<string, mixed> $groups */
    private function shiftDownAfter(int $position, array $groups): void
    {
        $this->baseQuery($groups)->where($this->name, '>', $position)->decrement($this->name);
    }

    /** @param array<string, mixed> $groups */
    private function baseQuery(array $groups, bool $excludeCurrent = false): Builder
    {
        $query = $this->model->newQuery();

        foreach ($groups as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, '=', $value);
        }

        if ($excludeCurrent && $this->model->exists) {
            $query->where($this->model->getQualifiedKeyName(), '<>', $this->model->getKey());
        }

        return $query;
    }

    /** @param array<string, mixed> $attributes
     *  @return array<string, mixed>
     */
    private function groupValues(array $attributes): array
    {
        $values = [];
        foreach ($this->groupNames as $name) {
            $values[$name] = $attributes[$name] ?? null;
        }

        return $values;
    }

    /** @param array<string, mixed> $left
     *  @param array<string, mixed> $right
     */
    private function sameGroups(array $left, array $right): bool
    {
        if (array_keys($left) !== array_keys($right)) {
            return false;
        }

        foreach ($left as $key => $value) {
            if ($value != $right[$key]) {
                return false;
            }
        }

        return true;
    }

    private function transaction(callable $callback): void
    {
        $this->model->getConnection()->transaction($callback);
    }
}
