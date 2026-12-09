<?php

namespace Rtk33\Eventprovider;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Rest\Event\ProviderInterface;
use Bitrix\Rest\Event\ProviderOAuth;
use Bitrix\Rest\Event\Sender;

class EventProvider extends ProviderOAuth implements ProviderInterface
{
    public const MODULE_ID = 'rtk33.eventprovider';

    public static function onEventManagerInitialize(): void
    {
        Sender::setProvider(static::instance());
    }

    public function send(array $queryData)
    {
        foreach (array_keys($queryData) as $key) {
            $item = $queryData[$key];
            $url = $item['query']['QUERY_URL'] ?? '';
            if ($url === '' || !$this->isAllowed($url)) {
                continue;
            }
            unset($queryData[$key]);
            $data = $item['query']['QUERY_DATA'] ?? [];
            if (CircuitBreaker::isOpen()) {
                QueueTable::push($url, $item['query']);
                Logger::write('circuit open, queued: ' . $url . ' event=' . ($data['event'] ?? '-'));
                continue;
            }
            if (self::post($url, $data)) {
                CircuitBreaker::recordSuccess();
                Logger::write('direct ok: ' . $url . ' event=' . ($data['event'] ?? '-'));
            } else {
                CircuitBreaker::recordFailure();
                QueueTable::push($url, $item['query']);
                Logger::write('direct fail, queued: ' . $url . ' event=' . ($data['event'] ?? '-'));
            }
        }

        if (count($queryData) > 0) {
            try {
                parent::send(array_values($queryData));
            } catch (\Throwable $e) {
                Logger::write('parent send failed: ' . $e->getMessage());
            }
        }
    }

    public static function post(string $url, array $data): bool
    {
        $http = new HttpClient([
            'socketTimeout' => 2,
            'streamTimeout' => 10,
            'redirect' => true,
            'redirectMax' => 3,
        ]);
        try {
            $http->post($url, $data);
            $status = (int)$http->getStatus();
            return $status >= 200 && $status < 300;
        } catch (\Throwable $e) {
            Logger::write('post error ' . $url . ': ' . $e->getMessage());
            return false;
        }
    }

    protected function isAllowed(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return false;
        }
        $option = (string)Option::get(self::MODULE_ID, 'ALLOW_HOSTS', '');
        $allowed = array_filter(array_map('trim', explode(',', $option)));
        return in_array($host, $allowed, true);
    }
}
