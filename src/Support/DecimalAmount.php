<?php

namespace Tmconsulting\Uniteller\Support;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;

/** Exact comparisons without changing the amount used in the request signature. */
final class DecimalAmount
{
    public static function minorUnits(string $amount): string
    {
        if (!preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $amount)) {
            throw new NotValidParameterException('Invalid amount: expected a decimal with at most two decimal places.');
        }
        $parts = explode('.', $amount);
        $digits = $parts[0] . str_pad($parts[1] ?? '', 2, '0');

        return ltrim($digits, '0') ?: '0';
    }

    /** Add two non-negative amounts already expressed in minor units, including on 32-bit PHP. */
    public static function add(string $left, string $right): string
    {
        $sum = '';
        $carry = 0;
        for ($i = strlen($left) - 1, $j = strlen($right) - 1; $i >= 0 || $j >= 0 || $carry; --$i, --$j) {
            $digit = $carry + ($i >= 0 ? (int)$left[$i] : 0) + ($j >= 0 ? (int)$right[$j] : 0);
            $sum .= (string)($digit % 10);
            $carry = intdiv($digit, 10);
        }

        return strrev($sum);
    }
}
