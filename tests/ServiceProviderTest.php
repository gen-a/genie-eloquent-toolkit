<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests;

use PHPUnit\Framework\Attributes\Test;

class ServiceProviderTest extends TestCase
{
    #[Test]
    public function it_merges_the_default_configuration(): void
    {
        self::assertTrue(config('eloquent-toolkit.enabled'));
    }
}
