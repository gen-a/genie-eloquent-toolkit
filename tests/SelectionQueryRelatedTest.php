<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Query;

use Genie\EloquentToolkit\Query\SelectionQuery;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SelectionQueryRelatedTest extends TestCase
{
    private const USER_IDS = [
        'user-201',
        'user-202',
        'user-203',
        'user-204',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTables();
        $this->seedData();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('artwork_lot_links');
        Schema::dropIfExists('user_statuses');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('users');
        Schema::dropIfExists('auction_artwork_tag');
        Schema::dropIfExists('auction_artwork_section');
        Schema::dropIfExists('auction_lots');
        Schema::dropIfExists('auction_artworks');

        parent::tearDown();
    }

    public function test_it_returns_all_lots_when_no_related_filter_is_selected(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('', $this->config()))->merge($builder);

        self::assertSame([1, 2, 3, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_artwork_section(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('sections:10', $this->config()))->merge($builder);

        self::assertSame([1, 2, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_artwork_tag(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('tags:7', $this->config()))->merge($builder);

        self::assertSame([1, 3, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_intersects_filters_within_the_artwork_group_before_applying_its_adapter(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('sections:10;tags:7', $this->config()))->merge($builder);

        self::assertSame([1, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_user_role(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('roles:2', $this->config()))->merge($builder);

        self::assertSame([2, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_filters_by_user_status(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('statuses:2', $this->config()))->merge($builder);

        self::assertSame([3, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_intersects_filters_within_the_user_group_before_applying_its_adapter(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('roles:2;statuses:2', $this->config()))->merge($builder);

        self::assertSame([4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_intersects_independent_groups_after_each_group_is_adapted_to_lot_ids(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('sections:10;tags:7;roles:2;statuses:2', $this->config()))
            ->merge($builder);

        self::assertSame([4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_returns_no_lots_when_a_related_group_has_no_matches(): void
    {
        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('sections:999', $this->config()))->merge($builder);

        self::assertSame([], $builder->pluck('auction_lots.id')->all());
    }


    public function test_it_returns_null_when_all_related_groups_are_inactive(): void
    {
        $query = (new SelectionQuery('', $this->config()))->getQuery();

        self::assertNull($query);
    }

    public function test_it_uses_only_the_active_group_when_another_group_is_inactive(): void
    {
        $query = (new SelectionQuery('roles:2', $this->config()))->getQuery();

        self::assertNotNull($query);
        self::assertStringContainsString('user_roles', $query->toSql());
        self::assertStringNotContainsString('auction_artwork_section', $query->toSql());
        self::assertSame([2], $query->getBindings());
    }

    public function test_it_does_not_ignore_zero_as_a_related_filter_value(): void
    {
        DB::table('artwork_lot_links')->insert([
            ['artwork_id' => 101, 'linked_artwork_id' => 501],
            ['artwork_id' => 102, 'linked_artwork_id' => 502],
            ['artwork_id' => 103, 'linked_artwork_id' => 503],
            ['artwork_id' => 104, 'linked_artwork_id' => 504],
        ]);

        DB::table('auction_artwork_section')->insert([
            'artwork_id' => 102,
            'section_id' => 0,
        ]);

        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('sections:0', $this->config()))->merge($builder);

        self::assertSame([2], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_applies_multiple_adapters_sequentially_within_a_group(): void
    {
        $config = $this->config();

        $config['builders']['related']['artwork']['adapters'] = [
            [
                'table' => 'artwork_lot_links',
                'targetKey' => 'linked_artwork_id',
                'sourceKey' => 'artwork_id',
            ],
            [
                'table' => 'auction_lots',
                'targetKey' => 'id',
                'sourceKey' => 'linked_artwork_id',
            ],
        ];

        $builder = DB::table('auction_lots')->orderBy('auction_lots.id');

        (new SelectionQuery('sections:10', $config))->merge($builder);

        self::assertSame([1, 2, 4], $builder->pluck('auction_lots.id')->all());
    }

    public function test_it_rejects_an_invalid_related_group_name(): void
    {
        $config = $this->config();
        $group = $config['builders']['related']['artwork'];
        unset($config['builders']['related']['artwork']);
        $config['builders']['related']['artwork-group'] = $group;

        $this->expectException(\InvalidArgumentException::class);

        (new SelectionQuery('sections:10', $config))->getQuery();
    }

    public function test_it_builds_expected_sql_for_a_single_related_filter_and_adapter(): void
    {
        $query = (new SelectionQuery('sections:10', $this->config()))->getQuery();

        self::assertNotNull($query);
        self::assertSame(
            $this->normalizeSql(
                <<<'SQL'
select `auction_lots`.`id` as `___key`
                from (
                    select distinct `auction_artwork_section`.`artwork_id` as `___key`
                    from `auction_artwork_section`
                    where `section_id` in (?)
                ) AS ___sub
                inner join `auction_lots`
                    on `___sub`.`___key` = `auction_lots`.`artwork_id`
SQL
            ),
            $this->normalizeSql($query->toSql())
        );
        self::assertSame([10], $query->getBindings());
    }

    public function test_it_builds_expected_sql_for_intersecting_filters_inside_one_group(): void
    {
        $query = (new SelectionQuery('sections:10;tags:7', $this->config()))->getQuery();

        self::assertNotNull($query);
        self::assertSame(
            $this->normalizeSql(
                <<<'SQL'
select `auction_lots`.`id` as `___key`
                from (
                    select distinct `___sub`.*
                    from (
                        select distinct `auction_artwork_section`.`artwork_id` as `___key`
                        from `auction_artwork_section`
                        where `section_id` in (?)
                    ) AS ___sub
                    inner join `auction_artwork_tag`
                        on `___sub`.`___key` = `auction_artwork_tag`.`artwork_id`
                    where `tag_id` in (?)
                ) AS ___sub
                inner join `auction_lots`
                    on `___sub`.`___key` = `auction_lots`.`artwork_id`
SQL
            ),
            $this->normalizeSql($query->toSql())
        );
        self::assertSame([10, 7], $query->getBindings());
    }

    public function test_it_builds_expected_sql_for_intersecting_independent_groups(): void
    {
        $query = (new SelectionQuery(
            'sections:10;tags:7;roles:2;statuses:2',
            $this->config()
        ))->getQuery();

        self::assertNotNull($query);
        self::assertSame(
            $this->normalizeSql(
                <<<'SQL'
select distinct `___artwork`.`___key`
                from (
                    select `auction_lots`.`id` as `___key`
                    from (
                        select distinct `___sub`.*
                        from (
                            select distinct `auction_artwork_section`.`artwork_id` as `___key`
                            from `auction_artwork_section`
                            where `section_id` in (?)
                        ) AS ___sub
                        inner join `auction_artwork_tag`
                            on `___sub`.`___key` = `auction_artwork_tag`.`artwork_id`
                        where `tag_id` in (?)
                    ) AS ___sub
                    inner join `auction_lots`
                        on `___sub`.`___key` = `auction_lots`.`artwork_id`
                ) as `___artwork`
                inner join (
                    select `auction_lots`.`id` as `___key`
                    from (
                        select distinct `___sub`.*
                        from (
                            select distinct `user_roles`.`user_id` as `___key`
                            from `user_roles`
                            where `role_id` in (?)
                        ) AS ___sub
                        inner join `user_statuses`
                            on `___sub`.`___key` = `user_statuses`.`user_id`
                        where `status_id` in (?)
                    ) AS ___sub
                    inner join `auction_lots`
                        on `___sub`.`___key` = `auction_lots`.`user_id`
                ) as `___user`
                    on `___artwork`.`___key` = `___user`.`___key`
SQL
            ),
            $this->normalizeSql($query->toSql())
        );
        self::assertSame([10, 7, 2, 2], $query->getBindings());
    }

    private function normalizeSql(string $sql): string
    {
        $sql = strtolower(trim($sql));

        // Normalize whitespace.
        $sql = preg_replace('/\s+/', ' ', $sql);

        // Normalize spacing around parentheses.
        $sql = preg_replace('/\s*\(\s*/', '(', $sql);
        $sql = preg_replace('/\s*\)\s*/', ')', $sql);

        // Normalize SQL keywords.
        $sql = preg_replace('/\s+as\s+/', ' as ', $sql);

        return trim($sql);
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
                'roles' => 'getIntCommaSeparatedInputValue',
                'statuses' => 'getIntCommaSeparatedInputValue',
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
                        'adapters' => [
                            [
                                'table' => 'auction_lots',
                                'targetKey' => 'id',
                                'sourceKey' => 'artwork_id',
                            ],
                        ],
                    ],
                    'user' => [
                        'filters' => [
                            'roles' => [
                                'table' => 'user_roles',
                                'resultKey' => 'user_id',
                                'filterKey' => 'role_id',
                            ],
                            'statuses' => [
                                'table' => 'user_statuses',
                                'resultKey' => 'user_id',
                                'filterKey' => 'status_id',
                            ],
                        ],
                        'adapters' => [
                            [
                                'table' => 'auction_lots',
                                'targetKey' => 'id',
                                'sourceKey' => 'user_id',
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
        });

        Schema::create('auction_lots', static function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('artwork_id')->nullable();
            $table->unsignedInteger('linked_artwork_id')->nullable();
            $table->string('user_id', 36);
        });

        Schema::create('artwork_lot_links', static function (Blueprint $table): void {
            $table->unsignedInteger('artwork_id');
            $table->unsignedInteger('linked_artwork_id');
        });

        Schema::create('auction_artwork_section', static function (Blueprint $table): void {
            $table->unsignedInteger('artwork_id');
            $table->unsignedInteger('section_id');
        });

        Schema::create('auction_artwork_tag', static function (Blueprint $table): void {
            $table->unsignedInteger('artwork_id');
            $table->unsignedInteger('tag_id');
            $table->unsignedInteger('position')->default(0);
        });

        Schema::create('users', static function (Blueprint $table): void {
            $table->string('id', 36)->primary();
        });

        Schema::create('user_roles', static function (Blueprint $table): void {
            $table->string('user_id', 36);
            $table->unsignedInteger('role_id');
        });

        Schema::create('user_statuses', static function (Blueprint $table): void {
            $table->string('user_id', 36);
            $table->unsignedInteger('status_id');
        });
    }

    private function seedData(): void
    {
        DB::table('auction_artworks')->insert([
            ['id' => 101],
            ['id' => 102],
            ['id' => 103],
            ['id' => 104],
        ]);

        DB::table('users')->insert(array_map(
            static fn (string $id): array => ['id' => $id],
            self::USER_IDS
        ));

        DB::table('auction_lots')->insert([
            ['id' => 1, 'artwork_id' => 101, 'linked_artwork_id' => 501, 'user_id' => 'user-201'],
            ['id' => 2, 'artwork_id' => 102, 'linked_artwork_id' => 502, 'user_id' => 'user-202'],
            ['id' => 3, 'artwork_id' => 103, 'linked_artwork_id' => 503, 'user_id' => 'user-203'],
            ['id' => 4, 'artwork_id' => 104, 'linked_artwork_id' => 504, 'user_id' => 'user-204'],
        ]);

        DB::table('artwork_lot_links')->insert([
            ['artwork_id' => 101, 'linked_artwork_id' => 501],
            ['artwork_id' => 102, 'linked_artwork_id' => 502],
            ['artwork_id' => 103, 'linked_artwork_id' => 503],
            ['artwork_id' => 104, 'linked_artwork_id' => 504],
        ]);

        DB::table('auction_artwork_section')->insert([
            ['artwork_id' => 101, 'section_id' => 10],
            ['artwork_id' => 102, 'section_id' => 10],
            ['artwork_id' => 103, 'section_id' => 20],
            ['artwork_id' => 104, 'section_id' => 10],
        ]);

        DB::table('auction_artwork_tag')->insert([
            ['artwork_id' => 101, 'tag_id' => 7, 'position' => 0],
            ['artwork_id' => 102, 'tag_id' => 8, 'position' => 0],
            ['artwork_id' => 103, 'tag_id' => 7, 'position' => 0],
            ['artwork_id' => 104, 'tag_id' => 7, 'position' => 0],
        ]);

        DB::table('user_roles')->insert([
            ['user_id' => 'user-201', 'role_id' => 1],
            ['user_id' => 'user-202', 'role_id' => 2],
            ['user_id' => 'user-203', 'role_id' => 1],
            ['user_id' => 'user-204', 'role_id' => 2],
        ]);

        DB::table('user_statuses')->insert([
            ['user_id' => 'user-201', 'status_id' => 1],
            ['user_id' => 'user-202', 'status_id' => 1],
            ['user_id' => 'user-203', 'status_id' => 2],
            ['user_id' => 'user-204', 'status_id' => 2],
        ]);
    }
}
