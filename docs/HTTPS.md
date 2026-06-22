# HTTPS (nginx + локальный CA)

Локальный HTTPS для разработки: **https://localhost:8089**

HTTP по-прежнему доступен на **http://localhost:8080** (напрямую через `php artisan serve`).

## 1. Сертификаты

Если `nginx/certs/ca.pem` или `nginx/private/server-key.pem` отсутствуют:

```sh
./nginx/certs/gen-rsa.sh
```

Создаётся:
- `nginx/certs/ca.pem` — корневой CA (установить в систему/браузер)
- `nginx/certs/server-cert.pem` — сертификат для `localhost`
- `nginx/private/server-key.pem` — приватный ключ (в `.gitignore`)

## 2. Установка CA

### WSL2 / Linux

```sh
sudo ./nginx/certs/install-ca-linux.sh
```

### Windows (Chrome / Edge)

Браузер в Windows **не** доверяет CA из WSL. В PowerShell из корня проекта:

```powershell
powershell -ExecutionPolicy Bypass -File .\nginx\certs\install-ca-windows.ps1
```

Или двойной клик по `nginx\certs\install-ca-windows.bat`.

После установки **полностью закройте** браузер и откройте снова.

## 3. Запуск nginx

```sh
docker compose up -d nginx_service
```

Проверка:

```sh
curl -fsS https://localhost:8089/up && echo " HTTPS OK"
```

## 4. Laravel

Для корректных ссылок в HTTPS-режиме в `src/laravel/.env`:

```
APP_URL=https://localhost:8089
```

После смены:

```sh
docker compose exec php_service php artisan config:clear
```

## reCAPTCHA

В Google reCAPTCHA Admin добавьте домен `localhost` (уже должно быть для dev).
