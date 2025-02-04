<?php

namespace Tmconsulting\Uniteller\Parameter;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Receipt\Receipt;

class ReceiptParameter extends BaseParameter
{
    /**
     * @param mixed $value
     *
     * @return void
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException
     */
    protected function validate($value): void
    {
        if (!$value instanceof Receipt) {
            throw new NotValidParameterException(
                "Invalid {$this->unitellerName}: must be instance of Receipt."
            );
        }
    }

    /**
     * Возвращает base64 представление чека.
     *
     * @return mixed
     */
    public function getValue()
    {
        if (!$this->value instanceof Receipt) {
            return null;
        }

        // Чек может измениться после setValue(), поэтому проверяем итоговый payload.
        $encoded = $this->value->toBase64();
        if (strlen($encoded) > 29999) {
            throw new NotValidParameterException('Invalid Receipt: exceeds 29999 base64 characters.');
        }

        return $encoded;
    }

    /** Возвращает исходный чек до кодирования для передачи в Uniteller. */
    public function getReceipt(): ?Receipt
    {
        return $this->value;
    }
}
