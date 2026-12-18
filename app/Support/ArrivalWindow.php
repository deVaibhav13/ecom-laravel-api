<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final readonly class ArrivalWindow
{
    public CarbonImmutable $cutoff;

    private function __construct(public int $days, public CarbonImmutable $now)
    {
        $this->cutoff = $now->subDays($days);
    }

    // Share one clock and one settings lookup across all cards in this response.
    public static function current(Request $request): self
    {
        if (! $request->attributes->has(self::class)) {
            // A deployment may start serving catalog traffic before the migration runs.
            $days = Schema::hasTable('arrival_settings')
                ? DB::table('arrival_settings')->where('id', 1)->value('duration_days')
                : null;
            $request->attributes->set(self::class, new self((int) ($days ?? 14), now()->toImmutable()->startOfSecond()));
        }

        return $request->attributes->get(self::class);
    }

    public function includes(?CarbonInterface $created): bool
    {
        return $created !== null && $created->gt($this->cutoff) && $created->lte($this->now);
    }
}
