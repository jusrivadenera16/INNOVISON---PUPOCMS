<?php

namespace Tests\Feature;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class EmergencyLoginRateLimitIsolationTest extends TestCase
{
    public function test_emergency_login_steps_have_distinct_rate_limit_keys(): void
    {
        $routeNames = [
            'system-admin.emergency-login.enroll.continue',
            'system-admin.emergency-login.enroll.confirm',
            'system-admin.emergency-login.method.select',
            'system-admin.emergency-login.verify.submit',
            'system-admin.emergency-login.temporary-password.update',
        ];
        $prefixes = [];

        foreach ($routeNames as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $middleware = collect($route->gatherMiddleware())
                ->first(fn ($name) => str_starts_with($name, 'throttle:'));
            $this->assertNotNull($middleware);
            $parts = explode(',', substr($middleware, strlen('throttle:')));
            $this->assertCount(3, $parts);
            $prefixes[] = $parts[2];
        }

        $this->assertCount(count($routeNames), array_unique($prefixes));
    }

    public function test_landing_requests_do_not_consume_emergency_verification_attempts(): void
    {
        $throttle = new ThrottleRequests(new RateLimiter(new Repository(new ArrayStore())));
        $landing = Route::getRoutes()->getByName('landing.doctor-availability');
        $verification = Route::getRoutes()->getByName('system-admin.emergency-login.verify.submit');

        $this->assertContains('throttle:5,15,emergency-mfa-verify:', $verification->gatherMiddleware());

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->assertSame(200, $this->runThrottle($throttle, $landing)->getStatusCode());
        }

        // The first MFA submission from the same IP must still reach its controller.
        $this->assertSame(200, $this->runThrottle($throttle, $verification)->getStatusCode());
    }

    private function runThrottle(ThrottleRequests $throttle, \Illuminate\Routing\Route $route): \Symfony\Component\HttpFoundation\Response
    {
        $request = Request::create('http://127.0.0.1:8000/'.$route->uri(), $route->methods()[0]);
        $request->setRouteResolver(fn () => $route);
        $middleware = collect($route->gatherMiddleware())
            ->first(fn ($name) => str_starts_with($name, 'throttle:'));
        $this->assertNotNull($middleware);
        $arguments = explode(',', substr($middleware, strlen('throttle:')));

        return $throttle->handle($request, fn () => response('ok'), ...$arguments);
    }
}
