<?php

namespace Tmconsulting\Uniteller\Payment;

/**
 * Результат успешной регистрации заказа через API Uniteller.
 */
class PaymentRegistrationResult extends PaymentLink
{
    /** @var string Идентификатор зарегистрированного заказа. */
    private $orderId;

    /** @var string Код результата регистрации: 00 или 04. */
    private $code;

    /** @var string|null Пояснение к коду результата. */
    private $note;

    public function __construct(string $url, string $orderId, string $code, ?string $note)
    {
        parent::__construct($url);
        $this->orderId = $orderId;
        $this->code = $code;
        $this->note = $note;
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    /**
     * Заказ был зарегистрирован ранее, Uniteller вернул существующую ссылку.
     */
    public function isAlreadyRegistered(): bool
    {
        return $this->code === '04';
    }
}
