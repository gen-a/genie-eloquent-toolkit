<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Concerns;

use Genie\EloquentToolkit\Tests\Fixtures\MultiGroupPositionRecord;
use Genie\EloquentToolkit\Tests\Fixtures\PositionRecord;
use Genie\EloquentToolkit\Tests\Fixtures\SoftDeletePositionRecord;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class HasPositionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('position_records');
        Schema::dropIfExists('multi_group_position_records');
        Schema::dropIfExists('soft_delete_position_records');

        foreach (['position_records', 'multi_group_position_records', 'soft_delete_position_records'] as $table) {
            Schema::create($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->id();
                $blueprint->unsignedInteger('group_id')->nullable();
                $blueprint->unsignedInteger('parent_id')->nullable();
                $blueprint->unsignedInteger('position')->nullable();
                $blueprint->string('title');
                $blueprint->timestamps();
                if ($table === 'soft_delete_position_records') {
                    $blueprint->softDeletes();
                }
            });
        }
    }

    #[Test]
    public function it_appends_records_and_inserts_at_an_explicit_position(): void
    {
        $first = $this->record('First');
        $last = $this->record('Last');
        $middle = $this->record('Middle', 1, 2);

        self::assertSame([1, 2, 3], $this->positions());
        self::assertSame(2, $middle->fresh()->position);
        self::assertSame(1, $first->fresh()->position);
        self::assertSame(3, $last->fresh()->position);
    }

    #[Test]
    public function it_reorders_records_when_a_record_moves_within_its_group(): void
    {
        $first = $this->record('First');
        $second = $this->record('Second');
        $third = $this->record('Third');

        $third->update(['position' => 1]);

        self::assertSame([1, 2, 3], $this->positions());
        self::assertSame(1, $third->fresh()->position);
        self::assertSame(2, $first->fresh()->position);
        self::assertSame(3, $second->fresh()->position);
    }

    #[Test]
    public function it_closes_the_gap_when_a_record_is_deleted(): void
    {
        $this->record('First');
        $middle = $this->record('Middle');
        $this->record('Last');

        $middle->delete();

        self::assertSame([1, 2], $this->positions());
    }

    #[Test]
    public function it_moves_records_between_groups_without_gaps(): void
    {
        $moving = $this->record('Moving', 1);
        $this->record('First group tail', 1);
        $this->record('Second group first', 2);

        $moving->update(['group_id' => 2]);

        self::assertSame([1], $this->positions(1));
        self::assertSame([1, 2], $this->positions(2));
        self::assertSame(1, $moving->fresh()->position);
    }

    #[Test]
    public function it_keeps_positions_independent_for_multiple_group_columns_and_null_values(): void
    {
        MultiGroupPositionRecord::query()->create(['title' => 'A', 'group_id' => null, 'parent_id' => 1]);
        MultiGroupPositionRecord::query()->create(['title' => 'B', 'group_id' => null, 'parent_id' => 1]);
        MultiGroupPositionRecord::query()->create(['title' => 'Other', 'group_id' => null, 'parent_id' => 2]);

        self::assertSame([1, 2], MultiGroupPositionRecord::query()->whereNull('group_id')->where('parent_id', 1)->orderBy('position')->pluck('position')->all());
        self::assertSame([1], MultiGroupPositionRecord::query()->whereNull('group_id')->where('parent_id', 2)->orderBy('position')->pluck('position')->all());
    }

    #[Test]
    public function it_reinserts_a_soft_deleted_record_at_its_previous_position(): void
    {
        $first = SoftDeletePositionRecord::query()->create(['title' => 'First', 'group_id' => 1]);
        $middle = SoftDeletePositionRecord::query()->create(['title' => 'Middle', 'group_id' => 1]);
        $last = SoftDeletePositionRecord::query()->create(['title' => 'Last', 'group_id' => 1]);

        $middle->delete();

        self::assertSame([1, 2], SoftDeletePositionRecord::query()->orderBy('position')->pluck('position')->map(static fn ($value): int => (int) $value)->all());

        $middle->restore();

        self::assertSame([1, 2, 3], SoftDeletePositionRecord::query()->orderBy('position')->pluck('position')->map(static fn ($value): int => (int) $value)->all());
        self::assertSame(1, $first->fresh()->position);
        self::assertSame(2, $middle->fresh()->position);
        self::assertSame(3, $last->fresh()->position);
    }

    #[Test]
    public function it_moves_a_record_towards_the_end_of_its_group(): void
    {
        $first = $this->record('First');
        $second = $this->record('Second');
        $third = $this->record('Third');

        $first->update(['position' => 3]);

        self::assertSame([1, 2, 3], $this->positions());
        self::assertSame(3, $first->fresh()->position);
        self::assertSame(1, $second->fresh()->position);
        self::assertSame(2, $third->fresh()->position);
    }

    #[Test]
    public function it_clamps_an_explicit_position_to_the_end_of_the_group(): void
    {
        $this->record('First');
        $this->record('Second');
        $record = $this->record('Third', 1, 100);

        self::assertSame(3, $record->fresh()->position);
        self::assertSame([1, 2, 3], $this->positions());
    }

    /** @return list<int> */
    private function positions(int $group = 1): array
    {
        return PositionRecord::query()->where('group_id', $group)->orderBy('position')->pluck('position')->map(static fn ($value): int => (int) $value)->all();
    }

    private function record(string $title, int $group = 1, ?int $position = null): PositionRecord
    {
        return PositionRecord::query()->create([
            'title' => $title,
            'group_id' => $group,
            'position' => $position,
        ]);
    }
}
