# Incident map

## Установка Laravel (уже выполнено)

### Windows (CMD)

```batch
docker container run ^
  --interactive ^
  --rm ^
  --tty ^
  --volume="%CD%\src\:/srv/" ^
  -- ^
  incident-map-php:latest ^
  composer create-project --no-interaction laravel/laravel:^12 laravel
```

### Unix­‑подобные ОС

```sh
docker container run \
  --interactive \
  --rm \
  --tty \
  --volume="./src/:/srv/" \
  -- \
  incident-map-php:latest \
  composer create-project --no-interaction laravel/laravel:^12 laravel
```

## Установка JavaScript­‑зависимостей (уже выполнено)

### Windows (CMD)

```sh
docker container run ^
  --interactive ^
  --rm ^
  --tty ^
  --user "1000:1000" ^
  --volume="%CD%\src\laravel\:/srv/laravel/" ^
  --workdir="/srv/laravel/" ^
  -- ^
  node:24-slim ^
  npm install @inertiajs/react@^2.0 react@^18 react-dom@^18 @vitejs/plugin-react@^4.3 maplibre-gl
```

### Unix­‑подобные ОС

```sh
docker container run \
  --interactive \
  --rm \
  --tty \
  --user "1000:1000" \
  --volume="./src/laravel/:/srv/laravel/" \
  --workdir="/srv/laravel/" \
  -- \
  node:24-slim \
  npm install @inertiajs/react@^2.0 react@^18 react-dom@^18 @vitejs/plugin-react@^4.3 maplibre-gl
```

## Запуск

```sh
docker compose up -d
```

## Проверка

1. Убедиться, что в корневом каталоге проекта появился каталог `db`. Если его нет, см. раздел «[Останов](#%D0%9E%D1%81%D1%82%D0%B0%D0%BD%D0%BE%D0%B2)».

2. Подать команду:

    ```sh
    docker compose ps
    ```

3. Открыть <http://localhost:8081/> в браузере и войти в phpMyAdmin (имя `root`, пароль `1`).

## БД и зависимости (однократно после `git clone`)

```sh
docker exec -it project-php sh
composer install
npm install
php artisan migrate
php artisan db:seed
exit
```

```sh
docker compose exec node_service npm install
```

## Эксплуатация

| URL | Назначение |
|-----|------------|
| http://localhost:8080 | HTTP (напрямую PHP) |
| https://localhost:8089 | HTTPS через nginx (рекомендуется после установки CA) |
| http://localhost:8081 | phpMyAdmin |

HTTPS и установка локального CA: [docs/HTTPS.md](docs/HTTPS.md).

```sh
docker compose up -d nginx_service
```

```sh
docker compose up -d nginx_service
```

Для автоматического расчёта рисков, архива и прогноза должны работать **три** PHP-контейнера:

| Контейнер | Сервис | Назначение |
|-----------|--------|------------|
| `project-php` | `php_service` | HTTP (`artisan serve`) |
| `project-queue` | `queue_worker_service` | Очередь Redis (`queue:work`) |
| `project-scheduler` | `scheduler_service` | Планировщик (`schedule:work`) |

Проверка:

```sh
docker compose ps
docker compose ps scheduler_service
curl -s http://localhost:8080/api/v1/health | head
```

Если `scheduler_stale: true` в `/api/v1/health` — лог `risk_calculation.log` не обновлялся более 25 ч; проверьте `scheduler_service` (контейнер `project-scheduler`).

## Разработка

Подробное руководство: [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) — artisan-команды, порядок после деплоя, scheduler, env.

HTTP API: [docs/api.md](docs/api.md) — эндпоинты `/api/v1/*`.

## Останов

```sh
docker compose down --remove-orphans --volumes
```
