<?php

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
        // API não tem tela de login: visitante de /api/* não é
        // redirecionado (o padrão tentaria a rota web "login", que não
        // existe aqui, e responderia 500 em vez de 401).
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : '/',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Sem isto, pedido à API sem header Accept: application/json caía
        // no redirect de visitante da web e quebrava com 500, porque esta
        // API não tem rota web de login. Não autenticado é 401, sempre.
        $exceptions->render(
            fn (AuthenticationException $e, Request $request) => $request->is('api/*')
                ? response()->json(['message' => 'Não autenticado.'], 401)
                : null,
        );
    })->create();
