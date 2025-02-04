<?php

namespace Tmconsulting\Uniteller\Tests\Payment;

use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\PaymentType;
use Tmconsulting\Uniteller\Tests\TestCase;
use Tmconsulting\Uniteller\Uniteller;

class PaymentValidationTest extends TestCase
{
    public function testFormIdentifierBoundaries(): void
    {
        $builder = $this->builder('payment')->setOrderId(str_repeat('a', 127));
        foreach ([str_repeat('a', 64), '123456789012345-Abc12345678', 'a-1', '000123'] as $shop) {
            $fields = $builder->setShopId($shop)->toArray();
            $this->assertSame($shop, $fields['Shop_IDP']);
            $this->assertSame(str_repeat('a', 127), $fields['Order_IDP']);
        }
    }

    public function testRegistrationHasSeparateIdentifiersAndOptionalFields(): void
    {
        $builder = $this->builder('paymentRegistration')->setShopId(str_repeat('я', 16))->setOrderId(null);
        $fields = $builder->toArray();
        $this->assertSame(str_repeat('я', 16), $fields['UPID']);
        $this->assertSame('', $fields['OrderID']);
        $this->assertSame('', $fields['Lifetime']);
        $this->assertSame('', $fields['OrderLifeTime']);
        $this->assertSame(str_repeat('b', 64), $builder->setOrderId(str_repeat('b', 64))->toArray()['OrderID']);
    }

    /** @dataProvider invalidFields */
    public function testInvalidField(string $operation, string $setter, $value, string $field): void
    {
        $builder = $this->builder($operation);
        $this->expectException(NotValidParameterException::class);
        $this->expectExceptionMessage($field);
        $builder->$setter($value)->toArray();
    }

    public function invalidFields(): array
    {
        return [
            ['payment', 'setShopId', str_repeat('a', 65), 'Shop_IDP'],
            ['payment', 'setShopId', '1234567890123456-a', 'Shop_IDP'],
            ['payment', 'setShopId', 'a-123456789012', 'Shop_IDP'],
            ['payment', 'setShopId', 'a-b-c', 'Shop_IDP'],
            ['payment', 'setShopId', 'shop_id', 'Shop_IDP'],
            ['payment', 'setShopId', 'магазин', 'Shop_IDP'],
            ['payment', 'setOrderId', str_repeat('a', 128), 'Order_IDP'],
            ['paymentRegistration', 'setShopId', str_repeat('я', 17), 'UPID'],
            ['paymentRegistration', 'setOrderId', str_repeat('a', 65), 'OrderID'],
            ['payment', 'setEWallet', 'wallet-1', 'EWallet'],
            ['payment', 'setCustomerId', 'Nobody', 'Customer_IDP'],
            ['paymentRegistration', 'setCustomerId', 'Nobody', 'Customer_IDP'],
            ['payment', 'setUrlReturn', '/return', 'URL_RETURN'],
            ['payment', 'setUrlReturn', 'https://shop.test/invalid%xx', 'URL_RETURN'],
            ['paymentRegistration', 'setUrlReturn', 'https://shop.test/' . str_repeat('a', 238), 'URL_RETURN'],
            ['paymentRegistration', 'setUrlReturnOk', 'https://', 'URL_RETURN_OK'],
            ['payment', 'setUrlReturnNo', 'https://shop.test/part%2Fvalue', 'URL_RETURN_NO'],
            ['paymentRegistration', 'setUrlReturn', 'https%3A%2F%2Fshop.test/return', 'URL_RETURN'],
            ['payment', 'setUrlReturn', rawurlencode('https://shop.test/возврат'), 'URL_RETURN'],
        ];
    }

    public function testVerifiedPhoneOverridesPhoneOnlyWhileSet(): void
    {
        $builder = $this->builder('payment')->setPhoneVerified('+79990000001')->setPhone('+79990000002');
        $fields = $builder->toArray();
        $this->assertSame('+79990000001', $fields['Phone']);
        $this->assertSame($fields['PhoneVerified'], $fields['Phone']);
        $this->assertSame('+79990000002', $builder->setPhoneVerified(null)->toArray()['Phone']);
    }

    /** @dataProvider operations */
    public function testBothReturnPagesAreRequiredWithoutCommonUrl(string $operation): void
    {
        $url = rawurlencode('https://shop.test/ok?order=123');
        $failure = 'https://shop.test/' . str_repeat('a', 237);
        $builder = $this->builder($operation)->setUrlReturn(null)
            ->setUrlReturnOk($url)->setUrlReturnNo($failure);
        $this->assertSame($url, $builder->toArray()['URL_RETURN_OK']);
        $this->assertSame($failure, $builder->toArray()['URL_RETURN_NO']);
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('URL_RETURN_NO');
        $builder->setUrlReturnNo(null)->toArray();
    }

    /** @dataProvider operations */
    public function testSavedCardRequiresCustomer(string $operation): void
    {
        $builder = $this->builder($operation)->setCardId('123')->setCustomerId('customer');
        $this->assertSame('123', $builder->toArray()['Card_IDP']);
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Customer_IDP');
        $builder->setCustomerId(null)->toArray();
    }

    /** @dataProvider operations */
    public function testTokenWithoutLimitsIsRejected(string $operation): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Token_IDP');
        $this->builder($operation)->setTokenId(123)->toArray();
    }

    /** @dataProvider operations */
    public function testTokenRequiresOnlySbpInEffectiveLimits(string $operation): void
    {
        $builder = $this->builder($operation)->setTokenId(123)->setPaymentType(PaymentType::T_PAY);
        $builder->setPaymentTypeLimits([13 => [10, 10]]);
        $this->assertSame(123, $builder->toArray()['Token_IDP']);
        $builder->setPaymentType(PaymentType::SBP)->setPaymentTypeLimits(null);
        $this->assertSame('{"13":[10,10]}', $builder->toArray()['PaymentTypeLimits']);
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Token_IDP');
        $builder->setPaymentTypeLimits([13 => [10, 10], 1 => [10, 10]])->toArray();
    }

    public function operations(): array
    {
        return [['payment'], ['paymentRegistration']];
    }

    private function builder(string $operation)
    {
        return (new Uniteller())->$operation()->setShopId('shop')->setPassword('secret')
            ->setOrderId('123')->setSubtotal(10)->setUrlReturn('https://shop.test/return');
    }
}
