<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Fixtures;

use Genie\EloquentToolkit\Concerns\HasBbcText;
use Illuminate\Database\Eloquent\Model;

class BbcTextRecord extends Model
{
    use HasBbcText;

    public function toPlainText(string $source): string
    {
        return $this->clearBbc($source);
    }

    public function toHtml(string $source): string
    {
        return $this->bbcToHtml($source);
    }
}
