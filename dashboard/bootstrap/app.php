<?php

use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\TrustedProxyMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => RoleMiddleware::class]);
        // Append (not `use`): `use` would replace the framework's default
        // global stack (TrimStrings, ConvertEmptyStringsToNull, ...),
        // which broke nullable-integer form fields sent empty (SQLSTATE 22007).
        $middleware->append([
            TrustedProxyMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {})->create();
