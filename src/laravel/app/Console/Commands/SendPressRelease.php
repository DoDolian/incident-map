<?php

namespace App\Console\Commands;

use App\Services\AlertService;
use Illuminate\Console\Command;

class SendPressRelease extends Command
{
    protected $signature = 'press:send {--test : Тестовый режим без отправки}';
    protected $description = 'Отправить пресс-релизы при высоком риске';

    public function handle()
    {
        $this->info('Проверка триггеров для пресс-релизов...');
        
        $isTest = $this->option('test');
        
        $result = AlertService::checkAndSendAlerts($isTest);
        
        if ($isTest) {
            $this->info('🧪 Тестовый режим: пресс-релизы не отправлены');
            $this->info("Обнаружено триггеров: {$result['triggers_count']}");
            
            if (!empty($result['triggers'])) {
                $this->newLine();
                $this->line("Триггеры:");
                foreach ($result['triggers'] as $trigger) {
                    $this->line("  - {$trigger['district']}: {$trigger['type']} (риск: {$trigger['risk']})");
                }
            }
            
            return;
        }
        
        if ($result['sent_count'] > 0) {
            $this->info("✅ Отправлено пресс-релизов: {$result['sent_count']}");
        } else {
            $this->info("ℹ️ Нет триггеров для отправки");
        }
    }
}