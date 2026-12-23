<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Query;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Builds distinct, alphabetically ordered autocomplete suggestions.
 *
 * This class reuses IndexInputsToQuery aliases and exact `params` constraints.
 * The request `name` identifies the column and `value` is matched as a
 * substring. Matching values are selected as the `entry` column, made distinct
 * and ordered alphabetically in ascending order.
 *
 * The request may contain:
 * - `name`: the external field name, optionally resolved through setAliases().
 * - `value`: the substring to search for; the string `"0"` is a valid value.
 * - `params`: optional exact-match constraints, restricted by withParams().
 *
 * The base builder is cloned before constraints are applied. If `name` or
 * `value` is missing or empty, the method returns the cloned builder with any
 * configured exact `params` constraints applied, without adding hint selection.
 */
class HintInputsToQuery extends IndexInputsToQuery
{
    /**
     * Configure the suggestion query for one field and search value.
     *
     * The field must be a simple or qualified SQL identifier. Its value is
     * validated before it is interpolated into the select and order clauses;
     * the search value remains a bound parameter.
     */
    private function configureQuery(Builder $query, string $field, string $value): Builder
    {
        if ($field === '' || $value === '') {
            return $query;
        }

        if (preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)*\z/', $field) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid hint field [%s].', $field));
        }

        $query->select($field . ' as entry');
        $query->distinct();
        $query->where($field, 'LIKE', '%' . $value . '%');
        $query->orderBy($field, 'asc');

        return $query;
    }

    /**
     * Apply hint inputs to a clone of the configured Eloquent builder.
     *
     * Configured exact `params` are applied first. When both `name` and
     * `value` are non-empty, the result selects distinct matching values as
     * `entry` and sorts them in ascending order.
     *
     * @param array<string, mixed> $request
     */
    public function apply(array $request): Builder
    {
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];
        $name = is_string($request['name'] ?? null) ? $request['name'] : '';
        $value = is_scalar($request['value'] ?? null) ? (string) $request['value'] : '';

        $query = $this->addParamsToQuery(clone $this->query, $params);
        $field = $name !== '' ? $this->field(Str::snake($name)) : '';

        return $this->configureQuery($query, $field, $value);
    }
}
