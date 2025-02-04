<?php

namespace Tmconsulting\Uniteller\Payment;

use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName;
use Tmconsulting\Uniteller\Parameter\Enum\PaymentType;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Parameter\PaymentTypeLimitsParameter;

/** @internal */
trait ValidatesPaymentOptions
{
    private function validateFiscalRecurrentStart(): void
    {
        if ($this->hasIsRecurrentStart() && $this->getIsRecurrentStart() !== '1') {
            throw new ConfigurationException('Fiscal payments only support IsRecurrentStart=1.');
        }
    }

    private function validatePaymentOptions(?string $paymentType): void
    {
        if ($this->hasCardId() && !$this->hasCustomerId()) {
            throw new RequiredParameterException(UnitellerParameterName::CUSTOMER_IDP);
        }
        if ($this->getCustomerId() === 'Nobody') {
            throw new NotValidParameterException('Invalid Customer_IDP: Nobody is reserved by Uniteller.');
        }
        if ($this->hasTokenId()) {
            /** @var PaymentTypeLimitsParameter $limits */
            $limits = $this->parameters->get(CanonicalParameterName::PAYMENT_TYPE_LIMITS);
            $types = $limits->getPaymentTypes() ?: [$paymentType];
            if ($types !== [PaymentType::SBP]) {
                throw new ConfigurationException('Token_IDP requires PaymentTypeLimits for SBP (13) only.');
            }
        }
    }
}
