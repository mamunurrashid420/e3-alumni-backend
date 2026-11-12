<?php

use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: ['throttle:api']);
        $middleware->alias(['super_admin' => EnsureSuperAdmin::class]);
        // Check the role before route model binding, so non-admins get 403 rather than 404 for missing records.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureSuperAdmin::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Return JSON responses for API routes when authentication fails
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Unauthenticated.',
                ], 401);
            }
        });

        // Ensure all API exceptions return JSON with a clear message
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }
            // Let Laravel handle validation errors (422 + errors array)
            if ($e instanceof ValidationException) {
                return null;
            }
            $message = $e instanceof HttpException
                ? $e->getMessage()
                : (config('app.debug') ? $e->getMessage() : 'An error occurred. Please try again.');
            $status = $e instanceof HttpException
                ? $e->getStatusCode()
                : 500;

            return response()->json([
                'message' => $message ?: 'An error occurred. Please try again.',
            ], $status);
        });
    })->create();
