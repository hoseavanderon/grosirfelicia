<?php

namespace App\Http\Middleware;

use App\Services\PendingMigrationRunner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RunPendingMigrations
{
    public function __construct(
        private readonly PendingMigrationRunner $migrations,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->runningUnitTests()) {
            $this->migrations->run();
        }

        return $next($request);
    }
}
