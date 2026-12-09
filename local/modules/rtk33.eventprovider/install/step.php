<?php

use Bitrix\Main\Localization\Loc;

if (!check_bitrix_sessid()) {
    return;
}

\CMain::IncludeAdminFooter2(
    ['Настройки модуля' => '/bitrix/admin/admin_settings.php?find=rtk33'],
    Loc::getMessage('RTK33_EVENTPROVIDER_INSTALL_OK')
);
