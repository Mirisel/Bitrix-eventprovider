# bitrix-eventprovider (rtk33.eventprovider)

Модуль для «коробочной» версии Bitrix24, который подменяет провайдер доставки
REST-событий (`Bitrix\Rest\Event\Sender`). События на явно разрешённые хосты
отправляются напрямую HTTP-POST'ом — в обход внешней очереди доставки.
При неудаче событие попадает в локальную очередь с ретраями и экспоненциальной
задержкой; при длительной недоступности получателя включается circuit breaker,
чтобы не тормозить интерфейс менеджеров.

- Идентификатор модуля: `rtk33.eventprovider`
- Пространство имён PHP: `Rtk33\Eventprovider`
- Таблица очереди: `rtk33_evqueue`

## Как это работает

1. На событии `rest::onEventManagerInitialize` модуль подменяет провайдер отправки
   (`Sender::setProvider`).
2. При отправке событий URL сравнивается со списком разрешённых хостов (опция
   `ALLOW_HOSTS`). Совпавшие — отправляются напрямую `HttpClient::post`.
3. Остальные (не разрешённые) уходят штатному провайдеру (`ProviderOAuth`).
4. Неразрешённые/упавшие отправки кладутся в таблицу `rtk33_evqueue`. Агент раз в
   60 сек повторяет попытки (максимум 12, экспоненциальная задержка).
5. Circuit breaker: после 3 синхронных неудач подряд контур открывается на 60 сек —
   события пишутся сразу в очередь без HTTP-запроса. Первая успешная ретрансляция
   закрывает контур.
6. После 12 неудач событие помечается `dead` и уходит алерт (колокольчик IM и/или
   внешний мессенджер), с троттлингом не чаще 1 раза в час.

## Требования

- Bitrix24 **Коробка** (self-hosted) — модуль использует `local/modules` и агентов.
- PHP 8.x, Bitrix Framework (проверено на 26.1100.0 / PHP 8.5).
- Права на запись в `/home/bitrix/www/local/` на время установки.

## Установка

### 1. Копирование файлов

Содержимое каталога `local/` из этого репозитория копируется в корень портала:

```
local/modules/rtk33.eventprovider/  ->  /home/bitrix/www/local/modules/rtk33.eventprovider/
```

Если каталоги `local/` защищены флагом `chattr +i` (настраивается администратором
коробки), снимите его на время копирования и верните после. Файлы должны принадлежать
пользователю `bitrix`.

```bash
# если local/ под chattr +i — раскомментируйте
# chattr -R -i /home/bitrix/www/local
cp -a local/modules/rtk33.eventprovider /home/bitrix/www/local/modules/
mkdir -p /home/bitrix/www/local/logs
chown -R bitrix:bitrix /home/bitrix/www/local/modules/rtk33.eventprovider /home/bitrix/www/local/logs
chmod -R u+rwX,go+rX /home/bitrix/www/local/modules/rtk33.eventprovider
# chattr -R +i /home/bitrix/www/local
```

### 2. Установка модуля

Через веб-админку: **Разработчик → Модули** → найти «Прямая доставка REST-событий» →
**Установить**. Установщик создаст таблицу `rtk33_evqueue`, зарегистрирует обработчик
`rest::onEventManagerInitialize` и агент.

Через CLI (запускать от пользователя `bitrix`):

```php
<?php
$_SERVER["DOCUMENT_ROOT"] = "/home/bitrix/www";
define("NO_KEEP_STATISTIC", true);
define("NOT_CHECK_PERMISSIONS", true);
require $_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php";
require $_SERVER["DOCUMENT_ROOT"] . "/local/modules/rtk33.eventprovider/install/index.php";
$installer = new rtk33_eventprovider();
$installer->Install();
echo \Bitrix\Main\ModuleManager::isModuleInstalled('rtk33.eventprovider') ? "installed\n" : "FAIL\n";
```

## Настройка

Все настройки — опции модуля (`b_options`). Значения по умолчанию безопасны:
прямая доставка и алерты выключены, пока вы их не настроите.

Штатная веб-форма: **Настройки → Настройки продукта → Настройки модулей →
«Прямая доставка REST-событий»** (файл `options.php`). На второй вкладке видна
статистика очереди `rtk33_evqueue`, состояние Circuit Breaker и кнопки сброса
троттлинга, контура и dead-записей.

| Опция | По умолчанию | Назначение |
|---|---|---|
| `ALLOW_HOSTS` | *(пусто)* | хосты прямой доставки через запятую. Пусто = модуль ничего не перехватывает |
| `ADMIN_IDS` | *(пусто)* | ID получателей DLQ-алерта в колокольчик, через запятую |
| `MESSENGER_URL` | *(пусто)* | базовый URL сервиса сообщений (пусто = канал выключен) |
| `MESSENGER_CHAT_ID` | *(пусто)* | чат алертов мессенджера (пусто = канал выключен) |
| `LAST_DEAD_ALERT` | `0` | служебный: троттлинг DLQ-алертов (1 час) |

Пример (от пользователя `bitrix`):

```bash
php -r '
$_SERVER["DOCUMENT_ROOT"]="/home/bitrix/www";
require $_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php";
use Bitrix\Main\Config\Option;
Option::set("rtk33.eventprovider","ALLOW_HOSTS","bridge.example.com");
Option::set("rtk33.eventprovider","ADMIN_IDS","1");
'
```

> `MESSENGER_URL` ожидает эндпоинт вида `GET {MESSENGER_URL}/send_msg.php?msg=...&chat_id=...`.
> Подставьте свой сервис уведомлений или оставьте пустым, чтобы использовать только колокольчик.

## Проверка

```sql
SELECT * FROM b_module WHERE MODULE_ID='rtk33.eventprovider';            -- модуль зарегистрирован
SHOW TABLES LIKE 'rtk33_evqueue';                                        -- таблица очереди
SELECT * FROM b_module_to_module WHERE MODULE_ID='rtk33.eventprovider';  -- обработчик события
SELECT * FROM b_agent WHERE MODULE_ID='rtk33.eventprovider';             -- агент (INTERVAL_EXECUTE=60)
```

Живой тест — изменить сделку и посмотреть лог:

```bash
tail -f /home/bitrix/www/local/logs/rtk33_eventprovider.log
# ожидаем: "direct ok: https://bridge.example.com/ event=ONCRMDEALUPDATE"
```

## Обслуживание

- **Ограничения агента**: пачка 20 записей за проход, досрочный выход после 3 подряд
  неудач — один хит не упирается в `max_execution_time`.
- **Очистка**: успешные строки удаляются сразу; `dead` (12 неудач) чистится агентом
  автоматически старше 7 дней. Проверка:
  `SELECT STATUS, COUNT(*) FROM rtk33_evqueue GROUP BY STATUS;`
- **Лог** пишется в `local/logs/rtk33_eventprovider.log`, ротации нет — при разрастании
  обрезать: `: > /home/bitrix/www/local/logs/rtk33_eventprovider.log`
- **Агенты Box-версии** запускаются только веб-биконами (cron для `cron.php` по
  умолчанию не настроен). Для детерминизма ретраев можно добавить cron:
  ```
  * * * * * sudo -u bitrix php /home/bitrix/www/bitrix/modules/main/tools/cron.php >/dev/null 2>&1
  ```

## Режим CLI-воркера (надёжный ретрай без веб-биконов)

В Box-версии агенты по умолчанию исполняются на веб-хитах. При обрыве запроса
PHP-FPM агент может залипнуть в `RUNNING=Y` и перестать разбирать очередь. Если
это критично, переведите разбор `rtk33_evqueue` на отдельный CLI-воркер — это
не трогает общие настройки портала (`check_agents` и т.п.).

1. Установите опцию `USE_CRON=Y` — тогда установщик не регистрирует агент на хитах:
   ```bash
   php -r '$_SERVER["DOCUMENT_ROOT"]="/home/bitrix/www"; require $_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php"; \Bitrix\Main\Config\Option::set("rtk33.eventprovider","USE_CRON","Y");'
   ```
2. Удалите существующий агент (если уже был установлен):
   ```sql
   DELETE FROM b_agent WHERE MODULE_ID='rtk33.eventprovider';
   ```
3. Раз в минуту гоняйте `cli/retry.php` по cron с `flock` от пользователя `bitrix`
   (файл `/etc/cron.d/rtk33_eventprovider`):
   ```
   * * * * * bitrix /usr/bin/flock -n /tmp/rtk33_evqueue.lock /usr/bin/php -f /home/bitrix/www/local/modules/rtk33.eventprovider/cli/retry.php >/dev/null 2>&1
   ```

Проверка вручную: `sudo -u bitrix php -f /home/bitrix/www/local/modules/rtk33.eventprovider/cli/retry.php`.

## Известные грабли (проверено на Bitrix 26.1100.0 / PHP 8.5)

- **`Loader::addAutoLoadDir()` отсутствует** в этой версии — используется
  `Loader::registerAutoLoadClasses()` (уже в `include.php`).
- **`Entity::getFields()` обязан быть `public`** — иначе ORM падает при создании таблицы.
- **ORM `DataObject` недоступен в CLI** без полного пролога — очередь использует
  «сырой» SQL через `Application::getConnection()`.
- **Имя агента исполняется через `eval()`** — в `b_agent.NAME` обязательно с `()`:
  `Rtk33\Eventprovider\QueueSender::retry()`.
- **`socketTimeout => 2`** в `HttpClient` — иначе мёртвый адрес вешает отправку надолго.

## Удаление

Через веб: **Разработчик → Модули → Удалить**. Через CLI: тот же скрипт установки,
но `$installer->UnInstall();` (снимет агент, обработчик, удалит таблицу и опции).

## Лицензия

MIT — см. [LICENSE](LICENSE).
