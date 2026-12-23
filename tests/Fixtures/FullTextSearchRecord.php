<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Fixtures;

use Genie\EloquentToolkit\Concerns\HasFullTextSearch;
use Illuminate\Database\Eloquent\Model;

class FullTextSearchRecord extends Model
{
    use HasFullTextSearch;

    public $timestamps = false;

    protected $table = 'full_text_search_records';

    protected $guarded = [];

    /** @var array<string> */
    protected array $searchable = ['title', 'description'];

    /**
     * Exposes wildcard conversion for focused unit tests.
     */
    public function convertSearchTerm(string $term): string
    {
        return $this->fullTextWildcards($term);
    }
}
