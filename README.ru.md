# Warehouse Automation Simulator

[![CI](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/actions/workflows/tests.yml)
[![Secret scan](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/actions/workflows/secret-scan.yml/badge.svg?branch=main)](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/actions/workflows/secret-scan.yml)

[English](README.md) | Русский

**Учебный проект Антона Юдина**
Python · складские процессы · логика конвейера · сортировка · журнал событий

Программный симулятор небольшого автоматизированного склада. Он моделирует поступление товара, сканирование штрихкода, проверку зоны назначения, сортировку, состояния конвейера и обработку неисправностей.

> **Важно:** это учебная программная модель. Она не управляет реальными конвейерами, двигателями, датчиками, ПЛК или промышленным оборудованием и не является сертифицированной системой безопасности.

## Что реализовано

- очередь товаров FIFO;
- проверка простого формата штрихкода `SKU-...`;
- сортировка в настраиваемые зоны (по умолчанию A и B, при необходимости добавляется C);
- отправка неверных товаров в зону `REJECT`;
- состояния конвейера `STOPPED`, `RUNNING`, `JAMMED`, `EMERGENCY_STOP`;
- моделирование переполнения очереди;
- аварийная остановка и сброс неисправности;
- последовательный журнал событий;
- HTTP API на FastAPI со Swagger UI;
- хранение симуляций, товаров и событий в PostgreSQL, включая последовательный журнал событий и восстановление `tick`/`sequence` после рестарта API (SQLAlchemy + psycopg, миграции Alembic);
- PHP-панель оператора, работающая через HTTP API;
- демонстрационный обмен данными с 1C:Enterprise;
- структурированное JSON-логирование API и панели;
- Docker Compose для API и PostgreSQL с миграциями перед запуском API;
- CI из шести jobs: unit, database integration, PHP, PHP end-to-end, Docker build и Gitleaks secret scan;
- автоматические тесты симулятора, API, хранилища и панели.

## Демонстрация

[Смотреть демонстрацию проекта (MP4, 2:25)](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/releases/download/v0.2.0/warehouse-automation-week7-stage7.2-demo-r4.mp4)

### Скриншоты

> Скриншоты показывают актуальный интерфейс панели оператора. Между `v0.2.0` и `v0.2.1` внешний интерфейс не менялся: в `v0.2.1` улучшены надёжность сохранения данных и обработка штрихкодов. Номера версий, видимые на отдельных снимках, отражают версию приложения на момент создания изображений.

![Панель оператора](docs/screenshots/dashboard-desktop.png)

![Склад](docs/screenshots/inventory-desktop.png)

![Swagger API](docs/screenshots/api-swagger.png)

![События симулятора](docs/screenshots/simulator-events.png)

![Docker Compose](docs/screenshots/docker-compose-status.png)

Дополнительные виды:
- [Мобильная панель](docs/screenshots/dashboard-mobile.png)
- [Полная мобильная панель](docs/screenshots/dashboard-mobile-full.png)

## Документация

- [Архитектура](docs/architecture.md)
- [Контракт интеграции 1C](docs/integration-1c.md)
- [Дорожная карта и статус релиза](docs/roadmap.md)
- [Исходные требования MVP](docs/requirements.md)

## Локальный запуск

### Windows PowerShell

```powershell
py -3.11 -m venv .venv
.\.venv\Scripts\Activate.ps1
python -m pip install --upgrade pip
python -m pip install -e ".[dev,db]"
python -m warehouse_automation
pytest -q -m "not integration"
```

### Linux / macOS

```bash
python3.11 -m venv .venv
source .venv/bin/activate
python -m pip install --upgrade pip
python -m pip install -e ".[dev,db]"
python -m warehouse_automation
pytest -q -m "not integration"
```

## Запуск через Docker Compose

Требуется Docker Desktop или Docker Engine с Compose v2.

```bash
docker compose up -d --build --wait
```

Compose запускает три сервиса:

- `postgres` — PostgreSQL 17, данные в томе
  `warehouse-automation-simulator_warehouse_pgdata`;
- `migrate` — одноразовый `alembic upgrade head`, должен завершиться с кодом 0;
- `api` — FastAPI с одним worker, стартует только после миграций.

API доступен по адресу <http://127.0.0.1:8000>, Swagger UI — `/docs`.
Порты PostgreSQL и API опубликованы только на `127.0.0.1`.

```bash
docker compose ps
docker compose logs -f api
docker compose down          # сохраняет том PostgreSQL
docker compose up -d --wait  # восстанавливает данные и применяет миграции
```

Не используйте `docker compose down -v`: команда удаляет том и данные склада.
PHP-панель продолжает работать с API по HTTP и не подключается к PostgreSQL
напрямую.

По умолчанию сохраняются текущее имя тома и порты. Для второго клона
изолируйте проект, том и опубликованные порты:

```bash
COMPOSE_PROJECT_NAME=warehouse-automation-simulator-clone \
WAREHOUSE_PGDATA_VOLUME=warehouse-automation-simulator-clone_pgdata \
POSTGRES_HOST_PORT=55432 \
API_HOST_PORT=18000 \
docker compose up -d --build --wait
```

```powershell
$env:COMPOSE_PROJECT_NAME = "warehouse-automation-simulator-clone"
$env:WAREHOUSE_PGDATA_VOLUME = "warehouse-automation-simulator-clone_pgdata"
$env:POSTGRES_HOST_PORT = "55432"
$env:API_HOST_PORT = "18000"
docker compose up -d --build --wait
```

`COMPOSE_PROJECT_NAME` изолирует имена контейнеров и сеть;
`WAREHOUSE_PGDATA_VOLUME` изолирует данные. По умолчанию остаются том
`warehouse-automation-simulator_warehouse_pgdata` и порты 5432/8000.

Если порт 5432 уже занят локальным PostgreSQL, остановите его или измените
`POSTGRES_HOST_PORT`. При замене `POSTGRES_PASSWORD` используйте
URL-безопасное значение или скорректируйте `DATABASE_URL`: символы вроде `@`
нужно percent-encode. `.env.example` описывает host-side URL базы,
`web-dashboard/.env.example` — настройки API панели.

Проверка без запуска:

```bash
docker compose config --quiet
docker build --tag warehouse-automation-api:ci .
```

## Тесты

По умолчанию `pytest` запускает и unit-, и integration-тесты. Для integration
нужна отдельная PostgreSQL-база с именем, оканчивающимся на `_test`. Сначала
установите database extras:

```powershell
python -m pip install -e ".[dev,db]"
```

### Подготовка тестовой БД (Windows PowerShell)

```powershell
docker compose up -d postgres --wait

docker compose exec postgres psql -U warehouse -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname='warehouse_test'"
# Если строка не найдена:
docker compose exec postgres createdb -U warehouse warehouse_test

$env:DATABASE_URL = "postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse_test"
$env:WAREHOUSE_TEST_DATABASE_URL = $env:DATABASE_URL
.\.venv\Scripts\python.exe -m alembic upgrade head
```

### Подготовка тестовой БД (Linux / macOS)

```bash
docker compose up -d postgres --wait

docker compose exec postgres psql -U warehouse -d postgres -tAc \
  "SELECT 1 FROM pg_database WHERE datname='warehouse_test'" | grep -q 1 \
  || docker compose exec postgres createdb -U warehouse warehouse_test

export DATABASE_URL=postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse_test
export WAREHOUSE_TEST_DATABASE_URL="$DATABASE_URL"
alembic upgrade head
```

`DATABASE_URL` и `WAREHOUSE_TEST_DATABASE_URL` должны указывать на одну и ту же
тестовую БД, имя которой заканчивается на `_test`. Иначе integration-тесты
завершатся ошибкой, а не будут пропущены.

```powershell
.\.venv\Scripts\python.exe -m pytest -m integration
.\.venv\Scripts\python.exe -m pytest -m "not integration"
```

### PHP integration-тесты дашборда

Запустите FastAPI на тестовой БД и сохраните его JSON-лог:

```powershell
$env:DATABASE_URL = "postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse_test"
$env:WAREHOUSE_TEST_DATABASE_URL = $env:DATABASE_URL
.\.venv\Scripts\python.exe -m uvicorn warehouse_automation.api.main:app --port 8000 *> api-test.log
```

Во втором терминале:

```powershell
$env:WAREHOUSE_API_BASE_URL = "http://127.0.0.1:8000"
$env:WAREHOUSE_API_LOG_FILE = (Resolve-Path api-test.log)
cd web-dashboard
php vendor/bin/phpunit --testsuite integration
```

Linux / macOS:

```bash
export DATABASE_URL=postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse_test
export WAREHOUSE_TEST_DATABASE_URL="$DATABASE_URL"
.venv/bin/python -m uvicorn warehouse_automation.api.main:app --port 8000 > api-test.log 2>&1
```

```bash
export WAREHOUSE_API_BASE_URL=http://127.0.0.1:8000
export WAREHOUSE_API_LOG_FILE="$PWD/api-test.log"
cd web-dashboard
php vendor/bin/phpunit --testsuite integration
```

Live-сюита проверяет корреляцию `X-Request-ID`, недоступность API и возвращает
конвейер в состояние `stopped` даже при падении теста.

## Запуск API

```powershell
.\.venv\Scripts\Activate.ps1
uvicorn warehouse_automation.api.main:app --reload
```

Swagger UI открывается по адресу <http://127.0.0.1:8000/docs>. API по
умолчанию использует зоны A, B и C; ядро симулятора по-прежнему стартует с
A и B.

### Endpoints

| Метод | Endpoint | Назначение |
|---|---|---|
| GET | `/health` | Проверка работоспособности |
| GET | `/api/v1/config` | Зоны, размер очереди и префикс штрихкода |
| GET | `/api/v1/status` | Состояние конвейера, тик и очередь |
| POST | `/api/v1/items` | Добавление товара |
| POST | `/api/v1/step` | Обработка одного товара |
| POST | `/api/v1/emergency-stop` | Аварийная остановка |
| GET | `/api/v1/events` | Журнал событий |
| POST | `/api/v1/start` | Запуск конвейера (дополнительный endpoint) |
| POST | `/api/v1/stop` | Обычная остановка |
| POST | `/api/v1/reset-fault` | Сброс jam/аварийной остановки |

`start`, `stop` и `reset-fault` — дополнительные управляющие endpoints:
они вызывают существующий конечный автомат и не дублируют бизнес-логику.

## Запуск PHP-панели

Сначала запустите API, затем установите зависимости и поднимите
`web-dashboard/public`:

```powershell
cd web-dashboard
composer install
$env:WAREHOUSE_API_BASE_URL = "http://127.0.0.1:8000"
php -S 127.0.0.1:8080 -t public
```

Linux / macOS:

```bash
cd web-dashboard
composer install
export WAREHOUSE_API_BASE_URL=http://127.0.0.1:8000
php -S 127.0.0.1:8080 -t public
```

Откройте <http://127.0.0.1:8080>. Панель работает с API по HTTP и не
подключается к PostgreSQL. `web-dashboard/.env.example` перечисляет базовый
адрес API и таймауты.

## Демонстрационная интеграция 1C:Enterprise

1C — демонстрационный источник заданий и получатель результатов по HTTP/JSON.
Она не управляет реальным оборудованием и не подключается к PostgreSQL
напрямую. Контракт, идентификаторы, polling, повторы, ошибки и сценарии
приёмки описаны в [`docs/integration-1c.md`](docs/integration-1c.md). Базовый
адрес API задаётся в настройках 1C; по умолчанию `http://127.0.0.1:8000`.

## Настройка зон сортировки

По умолчанию симулятор принимает зоны A и B. Набор разрешённых зон можно
заменить при создании:

```python
simulator = WarehouseSimulator(valid_zones={"A", "B", "C"})
```

Товар в зону C после этого сортируется в C, а товар с неизвестной зоной
по-прежнему уходит в `REJECT`. Набор `valid_zones` должен содержать хотя бы
одну непустую строку: пустой набор, нестроковое значение или одна строка
вместо набора вызывают ошибку при создании симулятора.

## Статус релизов

- [`v0.2.1`](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/releases/tag/v0.2.1) — текущий опубликованный релиз: постоянная история событий, восстановление `tick` и `sequence` после рестарта, обработка некорректных штрихкодов через `REJECT`.
- [`v0.2.0`](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/releases/tag/v0.2.0) — первый публичный релиз портфолио и источник исходных демонстрационных материалов.

Демонстрационные материалы Stage 7.2 подготовлены.

MQTT-имитация сообщений датчиков остаётся будущим расширением и не входит в
текущий релиз.

## Лицензия

**Лицензия:** MIT — см. [LICENSE](LICENSE).

## Автор

Anton Yudin
GitHub: https://github.com/antojjbhhv-crypto
