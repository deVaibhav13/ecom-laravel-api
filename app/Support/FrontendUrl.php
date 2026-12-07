<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;

class FrontendUrl
{
    // Which frontend app a user belongs to
    public static function panelFor(User $user): string
    {
        return match ($user->role) {
            UserRole::Vendor => 'vendor',
            UserRole::SuperAdmin => 'admin',
            default => 'website',
        };
    }

    public static function to(string $panel, string $pathKey, array $params = [], array $query = []): string
    {
        $path = (string) config("frontend.paths.{$pathKey}", '/');

        foreach ($params as $name => $value) {
            $path = str_replace('{' . $name . '}', (string) $value, $path);
        }

        $url = rtrim((string) config("frontend.{$panel}"), '/') . '/' . ltrim($path, '/');

        return $query ? $url . '?' . http_build_query($query) : $url;
    }
}
