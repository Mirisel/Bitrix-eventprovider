<?php

namespace Rtk33\Eventprovider;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Web\HttpClient;

class Notifier
{
    public const MODULE_ID = 'rtk33.eventprovider';
    public const THROTTLE_SECONDS = 3600;

    public static function dead(string $url, int $attempts): void
    {
        $last = (int)Option::get(self::MODULE_ID, 'LAST_DEAD_ALERT', '0');
        if (time() - $last < self::THROTTLE_SECONDS) {
            Logger::write('dead alert throttled: ' . $url);
            return;
        }
        Option::set(self::MODULE_ID, 'LAST_DEAD_ALERT', (string)time());

        self::notifyAdmins($url, $attempts);
        self::notifyMessenger($url, $attempts);
    }

    private static function notifyAdmins(string $url, int $attempts): void
    {
        try {
            if (!Loader::includeModule('im')) {
                return;
            }
            $message = '[b]rtk33.eventprovider:[/b] событие перешло в DLQ после '
                . $attempts . " попыток: [url=" . $url . ']' . $url . '[/url]. '
                . 'Мост недоступен более 8 часов?';
            $tag = 'RTK33_DLQ_' . time();
            $option = (string)Option::get(self::MODULE_ID, 'ADMIN_IDS', '');
            $adminIds = array_filter(array_map('intval', explode(',', $option)));
            foreach ($adminIds as $adminId) {
                \CIMNotify::Add([
                    'TO_USER_ID' => $adminId,
                    'FROM_USER_ID' => 0,
                    'NOTIFY_TYPE' => IM_NOTIFY_SYSTEM,
                    'NOTIFY_MODULE' => self::MODULE_ID,
                    'NOTIFY_EVENT' => 'dlq_alert',
                    'NOTIFY_TAG' => $tag . '_' . $adminId,
                    'NOTIFY_MESSAGE' => $message,
                ]);
            }
        } catch (\Throwable $e) {
            Logger::write('notifyAdmins failed: ' . $e->getMessage());
        }
    }

    private static function notifyMessenger(string $url, int $attempts): void
    {
        try {
            $baseUrl = (string)Option::get(self::MODULE_ID, 'MESSENGER_URL', '');
            $chatId = (string)Option::get(self::MODULE_ID, 'MESSENGER_CHAT_ID', '');
            if ($baseUrl === '' || $chatId === '') {
                return;
            }
            $msg = "rtk33.eventprovider: DLQ - событие dead после {$attempts} попыток: {$url}. Мост недоступен более 8 часов?";
            $http = new HttpClient(['socketTimeout' => 3, 'streamTimeout' => 5]);
            $http->get($baseUrl . '/send_msg.php?' . http_build_query(['msg' => $msg, 'chat_id' => $chatId]));
            Logger::write('dead alert sent: messenger status=' . $http->getStatus());
        } catch (\Throwable $e) {
            Logger::write('notifyMessenger failed: ' . $e->getMessage());
        }
    }
}
