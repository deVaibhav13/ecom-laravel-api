<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            $days = DB::table('arrival_settings')->where('id', 1)->soleValue('duration_days');
            $request->attributes->set(self::class, new self((int) $days, now()->toImmutable()->startOfSecond()));
        }

        return $request->attributes->get(self::class);
    }

    public function includes(?CarbonInterface $created): bool
    {
        return $created !== null && $created->gt($this->cutoff) && $created->lte($this->now);
    }
}
