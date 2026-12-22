<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Fixtures;

use Genie\EloquentToolkit\Concerns\HasRelations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RelationParent extends Model
{
    use HasRelations;

    protected $table = 'relation_parents';

    protected $guarded = [];

    protected array $syncRelations = ['profile', 'children', 'tags'];

    protected array $inputMap = ['profile_data' => 'profile'];

    public function profile(): HasOne
    {
        return $this->hasOne(RelationProfile::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(RelationChild::class, 'parent_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RelationTag::class, 'relation_parent_tag', 'parent_id', 'tag_id');
    }
}

class RelationProfile extends Model
{
    protected $table = 'relation_profiles';

    protected $guarded = [];
}

class RelationChild extends Model
{
    protected $table = 'relation_children';

    protected $guarded = [];
}

class RelationTag extends Model
{
    protected $table = 'relation_tags';

    protected $guarded = [];
}


class SoftRelationParent extends Model
{
    use HasRelations;

    protected $table = 'relation_parents';

    protected $guarded = [];

    protected array $syncRelations = ['softChildren'];

    public function softChildren(): HasMany
    {
        return $this->hasMany(SoftRelationChild::class, 'parent_id');
    }
}

class SoftRelationChild extends Model
{
    use \Illuminate\Database\Eloquent\SoftDeletes;

    protected $table = 'relation_soft_children';

    protected $guarded = [];
}
