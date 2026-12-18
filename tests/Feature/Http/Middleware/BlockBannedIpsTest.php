<?php

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Auth;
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

it('lets a request from a banned IP through when it is signed in on a listed guard', function () {
    $this->addTokenGuard('api', 'the-token');
    config(['honeypot-banner.guards' => ['api']]);
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->withToken('the-token')->get('/guarded')->assertOk();
});

it('refuses a request from a banned IP that is not signed in on a listed guard', function (array $guards, array $headers) {
    $this->addTokenGuard('api', 'the-token');
    config(['honeypot-banner.guards' => $guards]);
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->withHeaders($headers)->get('/guarded')->assertForbidden();
})->with([
    'no token' => [['api'], []],
    'a wrong token' => [['api'], ['Authorization' => 'Bearer a-guess']],
    'the right token of a guard that is not listed' => [[], ['Authorization' => 'Bearer the-token']],
]);

it('refuses a banned IP signed in on the default guard when the listed guard name is empty', function () {
    config(['honeypot-banner.guards' => ['']]);
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->actingAs(new GenericUser(['id' => 1]))->get('/guarded')->assertForbidden();
});

it('refuses a banned IP and reports the failure when a listed guard cannot answer', function () {
    Auth::viaRequest('broken', fn () => throw new RuntimeException('The guard is down.'));
    config(['auth.guards.broken' => ['driver' => 'broken'], 'honeypot-banner.guards' => ['broken']]);
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported) {
        $reported[] = $e->getMessage();

        return false;
    });
    $visitor = $this->ban(TestCase::VISITOR);

    $visitor->get('/guarded')->assertForbidden();

    expect($reported)->toBe(['The guard is down.']);
});
