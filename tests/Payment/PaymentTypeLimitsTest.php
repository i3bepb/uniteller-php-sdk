<?php

namespace Tmconsulting\Uniteller\Tests\Payment;

use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\PaymentType;
use Tmconsulting\Uniteller\Parameter\Enum\ResponsePaymentType;
use Tmconsulting\Uniteller\Receipt\Receipt;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Tests\TestCase;
use Tmconsulting\Uniteller\Uniteller;

class PaymentTypeLimitsTest extends TestCase
{
    /** @dataProvider standardTypes */
    public function testFormAndRegistrationUseTheSameLimits(string $code): void
    {
        $sdk = new Uniteller();
        $expected = '{"' . $code . '":[12.30,12.30]}';
        foreach ([$sdk->payment(), $sdk->fiscalPayment(), $sdk->paymentRegistration()] as $builder) {
            $builder->setShopId('shop')->setPassword('secret')->setOrderId('123')
                ->setUrlReturn('https://merchant.test/return')->setSubtotal('12.30')->setPaymentType($code);
            if ($builder->getEndpoint() === ApiEndpoints::FISCAL_PAYMENT) {
                $builder->setReceipt($this->receipt());
            }
            $this->assertSame($expected, $builder->toArray()['PaymentTypeLimits']);
        }
    }

    public function standardTypes(): array
    {
        return [['1'], ['13'], ['14'], ['15'], ['16'], ['18']];
    }

    public function testFormDoesNotDependOnSetterOrder(): void
    {
        $sdk = new Uniteller();
        $first = $sdk->payment()->setPaymentType(PaymentType::T_PAY)->setSubtotal('12.30');
        $second = $sdk->payment()->setSubtotal('12.30')->setPaymentType(PaymentType::T_PAY);
        foreach ([$first, $second] as $builder) {
            $builder->setShopId('shop')->setPassword('secret')->setOrderId('123')
                ->setUrlReturn('https://merchant.test/return');
        }
        $this->assertSame($first->toArray(), $second->toArray());
        $this->assertSame('{"15":[20,20]}', $second->setSubtotal(20)->getPaymentTypeLimits());
    }

    public function testExplicitLimitsOverrideAutomaticLimits(): void
    {
        $sdk = new Uniteller();
        foreach ([$sdk->sbpPayment(), $sdk->sbpPaymentRegistration()] as $builder) {
            $builder->setShopId('shop')->setPassword('secret')->setOrderId('123')
                ->setUrlReturn('https://merchant.test/return')
                ->setPaymentTypeLimits([18 => [10, 10], 15 => [10, 10]])->setSubtotal(10);
            $this->assertSame('{"15":[10,10],"18":[10,10]}', $builder->toArray()['PaymentTypeLimits']);
            $builder->setPaymentTypeLimits(null);
            $this->assertSame('{"13":[10,10]}', $builder->toArray()['PaymentTypeLimits']);
        }
    }

    public function testRequestAndResponseCodesHaveSeparateMeanings(): void
    {
        $this->assertSame('3', PaymentType::E_MONEY);
        $this->assertSame('16', PaymentType::SBP_B2B);
        $this->assertSame('18', PaymentType::YANDEX_SPLIT);
        $this->assertSame(3, ResponsePaymentType::E_MONEY);
        $this->assertSame(16, ResponsePaymentType::YANDEX_SPLIT);
    }

    public function testFiscalPreauthChecksEveryExplicitLimitBeforeSending(): void
    {
        $builder = (new Uniteller())->fiscalPreAuthPaymentRegistration()
            ->setShopId('shop')->setPassword('secret')->setSubtotal(10)
            ->setPaymentType(PaymentType::SBP)
            ->setPaymentTypeLimits([13 => [10, 10], 1 => [10, 10]]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('PaymentTypeLimits');
        $builder->process();
    }

    public function testEMoneyCannotBeSelectedAsAFormLimit(): void
    {
        $this->expectException(ConfigurationException::class);
        (new Uniteller())->payment()->setPaymentType(PaymentType::E_MONEY);
    }

    public function testEMoneyCannotBeSelectedAsARegistrationLimit(): void
    {
        $this->expectException(NotValidParameterException::class);
        (new Uniteller())->paymentRegistration()->setPaymentType(PaymentType::E_MONEY);
    }

    /** @dataProvider fiscalTypes */
    public function testFiscalRegistrationLimits(bool $preauth, string $code, bool $allowed, bool $explicit): void
    {
        $sdk = new Uniteller();
        $builder = $preauth
            ? $sdk->fiscalPreAuthPaymentRegistration()->setSubtotal('12.30')
            : $sdk->fiscalPaymentRegistration()->setReceipt($this->receipt());
        $builder->setShopId('shop')->setPassword('secret');
        if ($explicit) {
            $builder->setPaymentTypeLimits([$code => ['12.30', '12.30']]);
        } else {
            $builder->setPaymentType($code);
        }
        if (!$allowed) {
            $this->expectException(ConfigurationException::class);
            $this->expectExceptionMessage('PaymentTypeLimits');
        }
        $parameters = $builder->toArray();
        $this->assertSame('{"' . $code . '":[12.30,12.30]}', $parameters['PaymentTypeLimits']);
    }

    public function fiscalTypes(): array
    {
        $cases = [];
        foreach ([false, true] as $preauth) {
            $allowed = $preauth ? ['13', '14', '16'] : ['1', '13', '14', '16'];
            foreach ($this->standardTypes() as [$code]) {
                foreach ([false, true] as $explicit) {
                    $name = ($preauth ? 'preauth' : 'receipt') . ($explicit ? ' explicit ' : ' automatic ') . $code;
                    $cases[$name] = [$preauth, $code, in_array($code, $allowed, true), $explicit];
                }
            }
        }

        return $cases;
    }

    private function receipt(): Receipt
    {
        return $this->sampleReceipt('12.30');
    }
}
