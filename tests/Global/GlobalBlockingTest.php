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

it('lets a request from a banned IP through when it is signed in on a listed guard', function () {
    $this->addTokenGuard('api', 'the-token');
    config(['honeypot-banner.guards' => ['api']]);
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->withToken('the-token')->get('/open')->assertOk();
});

it('refuses a request from a banned IP that sends a wrong token for a listed guard', function () {
    $this->addTokenGuard('api', 'the-token');
    config(['honeypot-banner.guards' => ['api']]);
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->withToken('a-guess')->get('/open')->assertForbidden();
});
