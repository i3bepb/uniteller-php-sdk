<?php

namespace Tmconsulting\Uniteller\Parameter;

/** Нормализует прежний флаг true/false и коды родительского платежа из таблицы 2. */
class RecurrentStartParameter extends EnumParameter
{
    public function __construct(string $canonicalName, string $unitellerName)
    {
        parent::__construct($canonicalName, $unitellerName, ['1', '2', '3']);
    }

    public function setValue($value): void
    {
        if (is_bool($value)) {
            $value = $value ? '1' : null;
        } elseif (is_int($value)) {
            $value = (string)$value;
        }
        parent::setValue($value);
    }
}
