<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    public function test_every_api_operation_is_documented(): void
    {
        $guide = file_get_contents(base_path('API.md'));
        preg_match_all('/^\| `([A-Z]+ \/api\/v1\/[^`]+)`/m', $guide, $matches);
        $actual = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $actual[] = $method.' /'.$route->uri();
            }
        }
        $this->assertEqualsCanonicalizing($actual, $matches[1]);
    }
}
