<?php

namespace App\Support;

class Money
{
    public static function format(string|float|int $amount): string
    {
        return config('shop.currency', 'INR') . ' ' . number_format((float) $amount, 2);
    }
}
