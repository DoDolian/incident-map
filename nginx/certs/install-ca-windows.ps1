# Импорт локального CA в доверенные корневые сертификаты Windows (текущий пользователь).
# Запуск: ПКМ -> "Выполнить с PowerShell" или:
#   powershell -ExecutionPolicy Bypass -File .\nginx\certs\install-ca-windows.ps1

$ErrorActionPreference = 'Stop'

$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$certPath  = Join-Path $scriptDir 'ca.pem'

if (-not (Test-Path $certPath)) {
    Write-Host "Файл не найден: $certPath" -ForegroundColor Red
    exit 1
}

$existing = Get-ChildItem Cert:\CurrentUser\Root | Where-Object {
    $_.Subject -like '*ca.example.com*'
}

if ($existing) {
    Write-Host "CA уже установлен:" -ForegroundColor Yellow
    $existing | Format-List Subject, Thumbprint, NotAfter
    exit 0
}

$cert = Import-Certificate -FilePath $certPath -CertStoreLocation 'Cert:\CurrentUser\Root'

Write-Host "CA установлен успешно." -ForegroundColor Green
Write-Host "Subject:    $($cert.Subject)"
Write-Host "Thumbprint: $($cert.Thumbprint)"
Write-Host ""
Write-Host "Полностью закройте Chrome/Edge и откройте снова: https://localhost:8089"
