#!/usr/bin/env bash
# Установка локального CA в доверенные сертификаты Linux / WSL2.
# Запуск: sudo ./nginx/certs/install-ca-linux.sh

set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CA_SRC="${DIR}/ca.pem"
CA_NAME="incident-map-local-ca.crt"
CA_DEST="/usr/local/share/ca-certificates/${CA_NAME}"

if [[ ! -f "${CA_SRC}" ]]; then
    echo "Файл CA не найден: ${CA_SRC}" >&2
    echo "Сначала выполните: ./nginx/certs/gen-rsa.sh" >&2
    exit 1
fi

if [[ "${EUID}" -ne 0 ]]; then
    echo "Нужны права root. Запустите:" >&2
    echo "  sudo ${DIR}/install-ca-linux.sh" >&2
    exit 1
fi

cp "${CA_SRC}" "${CA_DEST}"
chmod 644 "${CA_DEST}"
update-ca-certificates --fresh >/dev/null

echo "CA установлен: ${CA_DEST}"
echo "Проверка: curl -fsS https://localhost:8089/up >/dev/null && echo OK"
echo ""
echo "Браузер в Windows не использует хранилище WSL — для Chrome/Edge в Windows:"
echo "  powershell -ExecutionPolicy Bypass -File nginx/certs/install-ca-windows.ps1"
