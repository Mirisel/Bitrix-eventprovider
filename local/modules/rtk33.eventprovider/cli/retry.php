<?php
/**
 * CLI-воркер: разбор очереди rtk33_evqueue вне веб-биконов.
 *
 * Запуск по cron (см. README): flock -n ... php -f .../cli/retry.php
 * Нужен, когда агенты на хитах ненадёжны (PHP-FPM обрывает по max_execution_time).
 */

if (PHP_SAPI !== 'cli') {
    exit("only CLI\n");
}

$_SERVER['DOCUMENT_ROOT'] = getenv('B24_DOCROOT') ?: '/home/bitrix/www';
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('NO_AGENT_STATISTIC', true);

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;

if (!Loader::includeModule('rtk33.eventprovider')) {
    exit("module rtk33.eventprovider not installed\n");
}

\Rtk33\Eventprovider\QueueSender::retry();
