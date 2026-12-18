<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Support\ArrivalWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ArrivalSettingsController
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => ['duration_days' => ArrivalWindow::current($request)->days]]);
    }

    public function update(Request $request): JsonResponse
    {
        $request->validate(['duration_days' => ['required', 'integer', 'between:1,365']]);
        $days = $request->integer('duration_days');
        abort_unless(Schema::hasTable('arrival_settings'), 503, 'Run the arrival settings migration before saving changes.');
        DB::table('arrival_settings')->updateOrInsert(['id' => 1], ['duration_days' => $days]);

        return response()->json(['data' => ['duration_days' => $days]]);
    }
}
