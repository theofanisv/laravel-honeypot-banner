<?php

namespace Theograms\HoneypotBanner\Tests;

/**
 * The app with `global` on. The provider reads it once, at boot, so it cannot be switched inside a test.
 */
abstract class GlobalTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('honeypot-banner.global', true);
    }
}
