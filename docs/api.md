# HTTP API (v1)

Базовый префикс: `/api/v1`

Старые пути `/api/*` и `/tick-forecast/*` продолжают работать с заголовками `Deprecation: true` и `Link: </api/v1/...>; rel="successor-version"` до удаления (Sunset +3 месяца).

Погодные и картографические эндпоинты ограничены `throttle:weather-api` (по умолчанию 30 запросов/мин на IP, см. `RATE_LIMIT_WEATHER_PER_MIN`).

## Здоровье системы

### `GET /api/v1/health`

Сводка фоновых задач и планировщика.

**Ответ 200**

```json
{
  "tasks": [
    {
      "key": "scheduler",
      "label": "Планировщик (risk_calculation.log)",
      "status": "success",
      "last_run": "2026-06-20T04:00:12+00:00",
      "message": "Лог обновлён 2 ч назад"
    }
  ],
  "healthy": true,
  "scheduler_stale": false,
  "checked_at": "2026-06-20T06:00:00+00:00"
}
```

`scheduler_stale: true` — `storage/logs/risk_calculation.log` не обновлялся более 25 часов (контейнер `project-scheduler` не запущен или задача не сработала).

---

## Карта и риски

### `GET /api/v1/map/geo-json`

GeoJSON полигонов районов с рисками на сегодня.

### `GET /api/v1/map/point-risk`

Параметры: `lat`, `lon` (обязательные).

Риск укуса и рекомендации для точки.

### `GET /api/v1/map/point-weather`

Параметры: `lat`, `lon`.

Текущая погода и AQI для попапа карты.

### `GET /api/v1/map/reverse-geocode`

Параметры: `lat`, `lon`.

Обратное геокодирование (Nominatim) для формы инцидента.

### `GET /api/v1/districts/{district}/summary`

Сводка по району: риск, инциденты, пресс-релизы.

### `GET /api/v1/districts-risks`

Массив рисков всех районов на сегодня.

### `GET /api/v1/districts-risk`

Параметр: `period` = `today` | `week` | `month`.

Агрегированные риски за период.

### `GET /api/v1/risk`

Альтернативный эндпоинт расчёта риска точки (см. `PointRiskController`).

---

## Погода и прогноз

### `GET /api/v1/weather/tick-forecast/{lat}/{lon}`

Параметры query: `days` (по умолчанию `7`).

Прогноз активности клещей на N дней для координат.

**Ответ 200**

```json
{
  "success": true,
  "data": []
}
```

---

## Прочее

### `GET /api/v1/press-releases`

Последние 5 опубликованных пресс-релизов.

### `GET /api/v1/tick-risk/{lat}/{lon}`

Query: `startDatetime`, `endDatetime` (ISO 8601).

Упрощённый расчёт риска через `TickService`.

### `GET /api/v1/user`

Требует `auth:sanctum`. Текущий пользователь API.

---

## Устаревшие маршруты (совместимость)

| Старый путь | Новый путь |
|-------------|------------|
| `/tick-forecast/{lat}/{lon}` | `/api/v1/weather/tick-forecast/{lat}/{lon}` |
| `/api/health` | `/api/v1/health` |
| `/api/map/point-risk` | `/api/v1/map/point-risk` |
| `/api/map/point-weather` | `/api/v1/map/point-weather` |
| `/api/map/reverse-geocode` | `/api/v1/map/reverse-geocode` |
| `/api/map/geo-json` | `/api/v1/map/geo-json` |
| `/api/districts/{id}/summary` | `/api/v1/districts/{id}/summary` |

Все ответы устаревших маршрутов содержат заголовки `Deprecation`, `Sunset`, `Link`.

---

## Web vs API

| Слой | Файл | Назначение |
|------|------|------------|
| Web | `routes/web.php` | Inertia-страницы, формы, `POST /register` |
| API | `routes/api.php` | JSON для карты, главной, внешних клиентов |

Документация OpenAPI в полном виде может быть сгенерирована позже (Scramble / L5-Swagger); этот файл — актуальный перечень эндпоинтов v1.
