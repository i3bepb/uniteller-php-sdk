<?php

namespace Tmconsulting\Uniteller\Request;

use Tmconsulting\Uniteller\Builder\Enum\EnumToArrayTrait;

final class ApiEndpoints
{
    use EnumToArrayTrait;

    /**
     * Оплата.
     */
    const PAYMENT = 'https://wpay.uniteller.ru/pay';

    /**
     * Регистрация заказа для получения платёжной ссылки без фискализации.
     */
    const PAYMENT_REGISTER = 'https://api.uniteller.ru/simple/register';

    /**
     * Изменение статуса регистрации карты.
     */
    const CARD = 'https://wpay.uniteller.ru/cardv3';

    /**
     * Подтверждение платежа, проведённого с преавторизацией.
     */
    const CONFIRM = 'https://wpay.uniteller.ru/confirm/';

    /**
     * Рекуррентные платежи.
     */
    const RECURRENT = 'https://wpay.uniteller.ru/recurrent/';

    /** Рекуррентный платёж на основе платежа в сфере самообслуживания. */
    const RECURRENT_SELF_SERVICE = 'https://api.uniteller.ru/recurrent/';

    /**
     * Отмена платежа без фискализации.
     */
    const CANCEL = 'https://wpay.uniteller.ru/unblock/';

    /**
     * Запрос результата авторизации.
     */
    const RESULTS = 'https://wpay.uniteller.ru/results/';

    /**
     * Оплата с фискализацией.
     */
    const FISCAL_PAYMENT = 'https://fpay.uniteller.ru/v2/pay';

    /**
     * Регистрация заказа с фискализацией для оплаты по ссылке.
     */
    const FISCAL_PAYMENT_REGISTER = 'https://fpay.uniteller.ru/v2/api/register';

    /**
     * Преавторизация с фискализацией и автоматической печатью чека аванса.
     */
    const FISCAL_PREAUTH_PAYMENT_WITH_ADVANCE_RECEIPT = 'https://fpay.uniteller.ru/v2/preauth';

    /**
     * Преавторизация с фискализацией без печати чека аванса.
     */
    const FISCAL_PREAUTH_PAYMENT = 'https://fpay.uniteller.ru/v2/preauth2';

    /**
     * Подтверждение платежа с преавторизацией и фискализацией.
     */
    const FISCAL_CONFIRM = 'https://fpay.uniteller.ru/v2/api/iaconfirm';

    /**
     * Отмена платежа с фискализацией.
     */
    const FISCAL_CANCEL = 'https://fpay.uniteller.ru/v2/cancel';

    /**
     * Запрос результата авторизации с данными фискализации.
     */
    const FISCAL_RESULTS = 'https://fpay.uniteller.ru/v2/results';

    /**
     * Проверка доступности сервисов Uniteller.
     */
    const PING = 'https://wpay.uniteller.ru/ping';
}
