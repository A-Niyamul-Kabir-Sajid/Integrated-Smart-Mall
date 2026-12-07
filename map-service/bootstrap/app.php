<?php

use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\AuthenticateEmbedSession;
use App\Http\Middleware\AuthorizeMapViewerOrAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'api.key' => AuthenticateApiKey::class,
            'embed.session' => AuthenticateEmbedSession::class,
            'viewer.or.auth' => AuthorizeMapViewerOrAdmin::class,
        ]);
        $middleware->prependToPriorityList(SubstituteBindings::class, AuthenticateApiKey::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, AuthenticateEmbedSession::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, AuthorizeMapViewerOrAdmin::class);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->expectsJson() ? null : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
