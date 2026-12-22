<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Concerns;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use InvalidArgumentException;
use LogicException;

/**
 * Adds next() and previous() scopes for navigating an ordered Eloquent query.
 *
 * The consuming model may define $siblingOrderToAttributeMap to map an ORDER BY
 * column to the corresponding model attribute, for example when ordering by a
 * computed or aliased column.
 */
trait HasSiblings
{
    /**
     * Return the next row in the ordering of the supplied query.
     */
    public function scopeNext(EloquentBuilder $query): EloquentBuilder
    {
        return $this->siblingQuery($query, true);
    }

    /**
     * Return the previous row in the ordering of the supplied query.
     */
    public function scopePrevious(EloquentBuilder $query): EloquentBuilder
    {
        return $this->siblingQuery($query, false);
    }

    private function siblingQuery(EloquentBuilder $query, bool $next): EloquentBuilder
    {
        $clone = clone $query;
        $base = $clone->getQuery();
        $orders = $base->orders ?? [];
        $terms = [];
        $orderBindings = $base->getRawBindings()['order'];

        foreach ($orders as $order) {
            if (isset($order['column'])) {
                $column = $this->normalizeSiblingColumn($order['column']);
                $direction = strtolower($order['direction'] ?? 'asc');

                if (! in_array($direction, ['asc', 'desc'], true)) {
                    throw new InvalidArgumentException('Unsupported ORDER BY direction.');
                }

                $terms[] = [
                    'type' => 'column',
                    'column' => $column,
                    'direction' => $direction,
                    'value' => $this->siblingAttributeValue($column),
                ];

                continue;
            }

            if (isset($order['sql'])) {
                $terms[] = $this->parseFieldOrder($order, $base, $orderBindings);
                continue;
            }

            throw new LogicException('The query contains an unsupported ORDER BY clause.');
        }

        // A unique final key makes navigation deterministic when visible sort
        // columns have equal values. Do not add it twice if already ordered.
        $key = $this->getQualifiedKeyName();
        $hasKeyOrder = false;
        $keyColumn = substr($key, strrpos($key, '.') + 1);

        foreach ($terms as $term) {
            if ($term['type'] === 'column' && substr($term['column'], strrpos($term['column'], '.') + 1) === $keyColumn) {
                $hasKeyOrder = true;
                break;
            }
        }

        if (! $hasKeyOrder) {
            $terms[] = [
                'type' => 'column',
                'column' => $key,
                'direction' => 'asc',
                'value' => $this->getKey(),
            ];
        }

        $base->reorder();

        $this->applySiblingWhere($base, $terms, $next);
        $this->applySiblingOrder($base, $terms, $next);
        $base->limit(1);

        return $clone;
    }

    /** @param array<int, array<string, mixed>> $terms */
    private function applySiblingWhere(QueryBuilder $query, array $terms, bool $next): void
    {
        $query->where(function (QueryBuilder $where) use ($terms, $next): void {
            $this->applySiblingWhereLevel($where, $terms, 0, $next);
        });
    }

    /** @param array<int, array<string, mixed>> $terms */
    private function applySiblingWhereLevel(
        QueryBuilder $query,
        array $terms,
        int $index,
        bool $next,
    ): void {
        $term = $terms[$index];
        $last = $index === array_key_last($terms);

        if ($term['type'] === 'field') {
            $values = $term['values'];
            $position = array_search((string) $term['value'], array_map('strval', $values), true);
            $isAfter = $next;

            if ($position === false) {
                $candidates = $isAfter ? $values : [];
            } else {
                $candidates = $isAfter
                    ? array_slice($values, $position + 1)
                    : array_slice($values, 0, $position);
            }

            if ($candidates !== []) {
                $query->whereIn($term['column'], $candidates);
            } else {
                $query->whereRaw('1 = 0');
            }

            if (! $last) {
                $query->orWhere(function (QueryBuilder $equal) use ($term, $terms, $index, $next, $position, $values): void {
                    if ($position === false) {
                        $equal->whereNotIn($term['column'], $values);
                    } else {
                        $equal->where($term['column'], '=', $term['value']);
                    }

                    $this->applySiblingWhereLevel($equal, $terms, $index + 1, $next);
                });
            }

            return;
        }

        $direction = $term['direction'];
        if (! $next) {
            $direction = $direction === 'asc' ? 'desc' : 'asc';
        }

        $column = $term['column'];
        $value = $term['value'];

        $query->where(function (QueryBuilder $comparison) use (
            $column,
            $direction,
            $value,
        ): void {
            if ($value === null) {
                // In SQL, NULL sorts first in ASC and last in DESC.
                if ($direction === 'asc') {
                    $comparison->whereNotNull($column);
                } else {
                    $comparison->whereRaw('1 = 0');
                }
            } else {
                $operator = $direction === 'asc' ? '>' : '<';
                $comparison->where($column, $operator, $value);

                if ($direction === 'desc') {
                    $comparison->orWhereNull($column);
                }
            }
        });

        if (! $last) {
            $query->orWhere(function (QueryBuilder $equal) use ($column, $value, $terms, $index, $next): void {
                if ($value === null) {
                    $equal->whereNull($column);
                } else {
                    $equal->where($column, '=', $value);
                }

                $this->applySiblingWhereLevel($equal, $terms, $index + 1, $next);
            });
        }
    }

    /** @param array<int, array<string, mixed>> $terms */
    private function applySiblingOrder(QueryBuilder $query, array $terms, bool $next): void
    {
        foreach ($terms as $term) {
            if ($term['type'] === 'field') {
                $values = $next ? $term['values'] : array_reverse($term['values']);
                $grammar = $query->getGrammar();
                $column = $grammar->wrap($term['column']);
                $placeholders = implode(', ', array_fill(0, count($values), '?'));
                $query->orderByRaw("FIELD({$column}, {$placeholders}) ASC", $values);
                continue;
            }

            $direction = $term['direction'];
            if (! $next) {
                $direction = $direction === 'asc' ? 'desc' : 'asc';
            }

            $query->orderBy($term['column'], $direction);
        }
    }

    /**
     * @param array<string, mixed> $order
     * @param array<int, mixed> $orderBindings
     * @return array{type: 'field', column: string, values: array<int, mixed>, value: mixed}
     */
    private function parseFieldOrder(array $order, QueryBuilder $query, array &$orderBindings): array
    {
        $sql = $order['sql'];
        if ($sql instanceof Expression) {
            $sql = $sql->getValue($query->getGrammar());
        }

        if (! is_string($sql) || ! preg_match('/^\s*FIELD\s*\(\s*([\w.`"]+)\s*,\s*(.*?)\s*\)\s*$/i', $sql, $matches)) {
            throw new LogicException('Only FIELD(column, ...) raw ordering is supported by HasSiblings.');
        }

        $column = $this->normalizeSiblingColumn($matches[1]);
        $valueSql = trim($matches[2]);
        $placeholderCount = substr_count($valueSql, '?');

        if ($placeholderCount > 0) {
            $values = array_splice($orderBindings, 0, $placeholderCount);
        } else {
            $values = str_getcsv($valueSql, ',', '"', '\\');
            $values = array_map(static function (string $value): string {
                $value = trim($value);
                if (strlen($value) >= 2 && (($value[0] === "'" && $value[-1] === "'") || ($value[0] === '"' && $value[-1] === '"'))) {
                    return stripcslashes(substr($value, 1, -1));
                }

                return $value;
            }, $values);
        }

        if ($values === []) {
            throw new InvalidArgumentException('FIELD() ordering must contain at least one value.');
        }

        return [
            'type' => 'field',
            'column' => $column,
            'values' => $values,
            'value' => $this->siblingAttributeValue($column),
        ];
    }

    private function normalizeSiblingColumn(mixed $column): string
    {
        if (! is_string($column)) {
            throw new InvalidArgumentException('HasSiblings requires column-based ORDER BY clauses.');
        }

        $column = str_replace(['`', '"'], '', $column);

        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*$/', $column)) {
            throw new InvalidArgumentException(sprintf('Unsupported sibling order column [%s].', $column));
        }

        return $column;
    }

    private function siblingAttributeValue(string $column): mixed
    {
        $properties = get_object_vars($this);
        $map = $properties['siblingOrderToAttributeMap'] ?? [];
        $map = is_array($map) ? $map : [];
        $attribute = $map[$column] ?? $column;

        if (str_contains($attribute, '.')) {
            $attribute = substr($attribute, strrpos($attribute, '.') + 1);
        }

        return $this->getAttribute($attribute);
    }
}
