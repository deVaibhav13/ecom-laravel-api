<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontConnectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_can_preflight_bearer_and_ngrok_headers(): void
    {
        $origin = 'https://prernaingale501-bit.github.io';
        $this->options('/api/v1/cart/items', [], [
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization,content-type,ngrok-skip-browser-warning',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeader('Access-Control-Allow-Headers', 'authorization,content-type,ngrok-skip-browser-warning');
        $this->getJson('/api/v1/health', ['Origin' => $origin])->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', $origin)->assertJsonPath('app', config('app.name'));
        $this->getJson('/api/v1/health', ['Origin' => 'https://unrelated.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_local_https_proxy_generates_secure_catalog_links(): void
    {
        $this->getJson('http://store.example/api/v1/products', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()->assertJsonPath('meta.path', 'https://store.example/api/v1/products');
    }
}
