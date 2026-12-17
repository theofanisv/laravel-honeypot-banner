<?php

namespace Theograms\HoneypotBanner\Commands;

use Illuminate\Console\Command;
use Theograms\HoneypotBanner\HoneypotBanner;

class UnbanCommand extends Command
{
    protected $signature = 'honeypot:unban {ip : The IP address to let back in}';

    protected $description = 'Lift the ban of an IP address and forget its honeypot hits';

    public function handle(HoneypotBanner $banner): int
    {
        $ip = $this->argument('ip');

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $this->error("{$ip} is not an IP address.");

            return self::FAILURE;
        }

        $banner->unban($ip)
            ? $this->info("{$ip} is no longer banned.")
            : $this->line("{$ip} was not banned.");

        return self::SUCCESS;
    }
}
