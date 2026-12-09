<?php

use Bitrix\Main\Application;
use Bitrix\Main\EventManager;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class rtk33_eventprovider extends CModule
{
    public const MODULE_ID = 'rtk33.eventprovider';

    public $MODULE_ID = self::MODULE_ID;
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $MODULE_GROUP_RIGHTS = 'N';

    public function __construct()
    {
        include __DIR__ . '/version.php';
        $this->MODULE_NAME = Loc::getMessage('RTK33_EVENTPROVIDER_MODULE_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('RTK33_EVENTPROVIDER_MODULE_DESCRIPTION');
    }

    public function InstallDB(): bool
    {
        Application::getConnection()->query(
            'CREATE TABLE IF NOT EXISTS rtk33_evqueue (
                ID int(11) NOT NULL AUTO_INCREMENT,
                URL varchar(255) NOT NULL,
                BODY mediumtext NOT NULL,
                ATTEMPTS int(11) NOT NULL DEFAULT 0,
                STATUS varchar(16) NOT NULL DEFAULT \'new\',
                NEXT_TRY datetime NOT NULL,
                CREATED datetime NOT NULL,
                MODIFIED datetime NOT NULL,
                LAST_ERROR varchar(500) DEFAULT NULL,
                PRIMARY KEY (ID),
                KEY IX_RTK33_EVQ_STATUS_NEXT (STATUS, NEXT_TRY)
            )'
        );
        return true;
    }

    public function UnInstallDB(): bool
    {
        Application::getConnection()->query('DROP TABLE IF EXISTS rtk33_evqueue');
        return true;
    }

    public function InstallEvents(): bool
    {
        EventManager::getInstance()->registerEventHandler(
            'rest',
            'onEventManagerInitialize',
            self::MODULE_ID,
            '\\Rtk33\\Eventprovider\\EventProvider',
            'onEventManagerInitialize'
        );
        return true;
    }

    public function UnInstallEvents(): bool
    {
        EventManager::getInstance()->unRegisterEventHandler(
            'rest',
            'onEventManagerInitialize',
            self::MODULE_ID,
            '\\Rtk33\\Eventprovider\\EventProvider',
            'onEventManagerInitialize'
        );
        return true;
    }

    public const AGENT_NAME = 'Rtk33\\Eventprovider\\QueueSender::retry()';

    public function InstallAgents(): bool
    {
        // В режиме CLI-воркера (опция USE_CRON=Y) очередь обслуживает cron
        // (cli/retry.php). Агент на хитах не регистрируем: иначе двойной разбор
        // очереди и залипание RUNNING=Y при обрыве PHP-FPM.
        if (\Bitrix\Main\Config\Option::get(self::MODULE_ID, 'USE_CRON', 'N') === 'Y') {
            return true;
        }
        CAgent::AddAgent(
            self::AGENT_NAME,
            self::MODULE_ID,
            'N',
            60,
            '',
            'Y',
            date('d.m.Y H:i:s', time() + 30)
        );
        return true;
    }

    public function UnInstallAgents(): bool
    {
        CAgent::RemoveAgent(self::AGENT_NAME, self::MODULE_ID);
        return true;
    }

    public function Install(): bool
    {
        ModuleManager::registerModule(self::MODULE_ID);
        $this->InstallDB();
        $this->InstallEvents();
        $this->InstallAgents();
        return true;
    }

    public function UnInstall(): bool
    {
        $this->UnInstallAgents();
        $this->UnInstallEvents();
        $this->UnInstallDB();
        \Bitrix\Main\Config\Option::delete(self::MODULE_ID);
        ModuleManager::unRegisterModule(self::MODULE_ID);
        return true;
    }
}
