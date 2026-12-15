<?php

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Http\Middleware\RedirectIfSupabaseAuthenticated;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
        $schedule->command('veyora:cj-sync')->everyThirtyMinutes()->withoutOverlapping();
        $schedule->command('veyora:cj-tracking-sync')->everyThirtyMinutes()->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: ['payments/paystack/webhook']);
        $middleware->alias([
            'supabase.auth' => EnsureSupabaseAuthenticated::class,
            'supabase.guest' => RedirectIfSupabaseAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Register application exception reporting here as the project grows.
    })->create();
