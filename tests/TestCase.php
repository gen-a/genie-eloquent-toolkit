<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests;

use Orchestra\Testbench\TestCase as OrchestraTestCase;

require_once __DIR__ . '/Fixtures/RelationModels.php';
require_once __DIR__ . '/Fixtures/SiblingModels.php';
require_once __DIR__ . '/Fixtures/PositionModels.php';
require_once __DIR__ . '/Fixtures/ComplexQueryRecord.php';
require_once __DIR__ . '/Fixtures/InputQueryRecord.php';
require_once __DIR__ . '/Fixtures/FullTextSearchRecord.php';
require_once __DIR__ . '/Fixtures/BbcTextRecord.php';

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [\Genie\EloquentToolkit\ServiceProvider::class];
    }
}
