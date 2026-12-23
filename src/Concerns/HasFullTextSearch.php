<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Concerns;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Adds MySQL/MariaDB boolean full-text search to an Eloquent model.
 *
 * The model using this trait must define a non-empty `$searchable` property
 * containing the columns covered by a FULLTEXT index.
 *
 * @property list<string> $searchable
 */
trait HasFullTextSearch
{
    /**
     * Converts a search phrase into MySQL boolean full-text terms.
     *
     * Words with at least three bytes are required and receive a trailing
     * prefix wildcard. MySQL boolean operators supplied by the user are
     * removed before the terms are assembled.
     */
    protected function fullTextWildcards(string $term): string
    {
        $term = trim($term);

        if ($term === '') {
            return '';
        }

        $reservedSymbols = ['-', '+', '<', '>', '@', '(', ')', '~', '*', '"'];
        $term = str_replace($reservedSymbols, '', $term);
        $words = preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $key => $word) {
            if (strlen($word) >= 3) {
                $words[$key] = '+' . $word . '*';
            }
        }

        return implode(' ', $words);
    }

    /**
     * Scope a query to records matching a boolean full-text search.
     *
     * The model's `$searchable` columns must have a compatible FULLTEXT index.
     * The generated search expression is bound twice: once for the relevance
     * score and once for the WHERE condition.
     *
     * @throws InvalidArgumentException When the model has no searchable columns.
     */
    public function scopeSearch(Builder $builder, string $term): Builder
    {
        if (trim($term) === '') {
            return $builder;
        }

        $searchable = $this->searchable;

        if ($searchable === []) {
            throw new InvalidArgumentException(sprintf(
                'The [%s] model must define at least one searchable column.',
                static::class
            ));
        }

        $match = 'MATCH (' . implode(', ', $searchable) . ') AGAINST (? IN BOOLEAN MODE)';
        $searchTerm = $this->fullTextWildcards($term);
        $query = $builder->getQuery();

        $query
            ->selectRaw($match . ' AS fulltext_search_score', [$searchTerm])
            ->whereRaw($match, [$searchTerm])
            ->orderByDesc('fulltext_search_score');

        return $builder->setQuery($query);
    }
}
