<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController
{
    public function show(): JsonResponse
    {
        $health = $this->check();

        return response()->json($health, $health['status'] === 'healthy' ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    public function page(): Response
    {
        $health = $this->check();

        return response()->view('welcome', $health, $health['status'] === 'healthy' ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    /** @return array{status: string, app: string, database: string, timestamp: string} */
    private function check(): array
    {
        try {
            DB::connection()->getPdo();
            $connected = true;
        } catch (Throwable) {
            $connected = false;
        }

        return [
            'status' => $connected ? 'healthy' : 'degraded',
            'app' => config('app.name'),
            'database' => $connected ? 'connected' : 'disconnected',
            'timestamp' => now()->toISOString(),
        ];
    }
}
