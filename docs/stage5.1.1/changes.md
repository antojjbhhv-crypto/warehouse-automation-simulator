# Изменения конфигурации относительно исходной MultiToolTF

## Добавлены объекты

- `CommonModules/WAS_IntegrationServer.xml` + `Ext/Module.bsl` — HTTP-клиент, JSON, outbox, сверка, защита источника, статусы.
- `Constants/WAS_APIBaseURL.xml` — адрес API.
- `Constants/WAS_RequestTimeout.xml` — таймаут.
- `Enums/WAS_IntegrationStatus.xml` — 8 состояний обмена.
- `InformationRegisters/WAS_Outbox.xml` — журнал и очередь отправки.
- `Subsystems/WAS_Integration.xml` — подсистема интеграции.
- `DataProcessors/WAS_ItemTransfer.xml` + `Forms/Форма/...` — обработка отправки.
- `DataProcessors/WAS_TestRunner.xml` + `Forms/Форма/...` — сценарные тесты.
- `DataProcessors/WAS_SmokeTest.xml` + `Forms/Форма/...` — smoke против FastAPI (изолированный).

## Изменены объекты

- `Configuration.xml` — регистрация новых объектов.
- `Ext/ManagedApplicationModule.bsl` — запуск тестов по `/C"WAS_TESTS"` и smoke по `/C"WAS_SMOKE"`.
- `Catalogs/Komponenten.xml` — добавлен реквизит `Barcode` (64).
- `Catalogs/Komponenten/Ext/ObjectModule.bsl` — проверка формата `SKU-...`.
- `Documents/Wareneingang.xml` — добавлен реквизит `DestinationZone` (32) в табличную часть `Компоненты`.
- `InformationRegisters/WAS_Outbox.xml` — добавлен реквизит `SourceComponent` (ссылка на `Komponenten`).
- `ConfigDumpInfo.xml` — перегенерирован платформой при выгрузке.

## Изменения по замечаниям review r1

1. `СверитьТовар` → 4 состояния: `FoundMatch`, `NotFound`, `Mismatch`, `Indeterminate`. `NotFound` — только HTTP 404 с `code=item_not_found` и `field=item_id`.
2. Восстановление зависшего `Sending`: `FoundMatch` → `Accepted`, `NotFound` → POST прежним payload, `Mismatch` → `NeedsReview`, `Indeterminate` → `RetryPending` без POST.
3. Второй POST после 409 `duplicate_item_id` + 404: ровно один повтор; обработка `queue_capacity_exceeded`, повторного `duplicate_item_id`, 5xx и HTTP 0; при 5xx/0 — GET-сверка; без бесконечных немедленных повторов.
4. Предварительная проверка лимита Outbox (200) внутри одного документа: плановые единицы считаются до создания, при превышении — ошибка и 0 записей.
5. Защита источника: `SourceComponent` + barcode + зона; расхождение → `NeedsReview` (`source_changed`) без HTTP.

## Изменения по замечаниям review r2

1. `WAS_SmokeTest`: исходные `WAS_APIBaseURL` и `WAS_RequestTimeout` сохраняются в начале и восстанавливаются после прогона (в том числе при исключении); тестовая отправка выполняется только для своей записи (`ОтправитьОднуЗапись`), очистка удаляет только свои itemID, документы и товары; посторонние записи Outbox не изменяются.
2. `WAS_TestRunner`: после прогона удаляются все созданные тестом записи (тестовый ItemID и записи тестовых документов); добавляется проверка, что в `NotSent`/`RetryPending`/`Sending` не осталось тестовых записей.
3. `WAS_ItemTransfer` (режим «все проведённые»): общий лимит 200 проверяется до цикла — `ТекущееКоличествоОutbox()` + сумма `ПодсчитатьНовыеЕдиницы()` по всем документам; при превышении массовая подготовка останавливается до первой записи.
4. `ПроверитьИсточник`: добавлена проверка количества строки (`UnitIndex` ≤ актуальное `Menge`); добавлен тест на уменьшение количества после создания outbox.
5. `queue-capacity.log`: реальный запрос POST при полной очереди с ответом `409 queue_capacity_exceeded` и успешный `201` после освобождения места.

## Изменения по замечаниям review r3

1. `WAS_SmokeTest`: ошибка восстановления настроек или расхождение повторно прочитанных констант с исходными значениями → `FAIL` (входит в итоговый счётчик); ошибка удаления любого тестового объекта → `FAIL`, но не прерывает очистку остальных.
2. `WAS_TestRunner`: отслеживаются созданные тестовые документы и товары; в очистке отменяется проведение и удаляются только эти документы и товары; после очистки проверяется фактическое отсутствие объектов (`PASS: Тестовые документы и товары удалены`).
3. Изоляция реальных тестов FastAPI: queue-capacity и smoke выполняются только на отдельном тестовом инстансе с БД `warehouse_test`; после прогонов тестовая БД сбрасывается; итоговое `queue_size = 0`; основная БД `warehouse` не затронута (подтверждено в `queue-capacity.log`).

## Изменения по замечаниям review r4

1. `WAS_SmokeTest` и `WAS_TestRunner`: необработанное исключение логируется как `FAIL: Unhandled exception — ...` и учитывается итоговым счётчиком PASS/FAIL.
2. `queue-capacity.log`: добавлен блок сброса тестовой среды — остановка тестового инстанса FastAPI, `TRUNCATE` БД `warehouse_test`, контрольный подсчёт записей после сброса и подтверждение, что основная БД `warehouse` не затронута и порт 28098 свободен.

## Не изменялись

- Существующие справочники, документы, регистры, отчёты, роль и модули.
- `WarehouseService.step()`, PostgreSQL, PHP, endpoints FastAPI.
- Уже выданные UUID и payload существующих записей Outbox.