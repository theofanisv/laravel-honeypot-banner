<?php

use Theograms\HoneypotBanner\Tests\TestCase;

it('refuses a banned IP with an empty 403 on a route that uses the middleware', function () {
    $visitor = $this->ban(TestCase::VISITOR);

    $response = $visitor->get('/guarded');

    $response->assertForbidden();
    expect($response->getContent())->toBe('');
});

it('lets a banned IP reach the routes without the middleware when blocking is not global', function () {
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->get('/open')->assertOk();
});

it('lets the IPs that are not banned through', function () {
    $this->ban(TestCase::VISITOR);

    $this->visitingFrom('203.0.113.8')->get('/guarded')->assertOk();
});
