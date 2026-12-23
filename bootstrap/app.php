<?php

use App\Exceptions\CartException;
use App\Exceptions\ContributionException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\OrderIssueException;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\StoreCreditException;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsSuperAdmin;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a load balancer (Render): trust it for the real client IP and https.
        $middleware->trustProxies(at: '*');

        // An API-only app has no login page to send guests to. Without this, a guest request
        // that does not ask for JSON (a browser, curl) tried to redirect to a route named
        // "login", which does not exist, and failed with a 500 instead of answering 401.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'super_admin' => EnsureUserIsSuperAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (CartException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors,
            ], 422);
        });

        $exceptions->render(function (ContributionException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['plan' => [$e->getMessage()]],
            ], 422);
        });

        $exceptions->render(function (OrderIssueException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['issue' => [$e->getMessage()]],
            ], 422);
        });

        $exceptions->render(function (StoreCreditException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['amount_kobo' => [$e->getMessage()]],
            ], 422);
        });

        // The customer-safe wording only; the real reason is in the log.
        $exceptions->render(function (PaymentGatewayException $e) {
            return response()->json([
                'message' => $e->customerMessage(),
            ], 502);
        });

        $exceptions->render(function (InvalidOrderTransitionException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'You need to sign in to continue.'], 401);
            }

            return null;
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $e->getMessage() ?: 'This action is not allowed.'], 403);
            }

            return null;
        });
    })->create();
