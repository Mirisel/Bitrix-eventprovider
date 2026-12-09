<?php

if (!check_bitrix_sessid()) {
    return;
}

echo Loc::getMessage('RTK33_EVENTPROVIDER_UNINSTALL_TITLE') . ' — выполнено.';
