<?php

use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\User;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/**
 * Signed-in routes that members may use. Every other authenticated API route must be super admin only.
 *
 * @var list<string>
 */
const MEMBER_ROUTES = [
    'GET api/user',
    'PUT api/user',
    'PUT|POST api/user/profile',
    'PUT api/user/password',
    'POST api/logout',
    'GET api/tokens',
    'POST api/tokens',
    'DELETE api/tokens/{tokenId}',
    'DELETE api/tokens',
    'GET api/payments',
    'GET api/payments/{payment}',
    'POST api/self-declarations',
    'GET api/user/self-declaration',
    'GET api/user/self-declarations/{selfDeclaration}/form',
    'GET api/user/certificate-signatories',
    'GET api/user/id-card',
    'GET api/user/registration-form',
    'POST api/events/{event}/register',
    'DELETE api/events/{event}/register',
];

/**
 * @return list<RoutingRoute>
 */
function authenticatedApiRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'api/'))
        ->filter(fn (RoutingRoute $route) => in_array('auth:sanctum', $route->gatherMiddleware(), true))
        ->values()
        ->all();
}

function routeKey(RoutingRoute $route): string
{
    $methods = array_values(array_diff($route->methods(), ['HEAD']));

    return implode('|', $methods).' '.$route->uri();
}

function isSuperAdminRoute(RoutingRoute $route): bool
{
    return in_array('super_admin', $route->gatherMiddleware(), true);
}

/**
 * Fill route parameters with an id that does not exist.
 */
function routeUrl(RoutingRoute $route): string
{
    return '/'.preg_replace('/\{[^}]+\}/', '999999', $route->uri());
}

it('protects every signed-in api route that is not a member route with super_admin', function () {
    $unprotected = collect(authenticatedApiRoutes())
        ->reject(fn (RoutingRoute $route) => isSuperAdminRoute($route))
        ->map(fn (RoutingRoute $route) => routeKey($route))
        ->reject(fn (string $key) => in_array($key, MEMBER_ROUTES, true))
        ->values()
        ->all();

    expect($unprotected)->toBe([], 'Add the super_admin middleware to these routes, or list them in MEMBER_ROUTES if members may use them.');
});

it('keeps member routes open to members', function () {
    $adminOnlyMemberRoutes = collect(authenticatedApiRoutes())
        ->filter(fn (RoutingRoute $route) => in_array(routeKey($route), MEMBER_ROUTES, true))
        ->filter(fn (RoutingRoute $route) => isSuperAdminRoute($route))
        ->map(fn (RoutingRoute $route) => routeKey($route))
        ->values()
        ->all();

    expect($adminOnlyMemberRoutes)->toBe([]);
});

it('returns 403 from every super admin route for a member and 401 for a guest', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $member = User::factory()->member()->create();
    $routes = collect(authenticatedApiRoutes())->filter(fn (RoutingRoute $route) => isSuperAdminRoute($route));

    expect($routes->count())->toBeGreaterThan(80);

    foreach ($routes as $route) {
        $method = strtolower(array_values(array_diff($route->methods(), ['HEAD']))[0]);
        $url = routeUrl($route);

        $this->app['auth']->forgetGuards();
        $this->json($method, $url)->assertUnauthorized();

        $this->actingAs($member, 'sanctum')
            ->json($method, $url)
            ->assertForbidden()
            ->assertJsonPath('message', 'Unauthorized action.');
    }
});

it('lets a super admin through the middleware', function () {
    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/membership-applications/summary')
        ->assertSuccessful();
});

it('lets a member list their own payments but not the payment summary', function () {
    $member = User::factory()->member()->create(['member_id' => 'G-2012-0001']);

    $this->actingAs($member, 'sanctum')->getJson('/api/payments')->assertSuccessful();
    $this->actingAs($member, 'sanctum')->getJson('/api/payments/summary')->assertForbidden();
});

it('runs the super admin check after authentication and before route model binding', function () {
    $priority = app(Kernel::class)->getMiddlewarePriority();
    $position = array_search(EnsureSuperAdmin::class, $priority, true);

    expect($position)->toBeInt()
        ->toBeGreaterThan(array_search(AuthenticatesRequests::class, $priority, true))
        ->toBeLessThan(array_search(SubstituteBindings::class, $priority, true));
});
