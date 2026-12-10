<?php
namespace Core;

/** Talks to the local Node checker service (control API on 127.0.0.1). */
class Checker {
    /**
     * @return array|null Decoded JSON response, or null if the service can't be reached.
     */
    public static function call(string $method, string $path, ?array $payload = null, int $timeout = 5): ?array {
        $port = (int)(Config::get('monitor.port') ?: 3000);
        $ch = curl_init("http://127.0.0.1:{$port}{$path}");
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => $timeout,
        ];
        if ($payload !== null || $method === 'POST') {
            $options[CURLOPT_POSTFIELDS] = json_encode($payload ?? new \stdClass());
        }
        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $error = curl_error($ch);

        if ($body === false || $error) {
            Logger::getInstance()->error("Checker {$method} {$path} failed: " . $error);
            return null;
        }
        $decoded = json_decode((string)$body, true);
        return is_array($decoded) ? $decoded : null;
    }

    public static function start(int $id): void {
        self::call('POST', '/api/monitors/start', ['monitorId' => $id]);
    }

    public static function stop(int $id): void {
        self::call('POST', '/api/monitors/stop', ['monitorId' => $id]);
    }
}
