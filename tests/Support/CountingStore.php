<?php

namespace Theograms\HoneypotBanner\Tests\Support;

use Illuminate\Cache\ArrayStore;

/**
 * An in-memory store that counts what is asked of it.
 */
class CountingStore extends ArrayStore
{
    public int $reads = 0;

    public int $writes = 0;

    public function get($key)
    {
        $this->reads++;

        return parent::get($key);
    }

    public function put($key, $value, $seconds)
    {
        $this->writes++;

        return parent::put($key, $value, $seconds);
    }
}
