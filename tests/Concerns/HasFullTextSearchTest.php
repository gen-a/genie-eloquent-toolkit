<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Concerns;

use Genie\EloquentToolkit\Tests\Fixtures\FullTextSearchRecord;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;

class HasFullTextSearchTest extends TestCase
{
    public function test_it_returns_the_eloquent_builder(): void
    {
        $builder = FullTextSearchRecord::query()->search('watercolor');

        self::assertInstanceOf(Builder::class, $builder);
    }

    public function test_it_builds_match_expression_for_all_searchable_columns(): void
    {
        $builder = FullTextSearchRecord::query()->search('watercolor');
        $sql = strtolower($builder->toSql());

        self::assertStringContainsString(
            'match (title, description) against (? in boolean mode) as fulltext_search_score',
            $sql
        );
        self::assertStringContainsString(
            'where match (title, description) against (? in boolean mode)',
            $sql
        );
    }

    public function test_it_binds_the_search_term_for_score_and_where(): void
    {
        $builder = FullTextSearchRecord::query()->search('watercolor landscape');

        self::assertSame(['+watercolor* +landscape*', '+watercolor* +landscape*'], $builder->getBindings());
    }

    public function test_it_orders_results_by_relevance_descending(): void
    {
        $sql = strtolower(FullTextSearchRecord::query()->search('watercolor')->toSql());

        self::assertStringContainsString('order by `fulltext_search_score` desc', $sql);
    }

    public function test_it_does_not_modify_query_for_an_empty_term(): void
    {
        $builder = FullTextSearchRecord::query();
        $originalSql = $builder->toSql();
        $originalBindings = $builder->getBindings();

        $result = $builder->search('   ');

        self::assertSame($builder, $result);
        self::assertSame($originalSql, $builder->toSql());
        self::assertSame($originalBindings, $builder->getBindings());
    }

    public function test_it_converts_long_and_short_words_to_boolean_terms(): void
    {
        $model = new FullTextSearchRecord();

        self::assertSame('+art* of +water*', $model->convertSearchTerm('art of water'));
    }

    public function test_it_removes_mysql_boolean_operators_from_user_input(): void
    {
        $model = new FullTextSearchRecord();

        self::assertSame(
            '+watercolor* +landscape* +test*',
            $model->convertSearchTerm('+watercolor -landscape (test)')
        );
    }

    public function test_it_removes_user_supplied_wildcard_and_phrase_operators(): void
    {
        $model = new FullTextSearchRecord();

        self::assertSame(
            '+water* +color* +landscape*',
            $model->convertSearchTerm('water* "color landscape"')
        );
    }

    public function test_it_normalizes_repeated_whitespace(): void
    {
        $model = new FullTextSearchRecord();

        self::assertSame('+watercolor* +landscape*', $model->convertSearchTerm("  watercolor\t\nlandscape  "));
    }
}
