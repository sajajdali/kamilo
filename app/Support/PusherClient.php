<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Minimal Pusher Channels HTTP client (trigger + private-channel auth),
 * so no extra composer package is needed.
 */
class PusherClient
{
    public static function configured(): bool
    {
        $c = config('incoming-calls.pusher');

        return !empty($c['app_id']) && !empty($c['key']) && !empty($c['secret']);
    }

    public static function trigger(string $channel, string $event, array $data): bool
    {
        if (!self::configured()) {
            return false;
        }
        $c = config('incoming-calls.pusher');
        $path = '/apps/' . $c['app_id'] . '/events';
        $body = json_encode([
            'name' => $event,
            'channels' => [$channel],
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
        ], JSON_UNESCAPED_UNICODE);

        $query = [
            'auth_key' => $c['key'],
            'auth_timestamp' => (string) time(),
            'auth_version' => '1.0',
            'body_md5' => md5($body),
        ];
        ksort($query);
        $qs = http_build_query($query);
        $query['auth_signature'] = hash_hmac('sha256', "POST\n{$path}\n{$qs}", $c['secret']);

        try {
            $res = Http::timeout(4)
                ->withBody($body, 'application/json')
                ->post(self::baseUrl() . $path . '?' . http_build_query($query));
            if (!$res->successful()) {
                Log::warning('pusher trigger failed', ['status' => $res->status(), 'body' => mb_substr($res->body(), 0, 300)]);
            }

            return $res->successful();
        } catch (\Throwable $e) {
            Log::warning('pusher trigger error: ' . $e->getMessage());

            return false;
        }
    }

    /** Signature for pusher-js private channel subscription. */
    public static function authorize(string $socketId, string $channel): string
    {
        $c = config('incoming-calls.pusher');

        return $c['key'] . ':' . hash_hmac('sha256', $socketId . ':' . $channel, $c['secret']);
    }

    private static function baseUrl(): string
    {
        $c = config('incoming-calls.pusher');
        if (!empty($c['host'])) {
            $port = !empty($c['port']) ? ':' . $c['port'] : '';

            return ($c['scheme'] ?: 'https') . '://' . $c['host'] . $port;
        }

        return 'https://api-' . ($c['cluster'] ?: 'mt1') . '.pusher.com';
    }
}
