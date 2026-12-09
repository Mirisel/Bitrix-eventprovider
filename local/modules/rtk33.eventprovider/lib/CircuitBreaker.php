<?php

namespace Rtk33\Eventprovider;

class CircuitBreaker
{
    public const FAILURE_THRESHOLD = 3;
    public const OPEN_SECONDS = 60;

    public static function isOpen(): bool
    {
        $data = self::read();
        return isset($data['open_until']) && (int)$data['open_until'] > time();
    }

    public static function recordFailure(): void
    {
        $data = self::read();
        $fails = (int)($data['fails'] ?? 0) + 1;
        $out = ['fails' => $fails];
        if ($fails >= self::FAILURE_THRESHOLD) {
            $out['open_until'] = time() + self::OPEN_SECONDS;
        }
        self::write($out);
    }

    public static function recordSuccess(): void
    {
        self::write(['fails' => 0]);
    }

    private static function file(): string
    {
        return ($_SERVER['DOCUMENT_ROOT'] ?? '/home/bitrix/www') . '/local/logs/rtk33_evqueue.circuit';
    }

    private static function read(): array
    {
        $file = self::file();
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private static function write(array $data): void
    {
        $file = self::file();
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($file, json_encode($data), LOCK_EX);
    }
}
