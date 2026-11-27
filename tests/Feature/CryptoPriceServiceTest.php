<?php

namespace Tests\Feature;

use App\Services\CryptoPriceService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CryptoPriceServiceTest extends TestCase
{
    public function test_it_falls_back_to_coincap_and_caches_prices_when_coingecko_is_rate_limited(): void
    {
        Cache::flush();

        Http::fake([
            'api.coingecko.com/*' => Http::response(['status' => ['error_code' => 429]], 429),
            'api.coincap.io/*' => Http::response([], 503),
            'api.coinbase.com/v2/prices/BTC-USD/spot' => Http::response([
                'data' => ['amount' => '68000.25'],
            ]),
            'api.coinbase.com/v2/prices/ETH-USD/spot' => Http::response([
                'data' => ['amount' => '3500.50'],
            ]),
        ]);

        $service = new CryptoPriceService();
        $expected = ['bitcoin' => 68000.25, 'ethereum' => 3500.5];

        $this->assertSame($expected, $service->getUsdPrices());
        $this->assertSame($expected, $service->getUsdPrices());
        Http::assertSentCount(4);
    }
}
