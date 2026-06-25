<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShiprocketApiClient
{
    private const TOKEN_CACHE_KEY = 'shiprocket.api_token';

    /**
     * @return array<string, mixed>
     */
    public function orders(array $query = []): array
    {
        return $this->request()->get('orders', $query)->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function trackByAwb(string $awbCode): array
    {
        return $this->request()
            ->get('courier/track/awb/'.rawurlencode($awbCode))
            ->throw()
            ->json();
    }

    public function configured(): bool
    {
        return $this->credential('email') !== '' && $this->credential('password') !== '';
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.shiprocket.base_url'), '/').'/')
            ->acceptJson()
            ->asJson()
            ->withToken($this->token())
            ->timeout(30)
            ->retry(2, 500, throw: false);
    }

    private function token(): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('Shiprocket API credentials are not configured.');
        }

        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addDays(9), function (): string {
            $response = Http::baseUrl(rtrim((string) config('services.shiprocket.base_url'), '/').'/')
                ->acceptJson()
                ->asJson()
                ->timeout(30)
                ->post('auth/login', [
                    'email' => $this->credential('email'),
                    'password' => $this->credential('password'),
                ])
                ->throw()
                ->json();

            $token = data_get($response, 'token');

            if (! is_string($token) || $token === '') {
                throw new RuntimeException('Shiprocket authentication did not return a token.');
            }

            return $token;
        });
    }

    private function credential(string $key): string
    {
        $value = config('services.shiprocket.'.$key);

        return is_string($value) ? trim($value) : '';
    }
}
