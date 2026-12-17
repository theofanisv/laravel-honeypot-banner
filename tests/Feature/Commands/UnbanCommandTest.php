<?php

use Theograms\HoneypotBanner\Tests\TestCase;

it('lifts the ban of an IP and deletes its record', function () {
    $visitor = $this->ban(TestCase::VISITOR);

    $this->artisan('honeypot:unban', ['ip' => TestCase::VISITOR])->assertSuccessful();

    $this->assertDatabaseCount('honeypot_bans', 0);
    $visitor->get('/guarded')->assertOk();
});

it('forgets the hits of an IP that is not banned yet', function () {
    $visitor = $this->visitingFrom(TestCase::VISITOR);
    $visitor->get('/.env')->assertNotFound();
    $visitor->get('/.git/config')->assertNotFound();

    $this->artisan('honeypot:unban', ['ip' => TestCase::VISITOR])->assertSuccessful();

    $visitor->get('/.aws/credentials')->assertNotFound();
    $this->assertDatabaseCount('honeypot_bans', 0);
});

it('fails for a value that is not an IP address', function () {
    $this->artisan('honeypot:unban', ['ip' => 'not-an-ip'])->assertFailed();
});
