<?php

namespace Theograms\HoneypotBanner\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An IP that was banned, with the honeypot requests that got it banned.
 *
 * @property string $ip
 * @property list<array{method: string, path: string, at: string}> $hits
 * @property string|null $user_agent
 */
class HoneypotBan extends Model
{
    protected $guarded = [];

    protected $casts = [
        'hits' => 'array',
    ];
}
