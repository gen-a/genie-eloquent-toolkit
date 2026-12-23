<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Query;

use Genie\EloquentToolkit\Query\SelectionQuery;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SelectionQueryRelatedCountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createTables();
        $this->seedData();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('auction_artworks_images');
        Schema::dropIfExists('auction_lots');

        parent::tearDown();
    }

    public function test_it_builds_related_count_sql_with_expected_joins_and_grouping(): void
    {
        $builder = DB::table('auction_lots');

        (new SelectionQuery('images:>=2', $this->config()))
            ->merge($builder, 'artwork_id');

        $sql = strtolower($builder->toSql());

        self::assertStringContainsString(
            'count(auction_artworks_images.artwork_id) as ___count',
            $sql
        );
        self::assertStringContainsString(
            'left join `auction_artworks_images` on `___sub`.`___key` = `auction_artworks_images`.`artwork_id`',
            $sql
        );
        self::assertStringContainsString('group by `___key`', $sql);
        self::assertStringContainsString('having `___count` >= ?', $sql);
        self::assertStringContainsString(
            'inner join `auction_lots` on `___sub`.`___key` = `auction_lots`.`artwork_id`',
            $sql
        );
        self::assertContains(2, $builder->getBindings());
    }

    public function test_it_uses_the_adapter_target_key_as_the_related_count_result_key(): void
    {
        $builder = DB::table('auction_lots');

        (new SelectionQuery('images:2', $this->config()))
            ->merge($builder, 'artwork_id');

        $sql = strtolower($builder->toSql());

        self::assertStringContainsString(
            'select `auction_lots`.`artwork_id` as `___key`',
            $sql
        );
    }

    public function test_it_filters_by_exact_count_using_legacy_input_syntax(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('images:2', $this->config()))->merge($builder, 'artwork_id');

        self::assertSame([1], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_explicit_equal_count(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('images:=2', $this->config()))->merge($builder, 'artwork_id');

        self::assertSame([1], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_greater_than_count(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('images:>1', $this->config()))->merge($builder, 'artwork_id');

        self::assertSame([1, 3], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_greater_than_or_equal_count(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('images:>=2', $this->config()))->merge($builder, 'artwork_id');

        self::assertSame([1, 3], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_less_than_count(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('images:<2', $this->config()))->merge($builder, 'artwork_id');

        self::assertSame([2, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_less_than_or_equal_count(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('images:<=1', $this->config()))->merge($builder, 'artwork_id');

        self::assertSame([2, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_matches_zero_related_records(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('images:0', $this->config()))->merge($builder, 'artwork_id');

        self::assertSame([4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_returns_all_records_when_related_count_input_is_missing(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('', $this->config()))->merge($builder, 'artwork_id');

        self::assertSame([1, 2, 3, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_rejects_an_invalid_related_count_comparison(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SelectionQuery('images:!=2', $this->config());
    }

    public function test_it_passes_count_value_as_a_query_binding(): void
    {
        $builder = DB::table('auction_lots');

        (new SelectionQuery('images:>=2', $this->config()))->merge($builder, 'artwork_id');

        self::assertContains(2, $builder->getBindings());
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'inputs' => [
                'images' => 'getIntComparisonInputValue',
            ],
            'builders' => [
                'relatedCount' => [
                    'images' => [
                        'table' => 'auction_artworks_images',
                        'countKey' => 'artwork_id',
                        'adapters' => [
                            [
                                'table' => 'auction_lots',
                                'sourceKey' => 'artwork_id',
                                'targetKey' => 'artwork_id',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function createTables(): void
    {
        Schema::create('auction_lots', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('artwork_id')->nullable();
        });

        Schema::create('auction_artworks_images', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('artwork_id');
        });
    }

    private function seedData(): void
    {
        DB::table('auction_lots')->insert([
            ['id' => 1, 'artwork_id' => 101],
            ['id' => 2, 'artwork_id' => 102],
            ['id' => 3, 'artwork_id' => 103],
            ['id' => 4, 'artwork_id' => 104],
        ]);

        DB::table('auction_artworks_images')->insert([
            ['id' => 1, 'artwork_id' => 101],
            ['id' => 2, 'artwork_id' => 101],
            ['id' => 3, 'artwork_id' => 102],
            ['id' => 4, 'artwork_id' => 103],
            ['id' => 5, 'artwork_id' => 103],
            ['id' => 6, 'artwork_id' => 103],
        ]);
    }
}
