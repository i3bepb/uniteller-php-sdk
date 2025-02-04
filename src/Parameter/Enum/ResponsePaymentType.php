<?php

namespace Tmconsulting\Uniteller\Parameter\Enum;

use Tmconsulting\Uniteller\Builder\Enum\EnumToArrayTrait;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;

/**
 * Поле PaymentType в уведомлениях и результатах авторизации.
 * Код 16 здесь означает Яндекс Сплит, в исходящем PaymentTypeLimits — СБП B2B.
 */
final class ResponsePaymentType
{
    use EnumToArrayTrait;

    const BANK_CARD = 1;
    const E_MONEY = 3;
    const SBP = 13;
    const SBER_PAY = 14;
    const T_PAY = 15;
    const YANDEX_SPLIT = 16;

    /**
     * @param mixed $value
     * @return int|null Известный код оплаты или null для некорректного значения.
     */
    public static function resolve($value): ?int
    {
        if (is_string($value) && preg_match('/^[0-9]+$/D', $value)) {
            $value = (int)$value;
        }

        return in_array($value, self::toArray(), true) ? $value : null;
    }

    /**
     * @param mixed $value
     * @throws InvalidResponseException Если непустое поле содержит неизвестный или некорректный код.
     */
    public static function fromResult($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $code = self::resolve($value);
        if ($code === null) {
            throw new InvalidResponseException('Invalid PaymentType in order response');
        }

        return $code;
    }
}
