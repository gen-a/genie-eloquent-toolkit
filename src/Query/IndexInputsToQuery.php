<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Query;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Applies validated index request inputs to an Eloquent query builder.
 *
 * The model configures the fields available for searching, filtering,
 * ordering and exact parameter matching. Aliases are optional and are only
 * needed when an external input name differs from its SQL column name or
 * when a qualified column name is required.
 *
 * Supported request keys are:
 * - `search`: substring searched across all fields configured with searchIn().
 * - `filters`: field/value pairs matched with LIKE; fields must be configured
 *   with filterBy().
 * - `params`: field/value pairs matched with equality; fields must be
 *   configured with withParams().
 * - `order`: comma-separated `field-asc` or `field-desc` clauses; fields must
 *   be configured with orderBy().
 * - `per_page` and `page`: positive numeric values used for pagination.
 * - `keys`: an array of keys or a dot-separated string of keys used in whereIn().
 *
 * Only configured fields are applied. Unknown request keys and unconfigured
 * fields are ignored. The supplied Eloquent builder is cloned by apply(), so
 * the original builder is not modified.
 *
 * @phpstan-consistent-constructor
 */
class IndexInputsToQuery
{
    /**
     * @var array<string, mixed>
     */
    protected static array $defaultInputs = [
        'search' => '',
        'filters' => [],
        'order' => '',
        'per_page' => 0,
        'page' => 0,
        'params' => [],
        'keys' => [],
    ];

    /** @var list<string> */
    protected array $searchFields = [];

    /** @var list<string> */
    protected array $filterFields = [];

    /** @var array<string, string> */
    protected array $aliases = [];

    /** @var list<string> */
    protected array $orderFields = [];

    /** @var list<string> */
    protected array $paramFields = [];

    protected Builder $query;

    protected string $primaryKey = 'id';

    /**
     * Create an input query adapter for an existing Eloquent query.
     *
     * The builder is retained as the base query and cloned when apply() is
     * called. Any constraints already present on it are therefore preserved.
     */
    public function __construct(Builder $query)
    {
        $this->query = $query;
    }

    /**
     * Set the column used by the `keys` request input.
     *
     * @param non-empty-string $value
     */
    public function primaryKey(string $value): static
    {
        $this->primaryKey = $value;

        return $this;
    }

    /**
     * Configure fields accepted from the `params` input as exact comparisons.
     *
     * For example, `['status']` allows `['params' => ['status' => 'published']]`
     * and produces a `WHERE status = ?` condition.
     *
     * @param list<string> $value
     */
    public function withParams(array $value): static
    {
        $this->paramFields = $value;

        return $this;
    }

    /**
     * Configure fields accepted from the `filters` input as partial matches.
     *
     * Each accepted value is wrapped in `%...%` and compared with `LIKE`.
     *
     * @param list<string> $value
     */
    public function filterBy(array $value): static
    {
        $this->filterFields = $value;

        return $this;
    }

    /**
     * Configure fields searched by the `search` input.
     *
     * The configured fields are combined with OR inside a nested WHERE clause.
     *
     * @param list<string> $value
     */
    public function searchIn(array $value): static
    {
        $this->searchFields = $value;

        return $this;
    }

    /**
     * Configure fields accepted from the `order` input.
     *
     * The request format is a comma-separated list such as
     * `name-asc,created_at-desc`. Invalid clauses and unconfigured fields are
     * ignored.
     *
     * @param list<string> $value
     */
    public function orderBy(array $value): static
    {
        $this->orderFields = $value;

        return $this;
    }

    /**
     * Configure external field names and their corresponding SQL columns.
     *
     * Aliases are optional. A field that has the same name in the request and
     * in the query does not need an alias. Use aliases for renamed inputs or
     * qualified columns, for example `['artist' => 'artworks.artist_id']`.
     *
     * @param array<string, string> $value
     */
    public function setAliases(array $value): static
    {
        $this->aliases = $value;

        return $this;
    }

    /**
     * Apply request inputs to a clone of the configured Eloquent builder.
     *
     * Processing order is exact params, global search, partial filters,
     * ordering, pagination, and finally primary-key restriction. Only fields
     * explicitly enabled through the configuration methods are applied.
     *
     * @param array<string, mixed> $request
     */
    public function apply(array $request): Builder
    {
        $data = $this->handleRequest($request);

        $query = $this->addParamsToQuery(clone $this->query, $data['params']);
        $query = $this->addSearchToQuery($query, $data['search']);
        $query = $this->addFiltersToQuery(
            $query,
            array_intersect_key($data['filters'], array_flip($this->filterFields))
        );
        $query = $this->addOrderByToQuery($query, $data['order']);
        $query = $this->addLimitToQuery($query, $data['per_page'], $data['page']);

        return $this->addKeysQuery($query, $data['keys']);
    }

    /**
     * @param array<string, mixed> $request
     * @return array{search: mixed, filters: array<string, mixed>, order: mixed, per_page: mixed, page: mixed, params: array<string, mixed>, keys: mixed}
     */
    /**
     * Merge request data with defaults and normalize collection inputs.
     *
     * Unknown top-level keys are discarded. Non-array `filters` and `params`
     * values are normalized to empty arrays.
     *
     * @param array<string, mixed> $request
     * @return array{search: mixed, filters: array<string, mixed>, order: mixed, per_page: mixed, page: mixed, params: array<string, mixed>, keys: mixed}
     */
    protected function handleRequest(array $request): array
    {
        $data = array_intersect_key(
            array_merge(self::$defaultInputs, $request),
            self::$defaultInputs
        );

        $data['filters'] = is_array($data['filters']) ? $data['filters'] : [];
        $data['params'] = is_array($data['params']) ? $data['params'] : [];

        return $data;
    }

    /** Resolve a configured external field name to its SQL column. */
    protected function field(string $name): string
    {
        return $this->aliases[$name] ?? $name;
    }

    /** Apply the optional `keys` restriction using the configured primary key. */
    protected function addKeysQuery(Builder $query, mixed $keys): Builder
    {
        if (!is_array($keys) && !is_string($keys)) {
            return $query;
        }

        $keys = is_array($keys) ? array_values($keys) : explode('.', $keys);

        if ($keys !== []) {
            $query->whereIn($this->primaryKey, $keys);
        }

        return $query;
    }

    /** Apply valid, explicitly allowed order clauses. */
    protected function addOrderByToQuery(Builder $query, mixed $orderBy): Builder
    {
        if (!is_string($orderBy) || $orderBy === '') {
            return $query;
        }

        foreach (explode(',', $orderBy) as $sort) {
            if (preg_match('/\A([a-zA-Z_][a-zA-Z0-9_.]*)-(asc|desc)\z/i', trim($sort), $matches) !== 1) {
                continue;
            }

            $sortField = Str::snake($matches[1]);

            if (in_array($sortField, $this->orderFields, true)) {
                $query->orderBy($this->field($sortField), strtolower($matches[2]));
            }
        }

        return $query;
    }

    /** Apply pagination when both page and page size are positive numbers. */
    protected function addLimitToQuery(Builder $query, mixed $perPage, mixed $page): Builder
    {
        if (!is_numeric($perPage) || !is_numeric($page)) {
            return $query;
        }

        $perPage = (int) $perPage;
        $page = (int) $page;

        if ($perPage > 0 && $page > 0) {
            $query->skip(($page - 1) * $perPage)->take($perPage);
        }

        return $query;
    }

    /** Apply a substring search across configured fields using OR conditions. */
    protected function addSearchToQuery(Builder $query, mixed $search): Builder
    {
        if (!is_string($search) || $search === '' || $this->searchFields === []) {
            return $query;
        }

        $like = '%' . rawurldecode($search) . '%';

        return $query->where(function (Builder $nested) use ($like): void {
            foreach ($this->searchFields as $field) {
                $nested->orWhere($this->field($field), 'LIKE', $like);
            }
        });
    }

    /** Apply exact-match constraints for configured `params` fields. */
    protected function addParamsToQuery(Builder $query, mixed $params): Builder
    {
        if (!is_array($params) || $params === []) {
            return $query;
        }

        foreach ($params as $key => $value) {
            $fieldName = Str::snake((string) $key);

            if (in_array($fieldName, $this->paramFields, true)) {
                $query->where($this->field($fieldName), '=', $value);
            }
        }

        return $query;
    }

    /** Apply partial-match constraints for configured `filters` fields. */
    protected function addFiltersToQuery(Builder $query, mixed $filters): Builder
    {
        if (!is_array($filters) || $filters === []) {
            return $query;
        }

        foreach ($filters as $key => $value) {
            $fieldName = Str::snake((string) $key);

            if (!in_array($fieldName, $this->filterFields, true) || !is_scalar($value)) {
                continue;
            }

            $query->where($this->field($fieldName), 'LIKE', '%' . rawurldecode((string) $value) . '%');
        }

        return $query;
    }

    /** Create a new adapter instance using late static binding. */
    public static function query(Builder $query): static
    {
        return new static($query);
    }
}
