<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Query;

use Genie\EloquentToolkit\Concerns\HasComplexQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SelectionQuery
{
    use HasComplexQuery;

    /** @var array<string, mixed> */
    protected array $inputs = [];

    /** @var array<string, mixed> */
    protected array $config = [];

    public function __construct(string $query, array $config)
    {
        $this->config = $config;
        $this->inputs = $this->parseInput($query, $config['inputs'] ?? []);
    }

    /**
     * INPUT MUTATORS
     */
    /**
     * @return array<int, string>
     */
    protected function getCommaSeparatedInputValue(string $source): array
    {
        return explode(',', $source);
    }

    /**
     * @return array<int, int>
     */
    protected function getIntCommaSeparatedInputValue(string $source): array
    {
        return array_map('intval', explode(',', $source));
    }

    /**
     * @return array{min: int, max: string|null}
     */
    protected function getIntRangeInputValue(string $source): array
    {
        $values = explode('-', $source, 2);

        return [
            'min' => (int) $values[0],
            'max' => $values[1] ?? null,
        ];
    }

    protected function getStringInputValue(string $source): string
    {
        return $source;
    }

    protected function getIntInputValue(string $source): int
    {
        return (int) $source;
    }

    /**
     * @return array{operator: string, value: int}
     */
    protected function getIntComparisonInputValue(string $source): array
    {
        if (preg_match('/\A(>=|<=|>|<|=)?([0-9]+)\z/', trim($source), $matches) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                'Invalid integer comparison value [%s].',
                $source
            ));
        }

        return [
            'operator' => $matches[1] !== '' ? $matches[1] : '=',
            'value' => (int) $matches[2],
        ];
    }

    /**
     * @param array<string, string> $config
     * @return array<string, mixed>
     */
    private function parseInput(string $query, array $config): array
    {
        if ($query === '') {
            return [];
        }

        return array_reduce(explode(';', $query), function (array $result, string $current) use ($config): array {
            $parts = explode(':', $current, 2);

            if (count($parts) !== 2) {
                return $result;
            }

            [$key, $value] = $parts;

            if (array_key_exists($key, $config)) {
                $mutator = $config[$key];
                $result[$key] = $this->{$mutator}($value);
            }

            return $result;
        }, []);
    }

    /**
     * Build the complete selection query.
     */
    public function getQuery(): ?Builder
    {
        return $this->buildAttributesQuery($this->buildRelatedGroupsQuery());
    }

    /**
     * Build restrictions based on model attributes.
     */
    private function buildAttributesQuery(?Builder $builder): ?Builder
    {
        $builderByAttributes = $this->config['builders']['byAttributes'] ?? [];

        return array_reduce(
            $builderByAttributes,
            function (?Builder $result, array $current): ?Builder {
                $src = $current['arguments'];
                $inputToFieldMap = $src['inputToFieldMap'];

                if (count(array_intersect(array_keys($inputToFieldMap), array_keys($this->inputs))) === 0) {
                    return $result;
                }

                $builder = $this->builderByAttributes(
                    $src['table'],
                    $src['theKey'],
                    $inputToFieldMap,
                    $result,
                    $this->inputs
                );

                if (!empty($src['joins'])) {
                    foreach ($src['joins'] as $join) {
                        $builder->leftJoin(...$join);
                    }
                }

                return $builder;
            },
            $builder
        );
    }

    /**
     * Build and intersect all active related groups.
     *
     * Each group is evaluated in its own key domain. Its adapters are applied
     * only after all active filters in that group have been combined.
     */
    private function buildRelatedGroupsQuery(): ?Builder
    {
        $groups = $this->config['builders']['related'] ?? [];
        $activeGroups = [];
        $usedAliases = [];

        foreach ($groups as $groupName => $group) {
            $alias = $this->getRelatedGroupAlias((string) $groupName);

            if (isset($usedAliases[$alias])) {
                throw new \InvalidArgumentException(sprintf(
                    'Duplicate related SQL alias [%s].',
                    $alias
                ));
            }

            $usedAliases[$alias] = true;

            $groupBuilder = $this->buildRelatedGroup($group);

            if ($groupBuilder !== null) {
                $activeGroups[$alias] = $groupBuilder;
            }
        }

        if (count($activeGroups) === 0) {
            return null;
        }

        // A single group does not need an additional subquery.
        if (count($activeGroups) === 1) {
            return reset($activeGroups);
        }

        $baseAlias = array_key_first($activeGroups);

        $builder = DB::query()
            ->fromSub($activeGroups[$baseAlias], $baseAlias)
            ->select($baseAlias . '.___key');

        foreach ($activeGroups as $alias => $groupBuilder) {
            if ($alias === $baseAlias) {
                continue;
            }

            $builder->joinSub($groupBuilder, $alias, function ($join) use ($alias, $baseAlias): void {
                $join->on(
                    $baseAlias . '.___key',
                    '=',
                    $alias . '.___key'
                );
            });
        }

        return $builder->distinct();
    }

    /**
     * Build restrictions based on counts of related records.
     */
    private function buildRelatedCountQuery(Builder $builder): Builder
    {
        $relatedCount = $this->config['builders']['relatedCount'] ?? [];

        foreach ($relatedCount as $input => $definition) {
            $inputValue = $this->getInputValue((string) $input, null);

            if ($inputValue === null) {
                continue;
            }

            $builder = $this->buildRelatedCountFilter(
                $definition['table'],
                $definition['countKey'],
                $builder,
                $inputValue
            );

            foreach ($definition['adapters'] ?? [] as $adapter) {
                $builder = $this->applySubSelectAdapter(
                    $builder,
                    $adapter['table'],
                    $adapter['sourceKey'],
                    $adapter['targetKey']
                );
            }
        }

        return $builder;
    }

    /**
     * Build one related group, applying adapters after all active filters.
     *
     * @param array<string, mixed> $group
     */
    private function buildRelatedGroup(array $group): ?Builder
    {
        $builder = null;

        foreach ($group['filters'] ?? [] as $input => $filter) {
            $inputValue = $this->getInputValue((string) $input, []);

            if (count($inputValue) === 0) {
                continue;
            }

            $builder = $this->buildRelatedFilter(
                $filter['table'],
                $filter['resultKey'],
                $filter['filterKey'],
                $builder,
                $inputValue
            );
        }

        if ($builder === null) {
            return null;
        }

        foreach ($group['adapters'] ?? [] as $adapter) {
            $builder = $this->applySubSelectAdapter(
                $builder,
                $adapter['table'],
                $adapter['sourceKey'],
                $adapter['targetKey']
            );
        }

        return $builder;
    }

    private function getRelatedGroupAlias(string $groupName): string
    {
        if ($groupName === '' || preg_match('/\A[a-zA-Z0-9_]+\z/', $groupName) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                'Invalid related group name [%s]. Group names may contain only letters, numbers and underscores.',
                $groupName
            ));
        }

        return '___' . $groupName;
    }

    public function merge(Builder $builder, string $builderKey = 'id'): Builder
    {
        $query = $this->getQuery();

        if ($query === null) {
            $query = $builder->cloneWithout([])->select(["$builderKey as ___key"]);
        }

        $query = $this->buildRelatedCountQuery($query);

        return $this->joinToSubSelect($query, $builder, '___key', $builderKey);
    }

    protected function getInputValue(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->inputs) ? $this->inputs[$key] : $default;
    }

    /**
     * @param array<string, string> $inputToFieldMap
     * @param array<string, mixed> $values
     */
    protected function builderByAttributes(
        string $table,
        string $theKey,
        array $inputToFieldMap,
        ?Builder $builder = null,
        array $values = []
    ): ?Builder {
        if (count(array_intersect(array_keys($values), array_keys($inputToFieldMap))) > 0) {
            $where = [];

            foreach ($inputToFieldMap as $input => $field) {
                if (array_key_exists($input, $values)) {
                    $where = array_merge($where, $this->where($field, $values[$input]));
                }
            }

            if (count($where) > 0) {
                return $this->createRestrictionBuilder($builder, $table, $theKey)->where($where);
            }
        }

        return $builder;
    }

    protected function buildRelatedFilter(
        string $table,
        string $resultKey,
        string $filterKey,
        ?Builder $builder = null,
        array $value = []
    ): ?Builder {
        if (empty($value)) {
            return $builder;
        }

        return $this->createRestrictionBuilder($builder, $table, $resultKey)
            ->distinct()
            ->whereIn($filterKey, $value);
    }

    /**
     * Build a restriction based on the count of related records.
     *
     * @param array{operator: string, value: int} $condition
     */
    protected function buildRelatedCountFilter(
        string $table,
        string $countKey,
        Builder $builder,
        array $condition
    ): Builder {
        $operator = $condition['operator'];

        if (!in_array($operator, ['=', '>', '>=', '<', '<='], true)) {
            throw new \InvalidArgumentException(sprintf(
                'Unsupported related count operator [%s].',
                $operator
            ));
        }

        return $this->joinToSubSelect($builder, DB::table($table), '___key', $countKey, 'left')
            ->select(['___sub.*', DB::raw("count($table.$countKey) as ___count")])
            ->groupBy('___key')
            ->having('___count', $operator, $condition['value']);
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: mixed}>
     */
    private function where(string $field, mixed $value): array
    {
        if (is_scalar($value)) {
            return [[$field, '=', $value]];
        }

        return $this->whereRange($field, is_array($value) ? $value : []);
    }

    /**
     * @param array<string, mixed> $source
     * @return array<int, array{0: string, 1: string, 2: float}>
     */
    private function whereRange(string $field, array $source = []): array
    {
        $result = [];

        if (array_key_exists('min', $source) && array_key_exists('max', $source)) {
            $max = (float) $source['max'];
            $min = (float) $source['min'];

            if ($max > $min) {
                $result[] = [$field, '<=', $max];
                $result[] = [$field, '>=', $min];
            }

            if ($max === $min && $min !== 0.0) {
                $result[] = [$field, '=', $min];
            }
        }

        return $result;
    }
}
