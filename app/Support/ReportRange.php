<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

// A date range chosen on a dashboard or report. Days are cut in the shop's timezone.
class ReportRange
{
    public function __construct(public Carbon $start, public Carbon $end, public string $key)
    {
    }

    public static function timezone(): string
    {
        return (string) config('shop.timezone', 'Asia/Kolkata');
    }

    public static function fromRequest(Request $request): self
    {
        $request->validate([
            'range' => ['nullable', 'in:today,yesterday,7d,30d,90d,this_month,last_month,this_year,custom'],
            'from' => ['required_if:range,custom', 'nullable', 'date'],
            'to' => ['required_if:range,custom', 'nullable', 'date', 'after_or_equal:from'],
        ]);

        $tz = self::timezone();
        $now = Carbon::now($tz);
        $key = (string) $request->input('range', '30d');

        [$start, $end] = match ($key) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            '90d' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            'last_month' => [
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'custom' => [
                Carbon::parse($request->input('from'), $tz)->startOfDay(),
                Carbon::parse($request->input('to'), $tz)->endOfDay(),
            ],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        };

        $range = new self($start, $end, $key);

        if ($range->dayCount() > 366) {
            throw ValidationException::withMessages([
                'to' => ['The date range cannot be longer than 366 days.'],
            ]);
        }

        return $range;
    }

    public function dayCount(): int
    {
        return (int) $this->start->copy()->startOfDay()->diffInDays($this->end->copy()->startOfDay()) + 1;
    }

    // The period of the same length right before this one, for "compared with the last period"
    public function previous(): self
    {
        $days = $this->dayCount();
        $end = $this->start->copy()->subDay()->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();

        return new self($start, $end, 'previous');
    }

    // Edges of the range as the database stores dates
    public function dbStart(): Carbon
    {
        return $this->start->copy()->setTimezone(config('app.timezone'));
    }

    public function dbEnd(): Carbon
    {
        return $this->end->copy()->setTimezone(config('app.timezone'));
    }

    // Every day in the range as Y-m-d
    public function days(): array
    {
        $days = [];
        $day = $this->start->copy()->startOfDay();

        while ($day->lte($this->end)) {
            $days[] = $day->format('Y-m-d');
            $day->addDay();
        }

        return $days;
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'from' => $this->start->format('Y-m-d'),
            'to' => $this->end->format('Y-m-d'),
            'days' => $this->dayCount(),
            'timezone' => self::timezone(),
        ];
    }
}
