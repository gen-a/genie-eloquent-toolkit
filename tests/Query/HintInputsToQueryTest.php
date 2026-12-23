<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Query;

use Genie\EloquentToolkit\Query\HintInputsToQuery;
use Genie\EloquentToolkit\Tests\Fixtures\InputQueryRecord;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class HintInputsToQueryTest extends TestCase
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

    public function test_it_returns_distinct_matching_hints_in_ascending_order(): void
    {
        $result = HintInputsToQuery::query(InputQueryRecord::query())
            ->setAliases(['artwork_name' => 'name'])
            ->apply(['name' => 'artwork_name', 'value' => 'a']);

        self::assertSame(
            ['Amber cup', 'Blue vase', 'Green plate', 'Red vase'],
            $result->pluck('entry')->all()
        );
    }

    public function test_it_supports_direct_field_names_without_aliases(): void
    {
        $result = HintInputsToQuery::query(InputQueryRecord::query())
            ->apply(['name' => 'name', 'value' => 'vase']);

        self::assertSame(['Blue vase', 'Red vase'], $result->pluck('entry')->all());
    }

    public function test_it_applies_only_configured_exact_params_before_hint_matching(): void
    {
        $result = HintInputsToQuery::query(InputQueryRecord::query())
            ->withParams(['status'])
            ->apply([
                'name' => 'name',
                'value' => 'Blue',
                'params' => ['status' => 'draft', 'category_id' => 1],
            ]);

        self::assertSame(['Blue bowl'], $result->pluck('entry')->all());
    }

    public function test_it_treats_zero_as_a_valid_hint_value(): void
    {
        InputQueryRecord::query()->insert([
            ['name' => '0 object', 'description' => 'Numeric name', 'status' => 'published', 'category_id' => 4],
        ]);

        $result = HintInputsToQuery::query(InputQueryRecord::query())
            ->apply(['name' => 'name', 'value' => '0']);

        self::assertSame(['0 object'], $result->pluck('entry')->all());
    }

    public function test_it_returns_the_parameter_filtered_query_when_hint_input_is_missing(): void
    {
        $result = HintInputsToQuery::query(InputQueryRecord::query())
            ->withParams(['status'])
            ->apply(['params' => ['status' => 'draft']]);

        self::assertSame(['Blue bowl'], $result->orderBy('id')->pluck('name')->all());
    }

    public function test_it_uses_a_binding_for_the_hint_value(): void
    {
        $query = HintInputsToQuery::query(InputQueryRecord::query())
            ->apply(['name' => 'name', 'value' => 'Blue']);

        self::assertSame(['%Blue%'], $query->getBindings());
        self::assertStringContainsString('select distinct', strtolower($query->toSql()));
        self::assertStringContainsString(' as `entry`', strtolower($query->toSql()));
    }

    public function test_it_builds_expected_sql_for_a_hint_query(): void
    {
        $query = HintInputsToQuery::query(InputQueryRecord::query())
            ->setAliases(['artwork_name' => 'name'])
            ->withParams(['status'])
            ->apply([
                'name' => 'artwork_name',
                'value' => 'Blue',
                'params' => ['status' => 'published'],
            ]);

        $sql = strtolower($query->toSql());

        self::assertStringContainsString('select distinct `name` as `entry`', $sql);
        self::assertStringContainsString('where `status` = ? and `name` like ?', $sql);
        self::assertStringContainsString('order by `name` asc', $sql);
        self::assertSame(['published', '%Blue%'], $query->getBindings());
    }

    public function test_it_rejects_an_invalid_sql_field_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        HintInputsToQuery::query(InputQueryRecord::query())
            ->apply(['name' => 'name) or 1=1 --', 'value' => 'Blue']);
    }

    public function test_it_does_not_mutate_the_original_builder(): void
    {
        $original = InputQueryRecord::query()->where('status', 'published');

        $result = HintInputsToQuery::query($original)
            ->apply(['name' => 'name', 'value' => 'Blue']);

        self::assertNotSame($original, $result);
        self::assertSame(3, $original->count());
        self::assertSame(['Blue vase'], $result->pluck('entry')->all());
    }
}
