<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Fixtures;

use Genie\EloquentToolkit\Concerns\HasPosition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PositionRecord extends Model
{
    use HasPosition;

    protected $table = 'position_records';

    protected $guarded = [];

    protected string|array $positionGroup = 'group_id';
}

class MultiGroupPositionRecord extends Model
{
    use HasPosition;

    protected $table = 'multi_group_position_records';

    protected $guarded = [];

    protected array $positionGroup = ['group_id', 'parent_id'];
}


class SoftDeletePositionRecord extends Model
{
    use HasPosition;
    use SoftDeletes;

    protected $table = 'soft_delete_position_records';

    protected $guarded = [];

    protected string|array $positionGroup = 'group_id';
}
