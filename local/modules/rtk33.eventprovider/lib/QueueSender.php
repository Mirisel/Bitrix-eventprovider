<?php

namespace Rtk33\Eventprovider;

class QueueSender
{
    public const MAX_ATTEMPTS = 12;
    public const BATCH_LIMIT = 20;
    public const FAIL_BREAK = 3;
    public const DEAD_TTL_DAYS = 7;

    public static function retry(): string
    {
        QueueTable::purgeDead(self::DEAD_TTL_DAYS);

        $rows = QueueTable::fetchDue(self::BATCH_LIMIT);
        $consecutiveFails = 0;

        foreach ($rows as $row) {
            if ($consecutiveFails >= self::FAIL_BREAK) {
                Logger::write('retry batch aborted after ' . $consecutiveFails . ' consecutive fails');
                break;
            }
            $payload = json_decode($row['BODY'], true);
            $data = is_array($payload) ? ($payload['QUERY_DATA'] ?? []) : [];
            if (EventProvider::post($row['URL'], $data)) {
                QueueTable::delete((int)$row['ID']);
                CircuitBreaker::recordSuccess();
                $consecutiveFails = 0;
                Logger::write('retry ok: id=' . $row['ID'] . ' ' . $row['URL']);
                continue;
            }
            $consecutiveFails++;
            CircuitBreaker::recordFailure();
            $attempts = (int)$row['ATTEMPTS'] + 1;
            if ($attempts >= self::MAX_ATTEMPTS) {
                QueueTable::markDead((int)$row['ID'], $attempts);
                Notifier::dead($row['URL'], $attempts);
                Logger::write('retry dead: id=' . $row['ID'] . ' ' . $row['URL']);
            } else {
                QueueTable::markRetry(
                    (int)$row['ID'],
                    $attempts,
                    date('Y-m-d H:i:s', time() + min(30 * (2 ** $attempts), 3600)),
                    'post failed'
                );
            }
        }

        return '';
    }
}
