<?php

namespace Tmconsulting\Uniteller\Parameter\Enum;

use Tmconsulting\Uniteller\Builder\Enum\EnumToArrayTrait;

final class PaymentType
{
    use EnumToArrayTrait;

    /**
     * Банковские карты
     */
    const BANK_CARD = '1';
    /**
     * Электронная валюта. Сохранено для совместимости, не входит в PaymentTypeLimits.
     */
    const E_MONEY = '3';
    /**
     * Оплата СБП
     */
    const SBP = '13';
    /**
     * Оплата через SberPay
     */
    const SBER_PAY = '14';
    /**
     * Оплата через T-Pay
     */
    const T_PAY = '15';
    /**
     * СБП B2B
     */
    const SBP_B2B = '16';
    /**
     * Оплата через Яндекс Сплит
     */
    const YANDEX_SPLIT = '18';

    /** ТП интернет-эквайринга, стр. 20 и 38. */
    public static function forLimits(): array
    {
        return [self::BANK_CARD, self::SBP, self::SBER_PAY, self::T_PAY, self::SBP_B2B, self::YANDEX_SPLIT];
    }

    /** ТП платежей с фискализацией, п. 3.17.1, таблицы 8 и 9. */
    public static function forFiscalRegistration(bool $preAuth): array
    {
        return $preAuth
            ? [self::SBP, self::SBER_PAY, self::SBP_B2B]
            : [self::BANK_CARD, self::SBP, self::SBER_PAY, self::SBP_B2B];
    }
}
