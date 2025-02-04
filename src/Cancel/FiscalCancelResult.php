<?php

namespace Tmconsulting\Uniteller\Cancel;

use Tmconsulting\Uniteller\Order\Status;

/**
 * Результат запроса фискальной отмены. Принятие запроса не означает завершение возврата.
 */
class FiscalCancelResult
{
    /** @var array Поля ответа с декодированными чеками. */
    private $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function getCode(): string
    {
        return $this->data['Code'];
    }

    public function getNote(): ?string
    {
        return $this->data['Note'] ?? null;
    }

    /** Статус заказа в каноническом формате SDK, если он известен. */
    public function getStatus(): ?string
    {
        return Status::resolve($this->getRawStatus());
    }

    public function getRawStatus(): ?string
    {
        return $this->data['Status'] ?? null;
    }

    /** Баланс оплаты по заказу; строка без преобразования во float. */
    public function getBalance(): ?string
    {
        return $this->data['Balance'] ?? null;
    }

    /** @return \Tmconsulting\Uniteller\Receipt\FiscalReceipt[] */
    public function getReceipts(): array
    {
        return $this->data['Receipt'] ?? [];
    }

    /** Поля ответа для миграции с прежнего массива. */
    public function toArray(): array
    {
        return $this->data;
    }
}
