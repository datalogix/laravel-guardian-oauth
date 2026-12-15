<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Http;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Http\Middleware\SetUpFortress;
use Datalogix\Guardian\Http\Middleware\ThrottleRequests;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], oauthConnections: true)),
        Fortress::make()->admin()->plugin(OAuthPlugin::make(providers: ['github'])),
    ]);
});

test('each page of each fortress counts its own requests', function () {
    $prefixes = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route) => $route->gatherMiddleware())
        ->filter(fn (array $middleware) => collect($middleware)->contains(fn ($name) => is_string($name) && Str::startsWith($name, SetUpFortress::class)))
        ->flatten()
        ->filter(fn ($middleware) => is_string($middleware) && Str::startsWith($middleware, ['throttle:', ThrottleRequests::class.':']))
        ->map(fn (string $middleware) => explode(',', $middleware)[2] ?? null)
        ->unique()
        ->values();

    expect($prefixes->all())
        ->not->toContain(null)
        ->toContain('guardian:default:oauth:')
        ->toContain('guardian:admin:oauth:')
        ->toContain('guardian:default:oauth-connections:');
});
