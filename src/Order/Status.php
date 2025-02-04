<?php
/**
 * Created by Roquie.
 * E-mail: roquie0@gmail.com
 * GitHub: Roquie
 */

namespace Tmconsulting\Uniteller\Order;

/**
 * Статус заказа
 */
class Status
{
    /**
     * Средства успешно заблокированы (выполнена авторизационная транзакция).
     */
    const AUTHORIZED = 'authorized';

    /**
     * Средства не заблокированы (авторизационная транзакция не выполнена) по ряду причин.
     * !! Статус not authorized  может фигурировать только в результатах запроса результата авторизации.
     */
    const NOT_AUTHORIZED = 'not authorized';

    /**
     * Ожидается 3DS-верификация пользователя при авторизации.
     */
    const PENDING = 'pending';

    /**
     * Оплачен (выполнена финансовая транзакция или заказ оплачен в электронной платёжной системе).
     */
    const PAID = 'paid';

    /**
     * Отменён (выполнена транзакция разблокировки средств или
     * выполнена операция по возврату платежа после списания
     * средств; при частичных отмене/возврате платежа этот
     * статус не присваивается),
     *
     */
    const CANCELLED = 'cancelled';

    /**
     * Частичная отмена / частичный возврат.
     */
    const PARTLY_CANCELLED = 'partly canceled';

    /**
     * Успешный возврат, который приходит отдельной строкой при PaymentsResults=3.
     */
    const REFUND = 'refund';

    /**
     * Ожидается оплата выставленного счёта. Статус используется только
     * для оплат электронными валютами, при которых процесс оплаты
     * может содержать этап выставления через систему Client
     * счёта на оплату и этап фактической оплаты этого счёта
     * Покупателем, которые существенно разнесённы во времени.
     */
    const WAITING = 'waiting';

    /**
     * Преобразуем в одинаковый формат статуса.
     *
     * @param $value
     *
     * @return string|null
     */
    public static function resolve($value)
    {
        if ($value === null) {
            return null;
        }

        switch (strtolower($value)) {
            case self::AUTHORIZED:
                return self::AUTHORIZED;
            case self::NOT_AUTHORIZED:
                return self::NOT_AUTHORIZED;
            case self::PENDING:
                return self::PENDING;
            case self::PAID:
                return self::PAID;
            case 'canceled':
            case self::CANCELLED:
                return self::CANCELLED;
            case self::PARTLY_CANCELLED:
                return self::PARTLY_CANCELLED;
            case self::REFUND:
                return self::REFUND;
            case self::WAITING:
                return self::WAITING;
        }

        return null;
    }
}
