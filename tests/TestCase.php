<?php

namespace Baseline\Backpack\Tests;

use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base test case: a bare Laravel app (Testbench) with the package's tenant config.
 * Add the service provider in a test that needs it by overriding getPackageProviders().
 */
abstract class TestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('tenant', require __DIR__ . '/../src/config/tenant.php');
    }
}
