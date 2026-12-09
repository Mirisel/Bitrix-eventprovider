<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

\Bitrix\Main\Loader::registerAutoLoadClasses('rtk33.eventprovider', [
    'Rtk33\Eventprovider\EventProvider' => 'lib/EventProvider.php',
    'Rtk33\Eventprovider\QueueTable' => 'lib/Queue.php',
    'Rtk33\Eventprovider\QueueSender' => 'lib/QueueSender.php',
    'Rtk33\Eventprovider\CircuitBreaker' => 'lib/CircuitBreaker.php',
    'Rtk33\Eventprovider\Notifier' => 'lib/Notifier.php',
    'Rtk33\Eventprovider\Logger' => 'lib/Logger.php',
]);
