<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Concerns;

use Genie\EloquentToolkit\Tests\Fixtures\ComplexQueryRecord;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class HasComplexQueryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('complex_query_links');
        Schema::dropIfExists('complex_query_records');

        Schema::create('complex_query_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('group_id');
            $table->string('title');
        });

        Schema::create('complex_query_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('record_id');
            $table->unsignedBigInteger('related_id');
        });
    }

    #[Test]
    public function it_attaches_an_eloquent_builder_to_a_restricted_subquery(): void
    {
        $first = $this->record(1, 'First');
        $second = $this->record(1, 'Second');
        $this->record(2, 'Third');

        $subQuery = DB::table('complex_query_records')
            ->where('group_id', 1)
            ->select('id as ___key');

        $query = (new ComplexQueryRecord())->attachRestricted($subQuery);

        self::assertEqualsCanonicalizing(
            [$first->id, $second->id],
            $query->pluck('complex_query_records.id')->all(),
        );
    }

    #[Test]
    public function it_joins_a_subquery_and_preserves_its_bindings(): void
    {
        $first = $this->record(1, 'First');
        $this->record(2, 'Second');

        $subQuery = DB::table('complex_query_records')
            ->where('group_id', 1)
            ->select('id as matched_id');

        $builder = DB::table('complex_query_records');
        $query = (new ComplexQueryRecord())->joinSubSelect(
            $subQuery,
            $builder,
            'matched_id',
            'id',
        );

        self::assertSame([$first->id], $query->pluck('complex_query_records.id')->all());
        self::assertContains(1, $query->getBindings());
    }

    #[Test]
    public function it_joins_a_table_to_a_subquery(): void
    {
        $record = $this->record(1, 'First');
        DB::table('complex_query_links')->insert([
            'record_id' => $record->id,
            'related_id' => 900,
        ]);

        $source = DB::table('complex_query_records')
            ->where('group_id', 1)
            ->select('id as record_key');

        $query = (new ComplexQueryRecord())->joinTableSubSelect(
            $source,
            'record_key',
            'complex_query_links',
            'record_id',
        );

        self::assertSame([900], $query->pluck('complex_query_links.related_id')->all());
        self::assertContains(1, $query->getBindings());
    }

    #[Test]
    public function it_creates_a_distinct_restriction_builder(): void
    {
        $record = $this->record(1, 'First');
        DB::table('complex_query_links')->insert([
            ['record_id' => $record->id, 'related_id' => 10],
            ['record_id' => $record->id, 'related_id' => 11],
        ]);

        $query = (new ComplexQueryRecord())->restrictionBuilder(
            null,
            'complex_query_links',
            'record_id',
            'record_id',
        );

        self::assertSame([$record->id], $query->pluck('___key')->all());
    }

    #[Test]
    public function it_builds_nested_subqueries_without_losing_bindings(): void
    {
        $first = $this->record(1, 'First');
        $this->record(2, 'Second');

        DB::table('complex_query_links')->insert([
            'record_id' => $first->id,
            'related_id' => 900,
        ]);

        $source = DB::table('complex_query_records')
            ->where('group_id', 1)
            ->select('id');

        $query = (new ComplexQueryRecord())->subSelectBuilder($source, 'filtered_records')
            ->join('complex_query_links', function ($join): void {
                $join->on('complex_query_links.record_id', '=', 'filtered_records.id')
                    ->where('complex_query_links.related_id', '=', 900);
            });

        self::assertSame([$first->id], $query->pluck('filtered_records.id')->all());
        self::assertSame([1, 900], $query->getBindings());
    }

    #[Test]
    public function it_adapts_subquery_keys_to_another_table(): void
    {
        $record = $this->record(1, 'First');
        DB::table('complex_query_links')->insert([
            'record_id' => $record->id,
            'related_id' => 900,
        ]);

        $source = DB::table('complex_query_records')
            ->where('group_id', 1)
            ->select('id as ___key');

        $query = (new ComplexQueryRecord())->adaptSubSelect(
            $source,
            'complex_query_links',
            'record_id',
            'related_id',
        );

        self::assertSame([900], $query->pluck('___key')->all());
        self::assertContains(1, $query->getBindings());
    }

    private function record(int $groupId, string $title): ComplexQueryRecord
    {
        return ComplexQueryRecord::query()->create([
            'group_id' => $groupId,
            'title' => $title,
        ]);
    }
}
