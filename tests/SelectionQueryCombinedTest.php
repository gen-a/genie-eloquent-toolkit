<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Query;

use Genie\EloquentToolkit\Query\SelectionQuery;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SelectionQueryCombinedTest extends TestCase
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
        Schema::dropIfExists('auction_artwork_tag');
        Schema::dropIfExists('auction_artwork_section');
        Schema::dropIfExists('auction_artworks');
        Schema::dropIfExists('auction_lots');

        parent::tearDown();
    }

    public function test_it_combines_related_related_count_and_attribute_filters(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery(
            'sections:10;tags:7;images:>=2;price:100-300;status:available;artist:5',
            $this->config()
        ))->merge($builder, 'artwork_id');

        self::assertSame([1], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_builds_a_combined_query_with_bindings_from_all_three_builders(): void
    {
        $builder = DB::table('auction_lots');

        (new SelectionQuery(
            'sections:10;tags:7;images:>=2;price:100-300;status:available;artist:5',
            $this->config()
        ))->merge($builder, 'artwork_id');

        $sql = strtolower($builder->toSql());

        self::assertStringContainsString('auction_artwork_section', $sql);
        self::assertStringContainsString('auction_artwork_tag', $sql);
        self::assertStringContainsString('auction_artworks_images', $sql);
        self::assertStringContainsString('auction_artworks', $sql);
        self::assertStringContainsString('having `___count` >= ?', $sql);

        $bindings = $builder->getBindings();

        self::assertContains(10, $bindings);
        self::assertContains(7, $bindings);
        self::assertContains(2, $bindings);
        self::assertContains(300.0, $bindings);
        self::assertContains(100.0, $bindings);
        self::assertContains('available', $bindings);
        self::assertContains(5, $bindings);
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'inputs' => [
                'sections' => 'getIntCommaSeparatedInputValue',
                'tags' => 'getIntCommaSeparatedInputValue',
                'images' => 'getIntComparisonInputValue',
                'price' => 'getIntRangeInputValue',
                'status' => 'getStringInputValue',
                'artist' => 'getIntInputValue',
            ],
            'builders' => [
                'related' => [
                    'artwork' => [
                        'filters' => [
                            'sections' => [
                                'table' => 'auction_artwork_section',
                                'resultKey' => 'artwork_id',
                                'filterKey' => 'section_id',
                            ],
                            'tags' => [
                                'table' => 'auction_artwork_tag',
                                'resultKey' => 'artwork_id',
                                'filterKey' => 'tag_id',
                            ],
                        ],
                    ],
                ],
                'relatedCount' => [
                    'images' => [
                        'table' => 'auction_artworks_images',
                        'countKey' => 'artwork_id',
                    ],
                ],
                'byAttributes' => [
                    [
                        'arguments' => [
                            'table' => 'auction_lots',
                            'theKey' => 'artwork_id',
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
        Schema::create('auction_lots', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('artwork_id')->unique();
            $table->unsignedInteger('price')->nullable();
            $table->string('status');
        });

        Schema::create('auction_artworks', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('artist_id');
        });

        Schema::create('auction_artwork_section', static function (Blueprint $table): void {
            $table->unsignedInteger('artwork_id');
            $table->unsignedInteger('section_id');
        });

        Schema::create('auction_artwork_tag', static function (Blueprint $table): void {
            $table->unsignedInteger('artwork_id');
            $table->unsignedInteger('tag_id');
        });

        Schema::create('auction_artworks_images', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('artwork_id');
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

        DB::table('auction_artwork_section')->insert([
            ['artwork_id' => 101, 'section_id' => 10],
            ['artwork_id' => 102, 'section_id' => 10],
            ['artwork_id' => 103, 'section_id' => 20],
            ['artwork_id' => 104, 'section_id' => 10],
        ]);

        DB::table('auction_artwork_tag')->insert([
            ['artwork_id' => 101, 'tag_id' => 7],
            ['artwork_id' => 102, 'tag_id' => 8],
            ['artwork_id' => 103, 'tag_id' => 7],
            ['artwork_id' => 104, 'tag_id' => 7],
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
