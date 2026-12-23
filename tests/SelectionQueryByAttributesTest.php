<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Query;

use Genie\EloquentToolkit\Query\SelectionQuery;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SelectionQueryByAttributesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createTables();
        $this->seedData();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('auction_artworks');
        Schema::dropIfExists('auction_lots');

        parent::tearDown();
    }

    public function test_it_returns_null_when_no_attribute_filter_is_active(): void
    {
        $query = (new SelectionQuery('', $this->config()))->getQuery();

        self::assertNull($query);
    }

    public function test_it_filters_by_a_scalar_attribute(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('status:available', $this->config()))->merge($builder);

        self::assertSame([1, 2, 3], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_a_numeric_range_inclusively(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('price:100-300', $this->config()))->merge($builder);

        self::assertSame([1, 2, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_an_exact_numeric_range_when_minimum_equals_maximum(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('price:200-200', $this->config()))->merge($builder);

        self::assertSame([4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_combines_multiple_attribute_filters_with_and(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('price:100-300;status:available;artist:5', $this->config()))
            ->merge($builder);

        self::assertSame([1, 2], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_applies_configured_left_joins_for_attribute_filters(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('artist:5', $this->config()))->merge($builder);

        self::assertSame([1, 2, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_ignores_inputs_that_are_not_configured_for_attributes(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('unknown:value', $this->config()))->merge($builder);

        self::assertSame([1, 2, 3, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_builds_expected_sql_for_scalar_and_range_attributes(): void
    {
        $query = (new SelectionQuery('price:100-300;status:available', $this->config()))->getQuery();

        self::assertNotNull($query);
        self::assertSame(
            $this->normalizeSql(
                <<<'SQL'
select distinct `auction_lots`.`id` as `___key`
from `auction_lots`
left join `auction_artworks`
on `auction_lots`.`artwork_id` = `auction_artworks`.`id`
where (`auction_lots`.`price` <= ? and `auction_lots`.`price` >= ? and `auction_lots`.`status` = ?)
SQL
            ),
            $this->normalizeSql($query->toSql())
        );
        self::assertSame([300.0, 100.0, 'available'], $query->getBindings());
    }

    public function test_it_builds_expected_sql_with_an_attribute_join(): void
    {
        $query = (new SelectionQuery('artist:5', $this->config()))->getQuery();

        self::assertNotNull($query);
        self::assertSame(
            $this->normalizeSql(
                <<<'SQL'
select distinct `auction_lots`.`id` as `___key`
from `auction_lots`
left join `auction_artworks`
on `auction_lots`.`artwork_id` = `auction_artworks`.`id`
where (`auction_artworks`.`artist_id` = ?)
SQL
            ),
            $this->normalizeSql($query->toSql())
        );
        self::assertSame([5], $query->getBindings());
    }

    public function test_it_passes_attribute_values_as_query_bindings(): void
    {
        $query = (new SelectionQuery('price:100-300;status:available', $this->config()))->getQuery();

        self::assertNotNull($query);
        self::assertSame([300.0, 100.0, 'available'], $query->getBindings());
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'inputs' => [
                'price' => 'getIntRangeInputValue',
                'status' => 'getStringInputValue',
                'artist' => 'getIntInputValue',
            ],
            'builders' => [
                'byAttributes' => [
                    [
                        'arguments' => [
                            'table' => 'auction_lots',
                            'theKey' => 'id',
                            'inputToFieldMap' => [
                                'price' => 'auction_lots.price',
                                'status' => 'auction_lots.status',
                                'artist' => 'auction_artworks.artist_id',
                            ],
                            'joins' => [
                                [
                                    'auction_artworks',
                                    'auction_lots.artwork_id',
                                    '=',
                                    'auction_artworks.id',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function createTables(): void
    {
        Schema::create('auction_artworks', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('artist_id');
        });

        Schema::create('auction_lots', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('artwork_id');
            $table->unsignedInteger('price')->nullable();
            $table->string('status');
        });
    }

    private function seedData(): void
    {
        DB::table('auction_artworks')->insert([
            ['id' => 101, 'artist_id' => 5],
            ['id' => 102, 'artist_id' => 5],
            ['id' => 103, 'artist_id' => 6],
            ['id' => 104, 'artist_id' => 5],
        ]);

        DB::table('auction_lots')->insert([
            ['id' => 1, 'artwork_id' => 101, 'price' => 150, 'status' => 'available'],
            ['id' => 2, 'artwork_id' => 102, 'price' => 250, 'status' => 'available'],
            ['id' => 3, 'artwork_id' => 103, 'price' => 350, 'status' => 'available'],
            ['id' => 4, 'artwork_id' => 104, 'price' => 200, 'status' => 'draft'],
        ]);
    }

    private function normalizeSql(string $sql): string
    {
        $sql = strtolower(trim($sql));
        $sql = preg_replace('/\s+/', ' ', $sql);
        $sql = preg_replace('/\s*\(\s*/', '(', $sql);
        $sql = preg_replace('/\s*\)\s*/', ')', $sql);
        $sql = preg_replace('/\s+as\s+/', ' as ', $sql);

        return trim($sql);
    }
}
