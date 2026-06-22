# Руководство разработчика — Incident Map

Дополнение к [README](../README.md): порядок команд после деплоя, расписание cron и переменные окружения.

## Первый запуск после `git clone`

Внутри контейнера `project-php`:

```sh
composer install
npm install
php artisan migrate
php artisan db:seed
php artisan make:admin admin@example.com --password=secret   # при необходимости
```

Снаружи (фронт):

```sh
docker compose exec node_service npm install
docker compose exec node_service npm run build
```

## Обязательная последовательность после деплоя

Выполнять **один раз** на новом окружении (или после очистки БД):

| Шаг | Команда | Зачем |
|-----|---------|-------|
| 1 | `php artisan geodata:sync` | 146 районов Москвы в БД + geom для spatial-запросов |
| 2 | `php artisan pearson:train` | Калибровка коэффициентов Пирсона (можно `--force`) |
| 3 | `php artisan risk:calculate-daily --force` | Риски «на сегодня» по сетке погоды |
| 4 | `php artisan risk:archive-daily --from=YYYY-04-01 --to=YYYY-MM-DD` | Заполнить архив сезона (1 апр — 1 ноя) |
| 5 | `php artisan risk:forecast-daily --force` | Прогноз на завтра |
| 6 | `php artisan control-points:generate` | Контрольные точки для карты |

**Миграция аудита инцидентов** (после окончания пакетного архивирования):

```sh
php artisan migrate
```

## Artisan-команды

### Геоданные

```sh
php artisan geodata:sync              # синхронизация районов
php artisan geodata:sync --force      # перекачать GeoJSON с GIS-Lab
php artisan geodata:sync --with-ao    # + 12 административных округов
php artisan geodata:sync --fetch-parks  # парки через Overpass (дополнение)
```

### Риски и архив

```sh
php artisan risk:calculate-daily              # риск на сегодня (сетка + IDW)
php artisan risk:calculate-daily --force

php artisan risk:archive-daily                # перенос вчерашнего district_risks в архив
php artisan risk:archive-daily --date=2026-06-01 --force
php artisan risk:archive-daily --from=2026-04-01 --to=2026-06-19 --force
php artisan risk:archive-daily --from-api --date=2026-06-01  # бэкфилл через Open-Meteo

php artisan risk:forecast-daily               # прогноз на завтра
php artisan risk:forecast-daily --force
```

Сезон клещей: **1 апреля — 1 ноября**. Вне сезона `risk:archive-daily` завершится без записей.

### Модель Пирсона

```sh
php artisan pearson:train
php artisan pearson:train --force
```

### Прочее

```sh
php artisan control-points:generate [--force]
php artisan press:send [--test]
php artisan make:admin {email} [--password=...]
```

## Расписание (scheduler)

В `bootstrap/app.php` настроено (единственное место определения расписания):

| Время | Задача | Лог |
|-------|--------|-----|
| 03:00 | `control-points:generate` | `storage/logs/control_points.log` |
| 04:00 | `ArchiveDailyRiskJob` — перенос вчерашнего `district_risks` в архив | `storage/logs/risk_archive.log` |
| 04:05 | `CalculateDailyRiskJob` — расчёт «сегодня» | `storage/logs/risk_calculation.log` |
| каждые 3 ч | `ForecastDailyRiskJob` (если завтра — сезон) | `storage/logs/risk_forecast.log` |
| вс 23:00 | `pearson:train` | `storage/logs/pearson_training.log` |
| 09:00 | `press:send` | `storage/logs/press_releases.log` |

### Docker

В `compose.yaml` три рабочих PHP-процесса:

| Контейнер | Команда |
|-----------|---------|
| `project-php` | `php artisan serve` |
| `project-queue` | `php artisan queue:work redis` |
| `project-scheduler` | `php artisan schedule:work` |

После `docker compose up -d` убедитесь, что планировщик запущен:

```sh
docker compose ps scheduler_service
# или по имени контейнера:
docker ps --filter name=project-scheduler
```

### VPS без Docker

Системный cron (каждую минуту):

```cron
* * * * * cd /path/to/laravel && php artisan schedule:run >> /dev/null 2>&1
```

### Мониторинг

`GET /api/v1/health` проверяет, обновлялся ли `storage/logs/risk_calculation.log` за последние **25 часов**. При превышении — `scheduler_stale: true` и статус задачи `scheduler: failed`.

Очередь (Redis): воркер `php artisan queue:work` — jobs архива/расчёта не блокируют HTTP.

## Переменные окружения (важные)

| Переменная | По умолчанию | Описание |
|------------|--------------|----------|
| `WEATHER_GRID_POINTS` | `7` | Якоря сетки погоды: `7` или `21` |
| `RATE_LIMIT_WEATHER_PER_MIN` | `30` | Лимит погодных API (`/api/v1/map/*`, `/api/v1/weather/*`) на IP |
| `RECAPTCHA_SITE_KEY` | — | Публичный ключ reCAPTCHA v2 |
| `RECAPTCHA_SECRET_KEY` | — | Секретный ключ. **В Docker** — корневой `.env`; после смены ключей: `docker compose up -d --force-recreate php_service` (не `restart`) |
| `GEODATA_INCIDENT_RADIUS_M` | `500` | Радиус spatial-поиска инцидентов (м) |
| `REDIS_HOST` | `redis` | Кэш прогноза и очередь |

## Spatial-запросы (#17)

MySQL 8+ с SRID 4326:

- `GeodataService::resolveDistrictAtPoint()` — `ST_Contains(geom, POINT)`
- `GeodataService::findIncidentsWithinRadius()` — `ST_Distance_Sphere`

При отсутствии `geom` в БД — fallback на GeoJSON в PHP (как раньше).

## Аудит и модерация (#22)

После `migrate`:

- Новые инциденты медработников → `moderation_status=pending`
- Админ одобряет в `/admin` или инциденты админа сразу `approved`
- Таблица `incident_audit_logs`: created / updated / deleted / moderated_*

## Проверка здоровья

```sh
curl -s http://localhost:8080/api/v1/health | jq
```

Панель: `/admin` → блок «Состояние системы».

Документация API: [api.md](api.md).

## Тесты и сборка

```sh
php artisan test
npm run build
```

## После окончания пакетного архивирования

Выполнить **по порядку** внутри `project-php`:

```sh
# 1. Миграции (аудит инцидентов, блокировка пользователей)
php artisan migrate

# 2. Пересборка фронта (новая карта, форма, подвал)
exit
docker compose exec node_service npm run build

# 3. (Опционально) Пересчёт архива на сетке 7 точек, если архив шёл по старому методу
docker exec -it project-php sh -c 'php artisan risk:archive-daily --from=2026-04-01 --to=2026-06-19 --force'

# 4. Актуальные данные на сегодня и прогноз
docker exec -it project-php sh -c 'php artisan risk:calculate-daily --force && php artisan risk:forecast-daily --force'

# 5. Проверка
curl -s http://localhost:8080/api/v1/health | head
curl -s http://localhost:8080/api/v1/districts/1/summary | head
```

Если контейнер PHP не перезагружался после деплоя кода — достаточно шагов 1–2; шаг 3 только если нужен пересчёт уже архивированных дат.

## Не запускать во время пакетного архивирования

- `risk:archive-daily --force` по тем же датам, что уже считаются
- `docker compose restart` / пересборка PHP-контейнера с активным `artisan`
- тяжёлые миграции без согласования (код на диске не влияет на уже запущенный процесс в памяти)
