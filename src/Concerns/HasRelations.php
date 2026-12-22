<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Automatically synchronizes configured Eloquent relationships on create/update.
 *
 * The consuming model may define:
 *
 *     protected array $syncRelations = ['items', 'tags'];
 *     protected array $inputMap = ['item_data' => 'items'];
 *
 * A relationship omitted from the input is left untouched. An empty array clears
 * a configured HasMany or BelongsToMany relationship. A null or empty HasOne payload
 * is treated as no change.
 */
/**
 * @phpstan-require-extends Model
 */
trait HasRelations
{
    /**
     * Register relationship cleanup when the parent model is deleted.
     */
    protected static function bootHasRelations(): void
    {
        static::deleting(function (self $model): void {
            $model->deleteSyncedRelations();
        });
    }

    /**
     * Create a model and synchronize any relationship payloads in the same transaction.
     *
     * @param array<string, mixed> $attributes
     */
    public static function create(array $attributes = []): Model
    {
        $model = static::query()->getModel();

        return $model->getConnection()->transaction(function () use ($model, $attributes): Model {
            [$modelAttributes, $relationInputs] = $model->splitRelationInputs($attributes);

            $created = $model->newInstance($modelAttributes);
            $created->save();
            $created->syncRelationInputs($relationInputs);

            return $created;
        });
    }

    /**
     * Update a model and synchronize any relationship payloads in the same transaction.
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $options
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        return $this->getConnection()->transaction(function () use ($attributes, $options): bool {
            [$modelAttributes, $relationInputs] = $this->splitRelationInputs($attributes);

            $updated = parent::update($modelAttributes, $options);
            $this->syncRelationInputs($relationInputs);

            return $updated;
        });
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function splitRelationInputs(array $attributes): array
    {
        $mappedAttributes = $attributes;
        $inputMap = $this->relationInputMap();

        foreach ($inputMap as $input => $relation) {
            if (array_key_exists($input, $mappedAttributes)) {
                if (! array_key_exists($relation, $mappedAttributes)) {
                    $mappedAttributes[$relation] = $mappedAttributes[$input];
                }

                unset($mappedAttributes[$input]);
            }
        }

        $relationInputs = [];

        foreach ($this->relationsToSync() as $name) {
            $snakeName = Str::snake($name);

            if (array_key_exists($name, $mappedAttributes)) {
                $relationInputs[$name] = $mappedAttributes[$name];
                unset($mappedAttributes[$name]);
            } elseif (array_key_exists($snakeName, $mappedAttributes)) {
                $relationInputs[$name] = $mappedAttributes[$snakeName];
                unset($mappedAttributes[$snakeName]);
            }
        }

        return [$mappedAttributes, $relationInputs];
    }

    /**
     * @param array<string, mixed> $relationInputs
     */
    private function syncRelationInputs(array $relationInputs): void
    {
        foreach ($relationInputs as $name => $attributes) {
            if ($attributes === null) {
                $attributes = [];
            }

            if (! is_array($attributes)) {
                throw new InvalidArgumentException(sprintf(
                    'The payload for relationship [%s] must be an array or null.',
                    $name,
                ));
            }

            $relation = $this->{$name}();

            if ($relation instanceof HasMany) {
                $this->syncHasMany($relation, $attributes);
            } elseif ($relation instanceof HasOne) {
                $this->syncHasOne($relation, $attributes);
            } elseif ($relation instanceof BelongsToMany) {
                $this->syncBelongsToMany($name, $relation, $attributes);
            } else {
                throw new LogicException(sprintf(
                    'Relationship [%s] has unsupported type [%s].',
                    $name,
                    $relation::class,
                ));
            }
        }
    }

    /**
     * @param HasOne<Model, $this> $relation
     * @param array<string, mixed> $attributes
     */
    private function syncHasOne(HasOne $relation, array $attributes): void
    {
        if ($attributes === []) {
            return;
        }

        $related = $relation->first();

        if ($related === null) {
            $relation->create($attributes);

            return;
        }

        $related->fill($attributes);
        $related->save();
    }

    /**
     * @param HasMany<Model, $this> $relation
     * @param array<int|string, mixed> $items
     */
    private function syncHasMany(HasMany $relation, array $items): void
    {
        $relatedModel = $relation->getRelated();
        $keyName = $relatedModel->getKeyName();
        $existing = $relation->get()->keyBy(fn (Model $model): string => (string) $model->getKey());
        $retainedKeys = [];

        foreach (array_values($items) as $index => $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException('Each HasMany relationship item must be an array.');
            }

            // Preserve the original trait's ordered-list behavior.
            $item['position'] = $index + 1;
            $id = $item[$keyName] ?? null;
            unset($item[$keyName]);

            if ($id !== null) {
                $related = $existing->get((string) $id);

                if ($related === null) {
                    throw new InvalidArgumentException(sprintf(
                        'Related model [%s:%s] does not belong to this relationship.',
                        $relatedModel::class,
                        (string) $id,
                    ));
                }

                $related->fill($item);
                $related->save();
                $retainedKeys[] = (string) $id;

                continue;
            }

            $relation->create($item);
        }

        $existing->each(function (Model $related) use ($retainedKeys): void {
            if (! in_array((string) $related->getKey(), $retainedKeys, true)) {
                $related->delete();
            }
        });
    }

    /**
     * @param BelongsToMany<Model, $this> $relation
     * @param array<int|string, mixed> $items
     */
    private function syncBelongsToMany(string $name, BelongsToMany $relation, array $items): void
    {
        $relatedModel = $relation->getRelated();
        $keyName = $relatedModel->getKeyName();
        $ids = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                if (! array_key_exists($keyName, $item)) {
                    throw new InvalidArgumentException(sprintf(
                        'Each [%s] item must contain its related model key [%s].',
                        $name,
                        $keyName,
                    ));
                }

                $ids[] = $item[$keyName];
            } else {
                $ids[] = $item;
            }
        }

        $relation->sync($ids);
    }

    /**
     * Delete configured related records and detach many-to-many pivots.
     */
    private function deleteSyncedRelations(): void
    {
        foreach ($this->relationsToSync() as $name) {
            $relation = $this->{$name}();

            if ($relation instanceof HasMany || $relation instanceof HasOne) {
                $relation->delete();
            } elseif ($relation instanceof BelongsToMany) {
                $relation->detach();
            } else {
                throw new LogicException(sprintf(
                    'Relationship [%s] has unsupported type [%s].',
                    $name,
                    $relation::class,
                ));
            }
        }
    }

    /**
     * @return list<string>
     */
    private function relationsToSync(): array
    {
        $properties = get_object_vars($this);
        $relations = $properties['syncRelations'] ?? [];

        return is_array($relations) ? array_values($relations) : [];
    }

    /**
     * @return array<string, string>
     */
    private function relationInputMap(): array
    {
        $properties = get_object_vars($this);
        $inputMap = $properties['inputMap'] ?? [];

        return is_array($inputMap) ? $inputMap : [];
    }
}
