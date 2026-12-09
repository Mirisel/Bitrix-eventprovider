<?php

namespace Rtk33\Eventprovider;

use Bitrix\Main\Application;

class QueueTable
{
    public static function push(string $url, array $queryData): void
    {
        $now = date('Y-m-d H:i:s');
        Application::getConnection()->query(
            'INSERT INTO rtk33_evqueue (URL, BODY, ATTEMPTS, STATUS, NEXT_TRY, CREATED, MODIFIED) VALUES ('
            . "'" . self::esc($url) . "', "
            . "'" . self::esc(json_encode($queryData, JSON_UNESCAPED_UNICODE)) . "', "
            . "0, 'new', "
            . "'" . date('Y-m-d H:i:s', time() + 30) . "', "
            . "'" . $now . "', '" . $now . "')"
        );
    }

    public static function fetchDue(int $limit): array
    {
        return Application::getConnection()->query(
            'SELECT ID, URL, BODY, ATTEMPTS FROM rtk33_evqueue '
            . "WHERE STATUS = 'new' AND NEXT_TRY <= '" . date('Y-m-d H:i:s') . "' "
            . 'ORDER BY ID ASC LIMIT ' . $limit
        )->fetchAll();
    }

    public static function markRetry(int $id, int $attempts, string $nextTry, string $error): void
    {
        Application::getConnection()->query(
            'UPDATE rtk33_evqueue SET ATTEMPTS = ' . $attempts
            . ", MODIFIED = '" . date('Y-m-d H:i:s') . "'"
            . ", NEXT_TRY = '" . self::esc($nextTry) . "'"
            . ", LAST_ERROR = '" . self::esc($error) . "'"
            . ' WHERE ID = ' . $id
        );
    }

    public static function markDead(int $id, int $attempts): void
    {
        Application::getConnection()->query(
            'UPDATE rtk33_evqueue SET STATUS = \'dead\', ATTEMPTS = ' . $attempts
            . ", MODIFIED = '" . date('Y-m-d H:i:s') . "'"
            . ' WHERE ID = ' . $id
        );
    }

    public static function delete(int $id): void
    {
        Application::getConnection()->query('DELETE FROM rtk33_evqueue WHERE ID = ' . $id);
    }

    public static function purgeDead(int $days): void
    {
        Application::getConnection()->query(
            'DELETE FROM rtk33_evqueue '
            . "WHERE STATUS = 'dead' AND MODIFIED < '" . date('Y-m-d H:i:s', time() - $days * 86400) . "'"
        );
    }

    private static function esc(string $value): string
    {
        return Application::getConnection()->getSqlHelper()->forSql($value);
    }
}
