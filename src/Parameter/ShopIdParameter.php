<?php

namespace Tmconsulting\Uniteller\Parameter;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;

class ShopIdParameter extends ScalarParameter
{
    protected function validate($value): void
    {
        parent::validate($value);
        if (!preg_match('/\A(?:[a-zA-Z0-9]{1,64}|[a-zA-Z0-9]{1,15}-[a-zA-Z0-9]{1,11})\z/', (string)$value)) {
            throw new NotValidParameterException(
                "Invalid {$this->unitellerName}: expected 1-64 Latin letters or digits"
                . ' or two groups of 1-15 and 1-11 separated by a hyphen.'
            );
        }
    }
}
