<?php

namespace App\Support;

class RecaptchaConfig
{
    public const TEST_SITE_KEY = '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';

    public const TEST_SECRET_KEY = '6LeIxAcTAAAAAGG-vFI1TnRWxMZBKrFHZMIcjQg';

    public static function siteKey(): ?string
    {
        $key = config('services.recaptcha.site_key');

        if ($key === null || $key === '') {
            $key = env('RECAPTCHA_SITE_KEY');
        }

        return $key !== null && $key !== '' ? $key : null;
    }

    public static function secretKey(): ?string
    {
        $key = config('services.recaptcha.secret_key');

        if ($key === null || $key === '') {
            $key = env('RECAPTCHA_SECRET_KEY');
        }

        return $key !== null && $key !== '' ? $key : null;
    }

    public static function usesTestKeys(): bool
    {
        return self::siteKey() === self::TEST_SITE_KEY
            || self::secretKey() === self::TEST_SECRET_KEY;
    }

    public static function isEnabled(): bool
    {
        if (! self::siteKey() || ! self::secretKey()) {
            return false;
        }

        if (app()->environment('production')) {
            return ! self::usesTestKeys();
        }

        return true;
    }

    public static function validateProductionConfig(): void
    {
        if (! app()->environment('production')) {
            return;
        }

        if (! self::siteKey() || ! self::secretKey()) {
            throw new \RuntimeException(
                'RECAPTCHA_SITE_KEY and RECAPTCHA_SECRET_KEY must be set in production.'
            );
        }

        if (self::usesTestKeys()) {
            throw new \RuntimeException(
                'Google reCAPTCHA test keys must not be used in production.'
            );
        }
    }
}
