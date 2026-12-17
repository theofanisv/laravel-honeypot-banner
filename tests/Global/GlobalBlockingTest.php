<?php

use Theograms\HoneypotBanner\Tests\TestCase;

it('refuses every request of a banned IP', function (string $path) {
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->get($path)->assertForbidden();
})->with([
    'a route' => '/open',
    'a path with no route' => '/no-such-page',
    'another probe' => '/.env',
]);

it('answers a banned IP with the configured status', function () {
    config(['honeypot-banner.status' => 410]);
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->get('/open')->assertGone();
});

it('lets the IPs that are not banned through', function () {
    $this->ban(TestCase::VISITOR);

    $this->visitingFrom('203.0.113.8')->get('/open')->assertOk();
});

it('lets a banned IP through while the package is disabled', function () {
    $visitor = $this->ban(TestCase::VISITOR);

    config(['honeypot-banner.enabled' => false]);

    $visitor->get('/open')->assertOk();
});
