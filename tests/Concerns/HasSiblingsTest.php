<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Concerns;

use Genie\EloquentToolkit\Tests\Fixtures\SiblingRecord;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class HasSiblingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('sibling_records');
        Schema::create('sibling_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('group_id')->default(1);
            $table->string('title');
            $table->integer('score')->nullable();
            $table->boolean('active')->default(false);
            $table->string('status');
            $table->timestamps();
        });
    }

    #[Test]
    public function it_finds_next_and_previous_rows_in_ascending_order(): void
    {
        $first = $this->record('First', 10);
        $middle = $this->record('Middle', 20);
        $last = $this->record('Last', 30);

        self::assertSame($middle->id, $first->next()->value('id'));
        self::assertSame($middle->id, $last->previous()->value('id'));
    }

    #[Test]
    public function it_respects_descending_order(): void
    {
        $low = $this->record('Low', 10);
        $middle = $this->record('Middle', 20);
        $high = $this->record('High', 30);

        self::assertSame($middle->id, $high->newQuery()->orderByDesc('score')->next()->value('id'));
        self::assertSame($middle->id, $low->newQuery()->orderByDesc('score')->previous()->value('id'));
    }

    #[Test]
    public function it_uses_all_order_columns_and_a_primary_key_tiebreaker(): void
    {
        $first = $this->record('First', 10, 1);
        $second = $this->record('Second', 10, 1);
        $third = $this->record('Third', 10, 2);

        self::assertSame($second->id, $first->newQuery()->orderBy('group_id')->orderBy('score')->next()->value('id'));
        self::assertSame($third->id, $second->newQuery()->orderBy('group_id')->orderBy('score')->next()->value('id'));
    }

    #[Test]
    public function it_handles_null_values_using_database_ordering_rules(): void
    {
        $null = $this->record('Null', null);
        $low = $this->record('Low', 10);
        $high = $this->record('High', 20);

        self::assertSame($low->id, $null->next()->value('id'));
        self::assertSame($null->id, $low->previous()->value('id'));
        self::assertSame($low->id, $high->previous()->value('id'));
    }

    #[Test]
    public function it_respects_field_ordering_with_bound_values(): void
    {
        $draft = $this->record('Draft', 1, 1, 'draft');
        $review = $this->record('Review', 2, 1, 'review');
        $published = $this->record('Published', 3, 1, 'published');

        $query = static fn (SiblingRecord $model) => $model->newQuery()
            ->orderByRaw('FIELD(status, ?, ?, ?)', ['draft', 'review', 'published'])
            ->findOrFail($model->id);

        self::assertSame($review->id, $query($draft)->next()->value('id'));
        self::assertSame($review->id, $query($published)->previous()->value('id'));
    }

    #[Test]
    public function it_keeps_the_original_query_constraints(): void
    {
        $inside = $this->record('Inside', 10, 1);
        $outside = $this->record('Outside', 20, 2);
        $insideNext = $this->record('Inside next', 30, 1);

        $query = $inside->newQuery()->where('group_id', 1)->orderBy('score');

        self::assertSame($insideNext->id, $query->next()->value('id'));
        self::assertNotSame($outside->id, $query->next()->value('id'));
    }

    private function record(string $title, ?int $score, int $group = 1, string $status = 'draft'): SiblingRecord
    {
        return SiblingRecord::query()->create([
            'title' => $title,
            'score' => $score,
            'group_id' => $group,
            'status' => $status,
        ]);
    }
}
