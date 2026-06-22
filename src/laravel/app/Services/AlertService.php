<?php

namespace App\Services;

use App\Models\DistrictRisk;
use App\Models\Incident;
use App\Models\PressRelease;
use Illuminate\Support\Facades\Log;

class AlertService
{
    public static function checkAndSendAlerts(bool $isTest = false): array
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        $todayRisks = DistrictRisk::where('date', $today)
            ->with('district')
            ->get()
            ->keyBy('district_id');

        $yesterdayRisks = DistrictRisk::where('date', $yesterday)
            ->get()
            ->keyBy('district_id');

        $deltaWarning = (float) config('pearson.alerts.delta_warning', 0.3);
        $deltaEmergency = (float) config('pearson.alerts.delta_emergency', 0.5);
        $criticalThreshold = (float) config('pearson.risk_thresholds.critical', 0.8);
        $naturePressThreshold = (float) config('pearson.risk_thresholds.press_release_nature', 0.7);

        $triggers = [];

        foreach ($todayRisks as $districtId => $todayRisk) {
            $district = $todayRisk->district;
            if (! $district) {
                continue;
            }

            $yesterdayRisk = $yesterdayRisks[$districtId] ?? null;
            $delta = $yesterdayRisk
                ? $todayRisk->risk_score - $yesterdayRisk->risk_score
                : 0;

            $triggerType = self::resolveTriggerType(
                $todayRisk->risk_score,
                $delta,
                $district->is_endemic,
                $deltaWarning,
                $deltaEmergency,
                $criticalThreshold,
                $naturePressThreshold
            );

            $biteGrowth = self::checkBiteSurge($districtId);
            if ($biteGrowth !== null && ! $triggerType) {
                $triggerType = 'bite_surge';
            }

            if (! $triggerType) {
                continue;
            }

            $triggers[] = [
                'district' => $district->name,
                'risk' => $todayRisk->risk_score,
                'delta' => $delta,
                'bite_growth' => $biteGrowth,
                'type' => $triggerType,
            ];

            if (! $isTest && ! self::alreadyPublishedToday($district->id, $triggerType)) {
                self::createRelease($todayRisk, $delta, $triggerType, $biteGrowth);
            }
        }

        return [
            'triggers_count' => count($triggers),
            'triggers' => $triggers,
            'sent_count' => $isTest ? 0 : count($triggers),
        ];
    }

    private static function resolveTriggerType(
        float $risk,
        float $delta,
        bool $isEndemic,
        float $deltaWarning,
        float $deltaEmergency,
        float $criticalThreshold,
        float $naturePressThreshold
    ): ?string {
        if ($delta >= $deltaEmergency) {
            return 'critical';
        }

        if ($risk >= $criticalThreshold) {
            return 'high_risk';
        }

        if ($delta >= $deltaWarning) {
            return 'anomaly';
        }

        if ($risk >= $naturePressThreshold) {
            return 'high_risk';
        }

        if ($isEndemic && $risk >= 0.5) {
            return 'endemic';
        }

        return null;
    }

    /**
     * Рост укусов >20% за последние 3 дня (pdf.md).
     */
    private static function checkBiteSurge(int $districtId): ?float
    {
        $days = (int) config('pearson.alerts.bite_growth_days', 3);
        $threshold = (float) config('pearson.alerts.bite_growth_percent', 20) / 100;

        $recent = Incident::where('district_id', $districtId)
            ->where('occured_on', '>=', now()->subDays($days))
            ->count();

        $previous = Incident::where('district_id', $districtId)
            ->where('occured_on', '>=', now()->subDays($days * 2))
            ->where('occured_on', '<', now()->subDays($days))
            ->count();

        if ($previous === 0 || $recent <= $previous) {
            return null;
        }

        $growth = ($recent - $previous) / $previous;

        return $growth >= $threshold ? round($growth * 100, 1) : null;
    }

    private static function alreadyPublishedToday(int $districtId, string $triggerType): bool
    {
        return PressRelease::where('district_id', $districtId)
            ->whereDate('published_at', now()->toDateString())
            ->where('trigger_type', $triggerType)
            ->exists();
    }

    private static function createRelease(
        DistrictRisk $risk,
        float $delta,
        string $triggerType,
        ?float $biteGrowth = null
    ): void {
        $district = $risk->district;

        $message = self::generateMessage(
            $district->name,
            $risk->risk_score,
            $delta,
            $district->is_endemic,
            $triggerType,
            $biteGrowth
        );

        PressRelease::create([
            'district_id' => $district->id,
            'risk_score' => $risk->risk_score,
            'delta' => $delta,
            'trigger_type' => $triggerType,
            'message' => $message,
            'published' => true,
            'published_at' => now(),
            'title' => self::generateTitle($triggerType, $district->name),
        ]);

        Log::info('Press release created', [
            'district' => $district->name,
            'trigger' => $triggerType,
            'risk' => $risk->risk_score,
        ]);
    }

    private static function generateTitle(string $triggerType, string $districtName): string
    {
        return match ($triggerType) {
            'critical' => "🚨 ЭКСТРЕННО: резкий скачок активности клещей в {$districtName}",
            'high_risk' => "⚠️ Высокий риск активности клещей в {$districtName}",
            'anomaly' => "📈 Аномальный рост риска в {$districtName}",
            'endemic' => "🧬 Эндемичный район: {$districtName}",
            'bite_surge' => "📊 Рост числа укусов в {$districtName}",
            default => "ℹ️ Предупреждение: {$districtName}",
        };
    }

    private static function generateMessage(
        string $district,
        float $risk,
        float $delta,
        bool $isEndemic,
        string $triggerType,
        ?float $biteGrowth = null
    ): string {
        $level = $risk >= 0.8 ? 'КРИТИЧЕСКИЙ' : ($risk >= 0.5 ? 'ВЫСОКИЙ' : 'ПОВЫШЕННЫЙ');

        $endemicWarning = $isEndemic
            ? "⚠️ ВНИМАНИЕ: Район ЭНДЕМИЧЕН по клещевому энцефалиту! Необходима вакцинация.\n"
            : '';

        $deltaText = $delta > 0
            ? '📈 Рост за сутки: +'.round($delta * 100)."%\n"
            : '';

        $biteText = $biteGrowth !== null
            ? "📊 Рост укусов за 3 дня: +{$biteGrowth}%\n"
            : '';

        $header = match ($triggerType) {
            'critical' => "🚨 ЭКСТРЕННОЕ ПРЕДУПРЕЖДЕНИЕ: АНОМАЛЬНЫЙ СКАЧОК АКТИВНОСТИ КЛЕЩЕЙ!\n",
            'bite_surge' => "📊 ВНИМАНИЕ: ЗАФИКСИРОВАН РОСТ ЧИСЛА УКУСОВ!\n",
            'anomaly' => "📈 ПРОФИЛАКТИЧЕСКОЕ ПРЕДУПРЕЖДЕНИЕ: РЕЗКИЙ РОСТ РИСКА!\n",
            default => "⚠️ ПРЕДУПРЕЖДЕНИЕ: ВЫСОКИЙ РИСК АКТИВНОСТИ КЛЕЩЕЙ!\n",
        };

        $indexLine = "В парке/районе {$district} сложились условия для активности клещей (индекс ".round($risk * 100)."%).\n";

        return $header
            ."\n📍 Район: {$district}"
            ."\n📊 Уровень риска: {$level} (".round($risk * 100)."%)"
            ."\n{$deltaText}"
            ."{$biteText}"
            ."\n{$indexLine}"
            ."\n{$endemicWarning}"
            ."\n🌡️ Рекомендации:"
            ."\n• Используйте репелленты"
            ."\n• Носите закрытую одежду светлых тонов"
            ."\n• После прогулки осматривайте себя и домашних питомцев"
            ."\n• При укусе немедленно обратитесь в травмпункт"
            ."\n\n📅 Прогноз действителен на текущие сутки."
            ."\nСледите за обновлениями на карте риска.";
    }
}
