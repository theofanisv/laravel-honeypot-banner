<?php

namespace Theograms\HoneypotBanner\Tests\Support;

use Illuminate\Cache\ArrayStore;
use RuntimeException;

/**
 * A store that cannot be read, like a cache server that is down.
 */
class FailingStore extends ArrayStore
{
    public function get($key)
    {
        throw new RuntimeException('The cache is down.');
    }
}
