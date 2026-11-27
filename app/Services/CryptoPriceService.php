<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CryptoPriceService
{
    private const CACHE_KEY = 'crypto.usd_prices';
    private const STALE_CACHE_KEY = 'crypto.usd_prices.stale';

    public function getUsdPrices(): array
    {
        $cachedPrices = Cache::get(self::CACHE_KEY);
        if ($cachedPrices !== null) {
            return $cachedPrices;
        }

        $prices = $this->fetchCoinGeckoPrices()
            ?? $this->fetchCoinCapPrices()
            ?? $this->fetchCoinbasePrices();
        if ($prices !== null) {
            Cache::put(self::CACHE_KEY, $prices, now()->addMinutes(5));
            Cache::put(self::STALE_CACHE_KEY, $prices, now()->addDay());

            return $prices;
        }

        $stalePrices = Cache::get(self::STALE_CACHE_KEY);
        if ($stalePrices === null) {
            $legacyPrices = [
                'bitcoin' => Cache::get('btc_price'),
                'ethereum' => Cache::get('eth_price'),
            ];
            $stalePrices = $this->hasValidPrices($legacyPrices) ? $legacyPrices : null;
        }

        if ($stalePrices !== null) {
            Log::warning('Using cached cryptocurrency prices because price providers are unavailable.');
            Cache::put(self::CACHE_KEY, $stalePrices, now()->addMinutes(5));

            return $stalePrices;
        }

        Log::error('All cryptocurrency price providers are unavailable and no cached prices exist.');
        throw new RuntimeException('Cryptocurrency prices are temporarily unavailable.');
    }

    private function fetchCoinGeckoPrices(): ?array
    {
        try {
            $response = Http::timeout(5)->get('https://api.coingecko.com/api/v3/simple/price', [
                'ids' => 'bitcoin,ethereum',
                'vs_currencies' => 'usd',
            ])->throw();

            $data = $response->json();
            if (!is_array($data)) {
                Log::warning('CoinGecko returned an invalid cryptocurrency price response.');

                return null;
            }

            $prices = [
                'bitcoin' => $data['bitcoin']['usd'] ?? null,
                'ethereum' => $data['ethereum']['usd'] ?? null,
            ];

            if ($this->hasValidPrices($prices)) {
                return [
                    'bitcoin' => (float) $prices['bitcoin'],
                    'ethereum' => (float) $prices['ethereum'],
                ];
            }

            Log::warning('CoinGecko returned invalid cryptocurrency prices.');
        } catch (ConnectionException | RequestException $exception) {
            Log::warning('CoinGecko price request failed.', ['exception' => $exception->getMessage()]);
        }

        return null;
    }

    private function fetchCoinCapPrices(): ?array
    {
        try {
            $response = Http::timeout(5)->get('https://api.coincap.io/v2/assets', [
                'ids' => 'bitcoin,ethereum',
            ])->throw();

            $assets = $response->json('data');
            if (!is_array($assets)) {
                Log::warning('CoinCap returned an invalid cryptocurrency price response.');

                return null;
            }

            $prices = [];
            foreach ($assets as $asset) {
                if (isset($asset['id'], $asset['priceUsd'])) {
                    $prices[$asset['id']] = $asset['priceUsd'];
                }
            }

            if ($this->hasValidPrices($prices)) {
                return [
                    'bitcoin' => (float) $prices['bitcoin'],
                    'ethereum' => (float) $prices['ethereum'],
                ];
            }

            Log::warning('CoinCap returned invalid cryptocurrency prices.');
        } catch (ConnectionException | RequestException $exception) {
            Log::warning('CoinCap price request failed.', ['exception' => $exception->getMessage()]);
        }

        return null;
    }

    private function fetchCoinbasePrices(): ?array
    {
        $prices = [];

        foreach (['bitcoin' => 'BTC', 'ethereum' => 'ETH'] as $currency => $symbol) {
            try {
                $response = Http::timeout(5)
                    ->get("https://api.coinbase.com/v2/prices/{$symbol}-USD/spot")
                    ->throw();
                $data = $response->json('data');

                if (!is_array($data) || !isset($data['amount'])) {
                    Log::warning('Coinbase returned an invalid cryptocurrency price response.', [
                        'currency' => $currency,
                    ]);

                    return null;
                }

                $prices[$currency] = $data['amount'];
            } catch (ConnectionException | RequestException $exception) {
                Log::warning('Coinbase price request failed.', [
                    'currency' => $currency,
                    'exception' => $exception->getMessage(),
                ]);

                return null;
            }
        }

        if ($this->hasValidPrices($prices)) {
            return [
                'bitcoin' => (float) $prices['bitcoin'],
                'ethereum' => (float) $prices['ethereum'],
            ];
        }

        Log::warning('Coinbase returned invalid cryptocurrency prices.');

        return null;
    }

    private function hasValidPrices(array $prices): bool
    {
        foreach (['bitcoin', 'ethereum'] as $currency) {
            if (!isset($prices[$currency]) || !is_numeric($prices[$currency]) || (float) $prices[$currency] <= 0) {
                return false;
            }
        }

        return true;
    }
}
