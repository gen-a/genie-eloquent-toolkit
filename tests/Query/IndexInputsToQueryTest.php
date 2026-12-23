<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Query;

use Genie\EloquentToolkit\Query\IndexInputsToQuery;
use Genie\EloquentToolkit\Tests\Fixtures\InputQueryRecord;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class IndexInputsToQueryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('input_query_records');
        Schema::create('input_query_records', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('description');
            $table->string('status');
            $table->unsignedInteger('category_id');
        });

        InputQueryRecord::query()->insert([
            ['name' => 'Blue vase', 'description' => 'Ceramic vessel', 'status' => 'published', 'category_id' => 1],
            ['name' => 'Blue bowl', 'description' => 'Porcelain vessel', 'status' => 'draft', 'category_id' => 1],
            ['name' => 'Red vase', 'description' => 'Glass vessel', 'status' => 'published', 'category_id' => 2],
            ['name' => 'Green plate', 'description' => 'Ceramic dish', 'status' => 'archived', 'category_id' => 2],
            ['name' => 'Amber cup', 'description' => 'Glass cup', 'status' => 'published', 'category_id' => 3],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('input_query_records');

        parent::tearDown();
    }

    public function test_it_returns_an_eloquent_builder_without_mutating_the_original_query(): void
    {
        $original = InputQueryRecord::query()->where('status', 'published');

        $result = IndexInputsToQuery::query($original)->apply([]);

        self::assertNotSame($original, $result);
        self::assertSame(3, $result->count());
        self::assertSame(3, $original->count());
    }

    public function test_it_searches_configured_fields_with_or_conditions(): void
    {
        $result = IndexInputsToQuery::query(InputQueryRecord::query())
            ->searchIn(['name', 'description'])
            ->apply(['search' => 'vessel']);

        self::assertSame([1, 2, 3], $result->orderBy('id')->pluck('id')->all());
    }

    public function test_it_applies_only_configured_partial_match_filters(): void
    {
        $result = IndexInputsToQuery::query(InputQueryRecord::query())
            ->filterBy(['name'])
            ->apply(['filters' => ['name' => 'vase', 'status' => 'published']]);

        self::assertSame([1, 3], $result->orderBy('id')->pluck('id')->all());
    }

    public function test_it_applies_only_configured_exact_params_and_resolves_aliases(): void
    {
        $result = IndexInputsToQuery::query(InputQueryRecord::query())
            ->withParams(['category'])
            ->setAliases(['category' => 'category_id'])
            ->apply(['params' => ['category' => 2, 'status' => 'published']]);

        self::assertSame([3, 4], $result->orderBy('id')->pluck('id')->all());
    }

    public function test_it_orders_only_configured_fields_and_supports_multiple_directions(): void
    {
        $result = IndexInputsToQuery::query(InputQueryRecord::query())
            ->orderBy(['name', 'id'])
            ->apply(['order' => 'name-desc,id-asc']);

        self::assertSame([3, 4, 1, 2, 5], $result->pluck('id')->all());
    }

    public function test_it_ignores_malformed_or_unconfigured_order_fields(): void
    {
        $result = IndexInputsToQuery::query(InputQueryRecord::query())
            ->orderBy(['name'])
            ->apply(['order' => 'status-desc,name-desc;name-asc'])->orderBy('id');

        self::assertSame([1, 2, 3, 4, 5], $result->pluck('id')->all());
    }

    public function test_it_applies_pagination_using_one_based_page_numbers(): void
    {
        $result = IndexInputsToQuery::query(InputQueryRecord::query())
            ->orderBy(['id'])
            ->apply(['per_page' => '2', 'page' => '2', 'order' => 'id-asc']);

        self::assertSame([3, 4], $result->pluck('id')->all());
    }

    public function test_it_filters_by_keys_from_a_dot_separated_string(): void
    {
        $result = IndexInputsToQuery::query(InputQueryRecord::query())
            ->apply(['keys' => '1.3.5']);

        self::assertSame([1, 3, 5], $result->orderBy('id')->pluck('id')->all());
    }

    public function test_it_supports_a_custom_primary_key_column(): void
    {
        $result = IndexInputsToQuery::query(InputQueryRecord::query())
            ->primaryKey('category_id')
            ->apply(['keys' => [2]]);

        self::assertSame([3, 4], $result->orderBy('id')->pluck('id')->all());
    }

    public function test_it_builds_expected_sql_for_aliases_search_filters_order_and_pagination(): void
    {
        $query = IndexInputsToQuery::query(InputQueryRecord::query())
            ->setAliases(['category' => 'category_id'])
            ->searchIn(['name'])
            ->filterBy(['status'])
            ->withParams(['category'])
            ->orderBy(['name'])
            ->apply([
                'params' => ['category' => 2],
                'search' => 'vase',
                'filters' => ['status' => 'pub'],
                'order' => 'name-desc',
                'per_page' => 5,
                'page' => 2,
            ]);

        $sql = strtolower($query->toSql());

        self::assertStringContainsString('`category_id` = ?', $sql);
        self::assertStringContainsString('`name` like ?', $sql);
        self::assertStringContainsString('`status` like ?', $sql);
        self::assertStringContainsString('order by `name` desc', $sql);
        self::assertSame([2, '%vase%', '%pub%'], $query->getBindings());
        self::assertSame(5, $query->getQuery()->limit);
        self::assertSame(5, $query->getQuery()->offset);
    }

    public function test_it_uses_bindings_for_search_filter_and_exact_params(): void
    {
        $query = IndexInputsToQuery::query(InputQueryRecord::query())
            ->searchIn(['name'])
            ->filterBy(['status'])
            ->withParams(['category'])
            ->setAliases(['category' => 'category_id'])
            ->apply([
                'search' => 'Blue',
                'filters' => ['status' => 'pub'],
                'params' => ['category' => 1],
            ]);

        self::assertSame([1, '%Blue%', '%pub%'], $query->getBindings());
    }
}
