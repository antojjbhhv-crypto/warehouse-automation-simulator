# Week 7 — Structured Logging & CI Audit: контракт и техническое задание

**Статус:** аудит выполнен, изменения кода не вносились
**Дата:** 07.12.2026
**Основа:** HEAD `bacf688` (Stage 5.1.2 принят), ветка `feature/php-dashboard`

---

## 1. Результаты аудита (факты, проверено по исходникам)

### 1.1 Python / FastAPI

- В `src/warehouse_automation/` **нет `logging` вообще**: ни одного вызова `logging`/`getLogger`/`basicConfig`. Единственный вывод — `print()` в `cli.py` (интерактивная консоль).
- API логирует только штатный **access-лог uvicorn** (`INFO: <ip>:<port> - "GET /path HTTP/1.1" <status>`), который пишется при запуске `uvicorn`. Структурированных полей (request_id, item_id, error_code) нет.
- Исключения обрабатываются в `api/main.py` через `exception_handler` → JSON-ответ с `detail/code/field`, но **в лог не пишутся**.
- Чувствительные данные в API: пароли/токены отсутствуют (единственные секреты — DSN PostgreSQL в `.env`); payload содержит только `item_id`, `barcode`, `destination_zone`. Риск утечки секретов в логи сейчас минимален, но контракт должен это зафиксировать.
- Версия в `pyproject.toml` — `0.2.0`.

### 1.2 PHP (web-dashboard)

- PHP использует **`error_log(sprintf(...))`** в `InventoryController` для 3 случаев сбоя API: `[warehouse-inventory] config/list/history request failed: HTTP %d code=%s: %s`.
- Формат нестандартный, без времени/уровня/request_id; одна строка на событие.
- Остальные контроллеры (`ControlController`, `DashboardController`) **не логируют** обращения к API.
- Есть CSRF и submission-токены (сессионные, `bin2hex(random_bytes(32))`) — их значения **нигде не логируются** (хорошо; контракт обязан сохранить это).
- Composer: `php ^8.4`, `phpunit ^11.5 || ^12.0`, два PHPUnit-сюита: `unit` (тесты без сети) и `integration` (`tests/Integration`, live-клиент `ApiClientLiveTest` — требует работающий API).

### 1.3 1С

- Диагностические поля Outbox: `LastHTTPStatus`, `LastErrorCode`, `LastError`, `LastAttemptAt` — уже есть (Stage 5.1.1/5.1.2). Отдельная вторая система журналирования **не создаётся** — сохраняется существующий Outbox.

### 1.4 CI / Docker / README

- `.github/workflows/tests.yml` — **только Python pytest** (`pip install -e ".[dev]"` → `pytest -q`). Ruff, PHP линт, PHPUnit, PostgreSQL-интеграционные тесты в CI **отсутствуют**.
- `docker-compose.yml` — **только PostgreSQL 17** (healthcheck `pg_isready` есть); контейнера API нет; Dockerfile отсутствует; `.env` используется только в `.env.example` (DSN-ы).
- Alembic: 2 миграции (`4bdc0558312c_create_warehouse_persistence_schema`, `233ef04b2d64_enforce_singleton...`) в `alembic/versions/`.
- README: заявлена версия `v0.2.0`; PostgreSQL, PHP, 1С перечислены в «Planned», хотя реализованы (Stage 3.1–5.1.2). README устарел.
- README.ru.md есть (русская версия, тоже может требовать обновления в Week 8).

---

## 2. Согласованный объём Week 7

<Не реализуется в этой неделе — намеренно>
- Новые интеграционные функции 1С: **нет** (1С заморожен на Stage 5.1.2).
- Вторая система журналирования в 1С: **нет** (используется Outbox).
- MQTT/оборудование/PHP-контейнер: вне объёма (PHP работает отдельно и ходит в FastAPI через HTTP).

<Реализуется>
1. **Structured Logging** — единый формат для Python API и PHP.
2. **Testing expansion** — интеграционные проверки Python+FastAPI+PostgreSQL, PHP+FastAPI, миграции/восстановление, сетевые ошибки, недоступность БД, регрессия 1С (отдельно, Designer).
3. **CI expansion** — GitHub Actions: Python pytest + Ruff + PHP lint + PHPUnit + PostgreSQL integration tests.
4. **Docker Compose API + PostgreSQL** — Dockerfile FastAPI, сервис API, healthcheck, ожидание БД, `.env`, Alembic migrations.
5. **Clean Clone Test** — подтверждённое развёртывание с нуля из GitHub.

Каждый подэтап — отдельный коммит и отдельная проверка (не смешивать).

---

## 3. Контракт структурированного логирования

### 3.1 Общий формат события (Python и PHP)

Одна строка JSON на событие, поля:

| Поле | Тип | Обязательно | Описание |
|---|---|---|---|
| `ts` | ISO-8601 UTC | да | время события |
| `level` | `DEBUG\|INFO\|WARNING\|ERROR` | да | уровень |
| `service` | строка | да | `api` (Python FastAPI) / `dashboard` (PHP) |
| `event` | строка | да | тип события (см. 3.2) |
| `request_id` | строка | при HTTP-запросе | связка событий одного запроса; сервер генерирует UUID, если входящий ID отсутствует или не проходит валидацию |
| `method` | строка | при HTTP | HTTP-метод |
| `path` | строка | при HTTP | путь без query |
| `status` | int | при HTTP | HTTP-статус ответа |
| `duration_ms` | int | при HTTP | время обработки, мс |
| `item_id` | строка | опционально | идентификатор товара |
| `operation_id` | int | опционально | идентификатор сортировочной операции |
| `assigned_zone` | строка \| null | опционально | фактическая зона сортировки (для item_sorted; `REJECT` для item_rejected) |
| `state` | строка \| null | опционально | фактическое состояние: товара (sorted/rejected) или конвейера (running/stopped/emergency_stop) |
| `error_code` | строка | при ошибке | машинный код ошибки (как `code` из API) |
| `detail` | строка | опционально | человекочитаемое сообщение (без секретов) |

Уровень по-умолчанию `INFO`. Все поля кроме `ts/level/service/event` — опциональные (присутствуют когда применимы).

### 3.2 Словарь событий

**Python API (`service="api"`):**

| event | Когда | Ключевые поля |
|---|---|---|
| `http_request` | каждый запрос к API | method, path, status, duration_ms, request_id |
| `api_error` | обработанное исключение (4xx/5xx) | error_code, status, path, request_id, detail |
| `unhandled_error` | необработанное исключение | error_code=unhandled_error, path, request_id |
| `item_created` | успешный POST /items | item_id, status=201 |
| `item_sorted` | товар отсортирован (step) | item_id, assigned_zone |
| `item_rejected` | товар отклонён (step) | item_id, assigned_zone=REJECT |
| `conveyor_state` | смена состояния (start/stop/reset-fault/emergency-stop) | state — фактическое состояние конвейера после операции |

**PHP (`service="dashboard"`):**

| event | Когда | Ключевые поля |
|---|---|---|
| `http_request` | каждый исходящий запрос к FastAPI | method, path, status, duration_ms, request_id |
| `api_error` | ApiException у контроллера | error_code, status, path |

Требование связи: `request_id` генерируется для каждого входящего HTTP-запроса (Python: middleware; PHP: в начале жизненного цикла скрипта) и пробрасывается сквозь цепочку (PHP → FastAPI через заголовок `X-Request-ID`).

### 3.3 Запрет чувствительных данных (правило, применимо всегда)

- Никогда не логировать: пароли, токены (CSRF, submission), API-ключи, содержимое DSN (password), полные тела запросов с полем `destination_zone`/`barcode` — не являются секретами, но не выводить без необходимости.
- `detail` в логах — только статический текст + коды, без интерполяции произвольных пользовательских значений кроме item_id/path.
- Поле `error_code` — только из фиксированного множества `code` API; исключение — внутренний код `http_error` для глобально обработанных `HTTPException` (используется в событии `api_error`, когда ошибка не сопоставляется с конкретным машинным кодом API).
- Событие `unhandled_error` не содержит текста исключения и traceback — только `error_code=unhandled_error`, `path`, `request_id`.

### 3.4 Инструменты реализации (предложение)

- Python: стандартный `logging` + `structlog` **не обязателен**; достаточно `logging` с JSON-форматтером и middleware (FastAPI). Определить `src/warehouse_automation/logging/json.py` + `api/middleware.py`.
- PHP: единый `WarehouseDashboard\Support\Logger` (обёртка над `error_log` с JSON-строкой), подключить в контроллерах и `ApiClient`.

- **На данном этапе (контракт + аудит) код не меняется.** Ответственность: подтвердить контракт, затем подэтап 2.

---

## 4. Тестирование — критерии подэтапа

Добавить интеграционные тесты (Python pytest, PHP PHPUnit):
- Python: POST → step → GET item/operations через TestClient **с PostgreSQL** (интеграционный, поднятая БД); восстановление состояния после перезапуска (restore_on_startup); ошибки сети/недоступности БД; повторные запросы.
- PHP: `ApiClient` против **реального** FastAPI (live-сюита уже есть) + тесты на недоступность API (connection refused) и корректный `X-Request-ID` проброс.
- 1С: регрессия Stage 5.1.1/5.1.2 — только через Designer на Windows (WAS_TESTS 83/83, WAS_SMOKE 10/10), в CI не включается.

---

## 5. CI — требуемая конфигурация (подэтап 4)

Расширить `.github/workflows/tests.yml` (или добавить jobs):

| Job | Команды/инструменты |
|---|---|
| `python-tests` | `pip install -e ".[dev]"` → `ruff check .` → `pytest -q` (unit, без БД) |
| `python-db-tests` | поднять PostgreSQL service container → `pip install -e ".[dev,db]"` → `pytest -q tests/ -m integration` (или отдельный набор) |
| `php` | `composer install` → `php -l` по `app/ public/` → `vendor/bin/phpunit` (unit-сюита) |
| `docker-build` | `docker compose build api` + healthcheck smoke (в подэтапе 5) |

Критерий приёмки: все jobs зелёные на push и pull_request.

---

## 6. Docker Compose — требуемая конфигурация (подэтап 5)

- Dockerfile (multistage): `python:3.11-slim` → install `.[db]` → copy src/alembic → CMD `uvicorn`.
- В `docker-compose.yml`: сервисы `postgres` (уже есть) + `api`: build, ports `127.0.0.1:8000:8000`, env из `.env` (`DATABASE_URL`), `depends_on: postgres: condition: service_healthy`, healthcheck API (`/health`), команда `alembic upgrade head && uvicorn ...`.
- `.env.example` дополнить (без секретов в репозитории; `.env` в `.gitignore`).
- PHP продолжает работать отдельно, `API_BASE_URL=http://127.0.0.1:8000`.

---

## 7. Clean Clone Test — критерий приёмки (подэтап 6)

Скрипт/чек-лист (документ, затем ручной прогон на чистой папке):
1. `git clone` → `cp .env.example .env`.
2. `docker compose up -d --wait` → оба сервиса healthy.
3. Alembic миграции применены (API запускается, БД с таблицами).
4. `pytest -q` — зелёный; `phpunit` unit-сюита — зелёный.
5. PHP-дашборд отвечает и показывает товары (live-проверка).
6. 1С: отдельно, на копии учебной ИБ (не входит в clean clone).

---

## 8. Порядок коммитов (каждый — отдельно)

1. `feat(logging): add structured logging contract` — **этот документ** (после одобрения).
2. `feat(logging): structured logging in python api`.
3. `feat(logging): structured logging in php dashboard`.
4. `test: integration tests python+postgres, php+api`.
5. `ci: expand github actions (ruff, php, db tests)`.
6. `feat(docker): api container with postgres compose`.
7. `docs: clean clone test checklist`.

Вердикт по каждому — по критериям разделов 3–7.

---

## 9. Утверждённые решения по открытым вопросам (07.12.2026)

1. **`LOG_LEVEL`**: по умолчанию `INFO`. Допустимые значения: `DEBUG`, `INFO`, `WARNING`, `ERROR`. При неверном значении — использовать `INFO` и вывести предупреждение при запуске.
2. **Формат времени**: ISO 8601 UTC с миллисекундами и суффиксом `Z` (пример: `2026-12-07T18:35:42.123Z`).
3. **`structlog`**: не использовать. Стандартный Python `logging` + собственный JSON Formatter, дополнительных зависимостей нет.

## 10. Дополнительные правила (утверждены 07.12.2026)

### Request ID

- PHP создаёт `X-Request-ID`, если его ещё нет (при исходящем запросе к FastAPI).
- FastAPI проверяет входящий `X-Request-ID`.
- Если заголовок отсутствует или некорректен — FastAPI генерирует UUID.
- Идентификатор возвращается в HTTP-ответе (заголовок `X-Request-ID`).
- Один и тот же ID присутствует в логах PHP и Python.
- Безопасность: ограничить длину входящего ID и допустимые символы (только `[0-9A-Za-z-]`, максимум 64 символа).

### JSON

- Каждая запись — отдельная JSON-строка.
- Все согласованные поля сохраняются в единой схеме; отсутствующие значения обозначаются `null` (поле присутствует всегда).

### Uvicorn access-лог

- Не допускать дублирования обычных access-логов с новыми `http_request`.
- После подключения собственного middleware стандартный access-логер Uvicorn отключается (`--access-log` / `log_config`), oставшийся формат своих событий — только наш JSON.

### Безопасность

- Не логировать тела запросов и ответов целиком.
- Не логировать пароли, DSN, токены (CSRF, submission), произвольный пользовательский текст и содержимое исключений без предварительной фильтрации.
- `detail`/сообщения — статический текст + коды; пользовательские значения только в полях `item_id`/`path`.

---

## 11. Подэтап 2 — ИТОГ РЕАЛИЗАЦИИ (готово к review, 07.12.2026)

### Изменённые файлы

- `src/warehouse_automation/logging/__init__.py` — новый пакет логирования.
- `src/warehouse_automation/logging/json_logging.py` — `JsonFormatter` (JSON-строка на запись), `setup_logging` (LOG_LEVEL, отключение `uvicorn.access`), `utc_now_iso`, `new_request_id`, `normalize_request_id` (валидация: `^[A-Za-z0-9_-]{1,64}$`), `log_event`.
- `src/warehouse_automation/api/middleware.py` — `RequestContextMiddleware`: request_id формируется (входящий валидный или новый), возвращается в `X-Request-ID`, событие `http_request` с `duration_ms`; необработанное исключение → `http_request` с `status=500` и `error_code=unhandled_error`, исключение пробрасывается дальше.
- `src/warehouse_automation/api/main.py` — вызов `setup_logging()` и `add_middleware(RequestContextMiddleware)` в `create_app`; все `exception_handler` логируют `api_error` (duplicate_item_id, queue_capacity_exceeded, invalid_state_transition, item_not_found, validation_error, invalid_barcode, invalid_request).
- `src/warehouse_automation/api/routes.py` — события `item_created` (POST /items), `item_sorted`/`item_rejected` (POST /step), `conveyor_state` (start/stop/reset-fault/emergency-stop). Reason emergency-stop в лог не пишется (запрет произвольного текста).
- `tests/test_logging_json.py` — 12 тестов: формат JSON, `ts` с `Z`, валидация request_id, структура полей, отсутствие секретов, distinct-события, emergency-stop reason не логируется.

### Критерии приёмки подэтапа 2

| Критерий | Статус |
|---|---|
| Все записи — валидный JSON | ✓ `JsonFormatter`, тест round-trip |
| Все `ts` заканчиваются на `Z` | ✓ тест |
| Request ID сохраняется между PHP и Python | ✓ входящий `X-Request-ID` принимается (валидация) и возвращается; PHP-проброс — подэтап 3 |
| Ошибки не теряются и не содержат секретов | ✓ `api_error` + отдельные тесты на отсутствие секретов |
| Обычные события не пишутся дважды | ✓ `uvicorn.access` через `NullHandler` в `setup_logging` |
| `pytest` и Ruff проходят | ✓ `159 passed`; Ruff `All checks passed` |
| FastAPI-контракт и поведение симулятора не меняются | ✓ полная регрессия `pytest` без изменений API-тестов |

Примечание: `middleware` использует `BaseHTTPMiddleware` — приемлемо для текущего объёма; для прод-нагрузки можно заменить на чистый ASGI-middleware (вне объёма подэтапа 2).

---

## 12. Ревизия r2 (по review r1 подэтапа 2) — ИТОГ

Исправлены все 6 замечаний review r1:

1. **P1 — необработанные исключения**: `Exception`-handler в `main.py` пишет отдельное событие `unhandled_error` (без traceback и текста исключения) и возвращает 500 с `X-Request-ID`; middleware пишет ровно один `http_request` (status=500, error_code=unhandled_error). Тест с `/crash` (RuntimeError): 500, заголовок есть, 1×http_request, 1×unhandled_error, нет traceback/секретов.
2. **P1 — detail безопасен**: все `detail` в логах — статический текст; `item_id` уходит в собственное поле; `str(exc)` больше не используется в логах. HTTP-ответы API сохранены без изменений (тесты API требуют прежний формат). Тест: `SECRET-ITEM-CANARY-42` не попадает в detail.
3. **P2 — Request ID**: `REQUEST_ID_RE = ^[0-9A-Za-z-]{1,64}$`, `_` отклоняется, тест обновлён (abc-123_XYZ → новый UUID).
4. **P2 — единая схема JSON**: все согласованные поля всегда присутствуют, неприменимые — `null` (это же правило раздела 10). `JsonFormatter.FIELD_NAMES` включает `assigned_zone` и `state`.
5. **P2 — HTTPException логируется**: добавлен глобальный обработчик `StarletteHTTPException` (api_error, error_code=http_error, статический detail); ответ API не меняется. Тест: step с пустой очередью → 404, api_error, «No items in queue» не попадает в лог.
6. **P2 — поля событий**: `item_sorted`/`item_rejected` пишут `assigned_zone` и `state`; `conveyor_state` пишет `state` (вместо detail).

Итоговые проверки: **pytest 163 passed** (159 + 4 новых), **Ruff All checks passed**. API-контракт и поведение симулятора не изменены.

---

## 13. Ревизия r3 (по review r2 подэтапа 2) — ИТОГ

Исправлены 3 замечания review r2:

1. **P1 — HTTPException терял исходные заголовки**: обработчик `StarletteHTTPException` в `main.py` теперь передаёт `headers=exc.headers` в `JSONResponse` (например, `Allow` на 405 Method Not Allowed сохраняется). Тест: `PUT /api/v1/items/{id}` → 405, `{"detail": "Method Not Allowed"}`, заголовок `Allow: GET`, ровно одно событие `api_error` (http_error).
2. **P2 — conveyor_state писал действие вместо состояния**: `_log_conveyor_state()` в `routes.py` теперь берёт фактическое состояние конвейера после операции через `service.get_status().conveyor_state.value`. Результат: Start→`running`, Stop→`stopped`, Reset fault→`stopped`, Emergency stop→`emergency_stop`. Тесты на все четыре перехода проверяют и API-ответ, и событие лога.
3. **P2 — контракт синхронизирован с реализацией** (разделы 3.1–3.3): `level` — `DEBUG|INFO|WARNING|ERROR` (не WARN); в таблицу полей добавлены `assigned_zone` и `state`; `conveyor_state` описан как фактическое состояние конвейера; `http_error` явно разрешён как специальный внутренний код для глобально обработанных `HTTPException`, не входящий в машинные коды API.

Итоговые проверки: **pytest 168 passed** (163 + 5 новых), **Ruff All checks passed**. API-контракт и поведение симулятора не изменены.