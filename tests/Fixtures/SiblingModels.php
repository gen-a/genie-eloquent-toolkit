<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Fixtures;

use Genie\EloquentToolkit\Concerns\HasSiblings;
use Illuminate\Database\Eloquent\Model;

class SiblingRecord extends Model
{
    use HasSiblings;

    protected $table = 'sibling_records';

    protected $guarded = [];

    protected array $siblingOrderToAttributeMap = [];
}
