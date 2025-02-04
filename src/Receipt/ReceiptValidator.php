<?php

namespace Tmconsulting\Uniteller\Receipt;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Receipt\Enum\Kind;
use Tmconsulting\Uniteller\Receipt\Enum\TypePaymentMethod;
use Tmconsulting\Uniteller\Support\DecimalAmount;

/** Checks outgoing receipts only. Historical receipts may use different rules. */
final class ReceiptValidator
{
    public static function validate(Receipt $receipt, ?string $subtotal = null): void
    {
        if (!$receipt->getLines() || !$receipt->getPayments()) {
            throw new NotValidParameterException('Invalid Receipt: lines and payments must not be empty.');
        }
        foreach ([$receipt->getLines(), $receipt->getPayments()] as $items) {
            if (array_keys($items) !== range(0, count($items) - 1)) {
                throw new NotValidParameterException('Invalid Receipt: lines and payments must be JSON lists.');
            }
        }
        if (!in_array($receipt->getInternet(), [null, 0, 1], true)) {
            throw new NotValidParameterException('Invalid Receipt: internet must be 0 or 1.');
        }
        $customer = $receipt->getCustomer();
        if ($receipt->getInternet() === 1 && (!$customer
            || (trim((string)$customer->getPhone()) === '' && trim((string)$customer->getEmail()) === ''))) {
            throw new NotValidParameterException('Invalid Receipt: internet=1 requires a customer phone or email.');
        }
        $timezone = $receipt->getTimezone();
        if ($timezone !== null && ($timezone < 1 || $timezone > 11)) {
            throw new NotValidParameterException('Invalid Receipt: timezone must be between 1 and 11.');
        }
        if (mb_strlen((string)$receipt->getAdditionalRequisite(), 'UTF-8') > 16) {
            throw new NotValidParameterException('Invalid Receipt: additionalRequisite exceeds 16 characters.');
        }

        $lines = '0';
        foreach ($receipt->getLines() as $line) {
            if (!$line instanceof Item || trim($line->getName()) === '' || mb_strlen($line->getName(), 'UTF-8') > 128) {
                throw new NotValidParameterException('Invalid Receipt: expected an Item with a name of 1-128 characters.');
            }
            DecimalAmount::minorUnits($line->getPrice());
            $part = $line->getQtyPart();
            if ($part && ($part->getNumerator() <= 0 || $part->getDenominator() <= 0)) {
                throw new NotValidParameterException('Invalid Receipt: qtypart requires a positive numerator and denominator.');
            }
            $lines = DecimalAmount::add($lines, DecimalAmount::minorUnits($line->getSum()));
        }

        $payments = $electronic = '0';
        foreach ($receipt->getPayments() as $payment) {
            if (!$payment instanceof PaymentInfo) {
                throw new NotValidParameterException('Invalid Receipt: expected PaymentInfo.');
            }
            $amount = DecimalAmount::minorUnits((string)$payment->getAmount());
            $payments = DecimalAmount::add($payments, $amount);
            $kind = $payment->getKind();
            $type = $payment->getType();
            if ($kind === Kind::ADDITIONAL) {
                if ($type < TypePaymentMethod::GIFT_CARD || $type > TypePaymentMethod::GIFT_UNITELLER) {
                    throw new NotValidParameterException('Invalid Receipt: kind 4 requires a type between 1 and 16.');
                }
            } elseif (in_array($kind, [Kind::CARD, Kind::ELECTRONIC, Kind::CREDIT], true)
                && $type === TypePaymentMethod::WITHOUT_ADDITIONAL) {
                $electronic = DecimalAmount::add($electronic, $amount);
            } else {
                throw new NotValidParameterException('Invalid Receipt: expected kind 1-3 with type 0 or kind 4.');
            }
        }
        $total = DecimalAmount::minorUnits($receipt->getTotal());
        if ($lines !== $total || $payments !== $total) {
            throw new NotValidParameterException('Invalid Receipt: lines and payments must each add up to total.');
        }
        if ($subtotal !== null && $electronic !== DecimalAmount::minorUnits($subtotal)) {
            throw new NotValidParameterException('Invalid Receipt: electronic payments must match Subtotal.');
        }
        if ($subtotal !== null && $electronic === '0' && $total === '0') {
            throw new NotValidParameterException('Invalid Receipt: zero Subtotal requires an additional payment.');
        }
    }
}
