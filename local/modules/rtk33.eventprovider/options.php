<?php

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\HttpApplication;
use Bitrix\Main\Loader;

defined('B_PROLOG_INCLUDED') || die();

/** @var CMain $APPLICATION */
/** @var CUser $USER */
global $APPLICATION, $USER;

$module_id = 'rtk33.eventprovider';

if (!$USER->IsAdmin()) {
    $APPLICATION->AuthForm('Доступ запрещён');
}

Loader::includeModule($module_id);

$request = HttpApplication::getInstance()->getContext()->getRequest();
$connection = Application::getConnection();

// Файл состояния Circuit Breaker — совпадает с lib/CircuitBreaker.php::file()
$circuitFile = ($_SERVER['DOCUMENT_ROOT'] ?? '/home/bitrix/www') . '/local/logs/rtk33_evqueue.circuit';

// Описание вкладок
$aTabs = [
    [
        'DIV'   => 'edit1',
        'TAB'   => 'Основные настройки',
        'TITLE' => 'Настройки прямой доставки и уведомлений',
    ],
    [
        'DIV'   => 'edit2',
        'TAB'   => 'Состояние очереди',
        'TITLE' => 'Мониторинг очереди rtk33_evqueue и управление контуром',
    ],
];

// Описание полей настроек
$arAllOptions = [
    'Прямая доставка событий',
    [
        'ALLOW_HOSTS',
        'Разрешённые хосты (через запятую):',
        '',
        ['text', 50],
        'Например: bridge.example.com, 192.168.1.100. Если пусто — модуль ничего не перехватывает.',
    ],
    'Уведомления о сбоях (DLQ)',
    [
        'ADMIN_IDS',
        'ID администраторов для колокольчика IM (через запятую):',
        '',
        ['text', 30],
        'Например: 1, 15. Оставьте пустым, чтобы отключить уведомления в Битрикс24.',
    ],
    [
        'MESSENGER_URL',
        'Базовый URL сервиса сообщений:',
        '',
        ['text', 50],
        'Ожидается эндпоинт вида {URL}/send_msg.php?msg=...&chat_id=.... Пусто = канал выключен.',
    ],
    [
        'MESSENGER_CHAT_ID',
        'ID чата для алертов в мессенджере:',
        '',
        ['text', 30],
        'Пусто = канал выключен.',
    ],
];

// Обработка сохранения формы и сервисных действий
if ($request->isPost() && check_bitrix_sessid()) {
    if ($request->getPost('Update') !== null || $request->getPost('Apply') !== null) {
        foreach ($arAllOptions as $arOption) {
            if (!is_array($arOption)) {
                continue;
            }
            $name = $arOption[0];
            $val = trim((string)$request->getPost($name));
            Option::set($module_id, $name, $val);
        }
        CAdminMessage::ShowNote('Настройки успешно сохранены.');
    }

    // Сброс троттлинга алертов
    if ($request->getPost('reset_throttle') !== null) {
        Option::set($module_id, 'LAST_DEAD_ALERT', '0');
        CAdminMessage::ShowNote('Таймер троттлинга DLQ-алертов сброшен.');
    }

    // Принудительный сброс Circuit Breaker — удаляем файл состояния (см. lib/CircuitBreaker.php)
    if ($request->getPost('reset_cb') !== null) {
        if (is_file($circuitFile)) {
            @unlink($circuitFile);
        }
        CAdminMessage::ShowNote('Состояние Circuit Breaker сброшено (контур закрыт).');
    }

    // Очистка dead-записей вручную
    if ($request->getPost('purge_dead_now') !== null) {
        if ($connection->isTableExists('rtk33_evqueue')) {
            $connection->queryExecute("DELETE FROM rtk33_evqueue WHERE STATUS = 'dead'");
            CAdminMessage::ShowNote('Все dead-записи удалены из очереди.');
        }
    }
}

// Собираем статистику по таблице rtk33_evqueue для второй вкладки
$queueStats = [];
if ($connection->isTableExists('rtk33_evqueue')) {
    $res = $connection->query("SELECT STATUS, COUNT(*) AS CNT FROM rtk33_evqueue GROUP BY STATUS");
    while ($row = $res->fetch()) {
        $queueStats[$row['STATUS']] = (int)$row['CNT'];
    }
}

$lastDeadAlert = (int)Option::get($module_id, 'LAST_DEAD_ALERT', 0);
$lastDeadAlertFormatted = $lastDeadAlert > 0 ? date('d.m.Y H:i:s', $lastDeadAlert) : 'Никогда';

// Состояние Circuit Breaker из файла (совместимо с isOpen()/read() в lib/CircuitBreaker.php)
$cb = (is_file($circuitFile)) ? (json_decode((string)@file_get_contents($circuitFile), true) ?: []) : [];
$cbOpen = isset($cb['open_until']) && (int)$cb['open_until'] > time();
$cbFails = (int)($cb['fails'] ?? 0);
$cbStatusText = $cbOpen
    ? 'открыт до ' . date('d.m.Y H:i:s', (int)$cb['open_until'])
    : 'закрыт';

$tabControl = new CAdminTabControl('tabControl', $aTabs);
$tabControl->Begin();
?>

<form method="post" action="<?= $APPLICATION->GetCurPage() ?>?mid=<?= urlencode($module_id) ?>&lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>

    <?php
    // ВКЛАДКА 1: Основные настройки
    $tabControl->BeginNextTab();
    foreach ($arAllOptions as $arOption):
        if (!is_array($arOption)): ?>
            <tr class="heading">
                <td colspan="2"><?= htmlspecialcharsbx($arOption) ?></td>
            </tr>
        <?php else:
            $name = $arOption[0];
            $label = $arOption[1];
            $default = $arOption[2];
            $type = $arOption[3];
            $hint = $arOption[4] ?? '';
            $val = Option::get($module_id, $name, $default);
            ?>
            <tr>
                <td width="40%" class="adm-detail-content-cell-l" valign="top">
                    <label for="<?= htmlspecialcharsbx($name) ?>"><?= htmlspecialcharsbx($label) ?></label>
                </td>
                <td width="60%" class="adm-detail-content-cell-r">
                    <input
                        type="text"
                        size="<?= (int)$type[1] ?>"
                        maxlength="255"
                        value="<?= htmlspecialcharsbx($val) ?>"
                        name="<?= htmlspecialcharsbx($name) ?>"
                        id="<?= htmlspecialcharsbx($name) ?>"
                    >
                    <?php if ($hint !== ''): ?>
                        <div style="color: #777; font-size: 12px; margin-top: 4px;">
                            <?= htmlspecialcharsbx($hint) ?>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endif;
    endforeach;

    // ВКЛАДКА 2: Состояние очереди и диагностика
    $tabControl->BeginNextTab();
    ?>
    <tr class="heading">
        <td colspan="2">Статистика таблицы rtk33_evqueue</td>
    </tr>
    <?php if (empty($queueStats)): ?>
        <tr>
            <td width="40%" class="adm-detail-content-cell-l">Записи в очереди:</td>
            <td width="60%" class="adm-detail-content-cell-r"><b>0</b> (очередь пуста)</td>
        </tr>
    <?php else: ?>
        <?php foreach ($queueStats as $status => $count): ?>
            <tr>
                <td width="40%" class="adm-detail-content-cell-l">Статус <code><?= htmlspecialcharsbx($status) ?></code>:</td>
                <td width="60%" class="adm-detail-content-cell-r"><b><?= $count ?></b></td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>

    <tr class="heading">
        <td colspan="2">Служебные параметры и управление</td>
    </tr>
    <tr>
        <td width="40%" class="adm-detail-content-cell-l">Circuit Breaker:</td>
        <td width="60%" class="adm-detail-content-cell-r">
            <b><?= htmlspecialcharsbx($cbStatusText) ?></b>
            <?php if ($cbFails > 0): ?>
                &nbsp;(подряд неудач: <?= $cbFails ?>)
            <?php endif; ?>
            &nbsp;
            <input type="submit" name="reset_cb" value="Принудительно закрыть контур" class="adm-btn"
                   onclick="return confirm('Сбросить Circuit Breaker (закрыть контур)?');">
        </td>
    </tr>
    <tr>
        <td width="40%" class="adm-detail-content-cell-l">Последний DLQ-алерт (<code>LAST_DEAD_ALERT</code>):</td>
        <td width="60%" class="adm-detail-content-cell-r">
            <?= htmlspecialcharsbx($lastDeadAlertFormatted) ?>
            &nbsp;
            <input type="submit" name="reset_throttle" value="Сбросить таймер троттлинга" class="adm-btn">
        </td>
    </tr>
    <tr>
        <td width="40%" class="adm-detail-content-cell-l">Управление аварийными записями:</td>
        <td width="60%" class="adm-detail-content-cell-r">
            <input
                type="submit"
                name="purge_dead_now"
                value="Удалить все dead-записи сейчас"
                class="adm-btn"
                onclick="return confirm('Удалить все записи со статусом dead из rtk33_evqueue?');"
            >
        </td>
    </tr>

    <?php
    $tabControl->Buttons();
    ?>
    <input type="submit" name="Update" value="Сохранить" title="Сохранить настройки" class="adm-btn-save">
    <input type="reset" name="reset" value="Сбросить">
    <?php
    $tabControl->End();
    ?>
</form>
