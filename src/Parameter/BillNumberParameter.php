<?php

namespace Tmconsulting\Uniteller\Parameter;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;

class BillNumberParameter extends BaseParameter
{
    protected function validate($value): void
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[0-9]{12}\z/', (string)$value)) {
            throw new NotValidParameterException("Invalid {$this->unitellerName}: expected exactly 12 digits.");
        }
    }
}
