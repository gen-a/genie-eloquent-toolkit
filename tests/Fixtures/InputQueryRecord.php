<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class InputQueryRecord extends Model
{
    protected $table = 'input_query_records';

    protected $guarded = [];

    public $timestamps = false;
}
