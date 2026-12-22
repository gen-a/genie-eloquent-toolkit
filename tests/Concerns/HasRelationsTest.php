<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Concerns;

use Genie\EloquentToolkit\Tests\Fixtures\RelationChild;
use Genie\EloquentToolkit\Tests\Fixtures\RelationParent;
use Genie\EloquentToolkit\Tests\Fixtures\RelationProfile;
use Genie\EloquentToolkit\Tests\Fixtures\RelationTag;
use Genie\EloquentToolkit\Tests\Fixtures\SoftRelationChild;
use Genie\EloquentToolkit\Tests\Fixtures\SoftRelationParent;
use Genie\EloquentToolkit\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;

class HasRelationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('relation_parent_tag');
        Schema::dropIfExists('relation_children');
        Schema::dropIfExists('relation_soft_children');
        Schema::dropIfExists('relation_profiles');
        Schema::dropIfExists('relation_tags');
        Schema::dropIfExists('relation_parents');

        Schema::create('relation_parents', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('relation_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->unique()->constrained('relation_parents')->cascadeOnDelete();
            $table->string('bio')->nullable();
            $table->timestamps();
        });

        Schema::create('relation_children', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->constrained('relation_parents')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('position');
            $table->timestamps();
        });

        Schema::create('relation_soft_children', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->constrained('relation_parents')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('relation_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('relation_parent_tag', function (Blueprint $table): void {
            $table->foreignId('parent_id')->constrained('relation_parents')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('relation_tags')->cascadeOnDelete();
            $table->primary(['parent_id', 'tag_id']);
        });
    }

    #[Test]
    public function it_creates_a_parent_and_synchronizes_all_supported_relationships(): void
    {
        $tagA = RelationTag::query()->create(['name' => 'A']);
        $tagB = RelationTag::query()->create(['name' => 'B']);

        $parent = RelationParent::create([
            'name' => 'Parent',
            'profile_data' => ['bio' => 'Profile bio'],
            'children' => [
                ['name' => 'First'],
                ['name' => 'Second'],
            ],
            'tags' => [$tagA->id, $tagB->id],
        ]);

        self::assertSame('Profile bio', $parent->profile()->firstOrFail()->bio);
        self::assertSame(['First', 'Second'], $parent->children()->orderBy('position')->pluck('name')->all());
        self::assertSame([1, 2], $parent->children()->orderBy('position')->pluck('position')->all());
        self::assertEqualsCanonicalizing([$tagA->id, $tagB->id], $parent->tags()->pluck('relation_tags.id')->all());
    }

    #[Test]
    public function it_updates_existing_children_adds_new_ones_and_deletes_omitted_ones(): void
    {
        $parent = RelationParent::create([
            'name' => 'Before',
            'children' => [
                ['name' => 'Keep'],
                ['name' => 'Remove'],
            ],
        ]);

        $existing = $parent->children()->orderBy('position')->firstOrFail();

        $parent->update([
            'name' => 'After',
            'children' => [
                ['id' => $existing->id, 'name' => 'Updated'],
                ['name' => 'Added'],
            ],
        ]);

        self::assertSame('After', $parent->fresh()->name);
        self::assertSame(['Updated', 'Added'], $parent->children()->orderBy('position')->pluck('name')->all());
        self::assertSame(2, $parent->children()->count());
    }

    #[Test]
    public function it_updates_has_one_and_syncs_belongs_to_many(): void
    {
        $tagA = RelationTag::query()->create(['name' => 'A']);
        $tagB = RelationTag::query()->create(['name' => 'B']);
        $tagC = RelationTag::query()->create(['name' => 'C']);

        $parent = RelationParent::create([
            'name' => 'Parent',
            'profile' => ['bio' => 'Before'],
            'tags' => [$tagA->id, $tagB->id],
        ]);

        $parent->update([
            'profile' => ['bio' => 'After'],
            'tags' => [$tagB->id, $tagC->id],
        ]);

        self::assertSame('After', $parent->profile()->firstOrFail()->bio);
        self::assertEqualsCanonicalizing([$tagB->id, $tagC->id], $parent->tags()->pluck('relation_tags.id')->all());
    }

    #[Test]
    public function it_rolls_back_parent_and_relationship_changes_when_sync_fails(): void
    {
        $parent = RelationParent::create([
            'name' => 'Before',
            'children' => [['name' => 'Existing']],
        ]);
        $existing = $parent->children()->firstOrFail();

        try {
            $parent->update([
                'name' => 'Should roll back',
                'children' => [
                    ['id' => $existing->id, 'name' => 'Changed'],
                    ['id' => 999999, 'name' => 'Not owned'],
                ],
            ]);
            self::fail('Expected relationship synchronization to fail.');
        } catch (InvalidArgumentException) {
            // Expected: the transaction must roll back all preceding writes.
        }

        self::assertSame('Before', $parent->fresh()->name);
        self::assertSame('Existing', $parent->children()->firstOrFail()->name);
    }

    #[Test]
    public function it_clears_has_many_and_belongs_to_many_when_empty_arrays_are_supplied(): void
    {
        $tag = RelationTag::query()->create(['name' => 'A']);
        $parent = RelationParent::create([
            'name' => 'Parent',
            'children' => [['name' => 'Child']],
            'tags' => [$tag->id],
        ]);

        $parent->update(['children' => [], 'tags' => []]);

        self::assertSame(0, $parent->children()->count());
        self::assertSame(0, $parent->tags()->count());
    }

    #[Test]
    public function it_cleans_configured_relationships_when_the_parent_is_deleted(): void
    {
        $tag = RelationTag::query()->create(['name' => 'A']);
        $parent = RelationParent::create([
            'name' => 'Parent',
            'profile' => ['bio' => 'Bio'],
            'children' => [['name' => 'Child']],
            'tags' => [$tag->id],
        ]);
        $profileId = $parent->profile()->value('id');
        $childId = $parent->children()->value('id');

        $parent->delete();

        self::assertDatabaseMissing('relation_profiles', ['id' => $profileId]);
        self::assertDatabaseMissing('relation_children', ['id' => $childId]);
        self::assertDatabaseMissing('relation_parent_tag', ['parent_id' => $parent->id]);
        self::assertDatabaseHas('relation_tags', ['id' => $tag->id]);
    }

    #[Test]
    public function it_rejects_a_child_owned_by_another_parent(): void
    {
        $first = RelationParent::create([
            'name' => 'First',
            'children' => [['name' => 'First child']],
        ]);
        $second = RelationParent::create([
            'name' => 'Second',
            'children' => [['name' => 'Second child']],
        ]);
        $foreignChild = $second->children()->firstOrFail();

        try {
            $first->update([
                'children' => [['id' => $foreignChild->id, 'name' => 'Hijacked']],
            ]);
            self::fail('Expected a foreign child ID to be rejected.');
        } catch (InvalidArgumentException) {
            // The child must remain owned by its original parent.
        }

        self::assertSame('Second child', $foreignChild->fresh()->name);
        self::assertSame($second->id, $foreignChild->fresh()->parent_id);
        self::assertSame('First child', $first->children()->firstOrFail()->name);
    }

    #[Test]
    public function it_treats_a_null_has_one_payload_as_no_change(): void
    {
        $parent = RelationParent::create([
            'name' => 'Parent',
            'profile' => ['bio' => 'Keep this profile'],
        ]);

        $parent->update(['profile' => null]);

        self::assertSame('Keep this profile', $parent->profile()->firstOrFail()->bio);
    }

    #[Test]
    public function it_soft_deletes_omitted_has_many_records(): void
    {
        $parent = SoftRelationParent::create([
            'name' => 'Parent',
            'softChildren' => [
                ['name' => 'Keep'],
                ['name' => 'Remove'],
            ],
        ]);
        $children = $parent->softChildren()->orderBy('position')->get();
        $kept = $children->first();
        $removed = $children->last();

        $parent->update([
            'softChildren' => [['id' => $kept->id, 'name' => 'Keep']],
        ]);

        self::assertDatabaseHas('relation_soft_children', ['id' => $kept->id, 'deleted_at' => null]);
        self::assertSoftDeleted('relation_soft_children', ['id' => $removed->id]);
        self::assertSame(1, $parent->softChildren()->count());
    }

    #[Test]
    public function it_preserves_an_outer_transaction_when_relationship_sync_fails(): void
    {
        $parent = RelationParent::create([
            'name' => 'Before',
            'children' => [['name' => 'Existing']],
        ]);
        $child = $parent->children()->firstOrFail();

        $parent->getConnection()->transaction(function () use ($parent, $child): void {
            try {
                $parent->update([
                    'name' => 'Inside nested transaction',
                    'children' => [
                        ['id' => $child->id, 'name' => 'Changed'],
                        ['id' => 999999, 'name' => 'Invalid'],
                    ],
                ]);
                self::fail('Expected relationship synchronization to fail.');
            } catch (InvalidArgumentException) {
                // The nested transaction must roll back without aborting the outer transaction.
            }

            $parent->update(['name' => 'Outer transaction continues']);
        });

        self::assertSame('Outer transaction continues', $parent->fresh()->name);
        self::assertSame('Existing', $child->fresh()->name);
    }

}
