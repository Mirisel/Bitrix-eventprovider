<?php

namespace Rtk33\Eventprovider;

class Logger
{
    public static function write(string $message): void
    {
        $dir = ($_SERVER['DOCUMENT_ROOT'] ?? '/home/bitrix/www') . '/local/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $dir . '/rtk33_eventprovider.log',
            date('Y-m-d H:i:s') . ' ' . $message . PHP_EOL,
            FILE_APPEND
        );
    }
}
