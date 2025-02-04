<?php

namespace Tmconsulting\Uniteller\Tests\Payment;

use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\CallbackFields;
use Tmconsulting\Uniteller\Payment\PaymentBuilder;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Tests\TestCase;
use Tmconsulting\Uniteller\Uniteller;

class PaymentBuilderTest extends TestCase
{
    /** @dataProvider optionalParameters */
    public function testOptionalParameterCanBeSetAndCleared(string $name, string $field, $value, $expected): void
    {
        $builder = $this->payment()->setUrlReturn('https://merchant.test/return');
        if ($field === 'Card_IDP') {
            $builder->setCustomerId('customer');
        }
        $set = 'set' . $name;
        $get = 'get' . $name;
        $has = 'has' . $name;

        $this->assertFalse($builder->$has());
        $this->assertNull($builder->$get());
        $this->assertArrayNotHasKey($field, $builder->toArray());
        $this->assertSame($builder, $builder->$set($value));
        $this->assertTrue($builder->$has());
        $this->assertSame($expected, $builder->$get());
        $this->assertSame($expected, $builder->toArray()[$field]);

        $builder->$set(null);
        $this->assertFalse($builder->$has());
        $this->assertNull($builder->$get());
        $this->assertArrayNotHasKey($field, $builder->toArray());
    }

    public function optionalParameters(): array
    {
        return [
            'address' => ['Address', 'Address', str_repeat('а', 128), str_repeat('а', 128)],
            'back URL' => ['BackUrl', 'BackUrl', 'https://merchant.test', 'https://merchant.test'],
            'bill lifetime min' => ['BillLifetime', 'BillLifetime', 1, 1],
            'bill lifetime max' => ['BillLifetime', 'BillLifetime', 1080, 1080],
            'callback fields' => ['CallbackFields', 'CallbackFields', ['Total', 'BillNumber'], 'BillNumber Total'],
            'card ID' => ['CardId', 'Card_IDP', str_repeat('c', 128), str_repeat('c', 128)],
            'city' => ['City', 'City', 'Москва', 'Москва'],
            'comment' => ['Comment', 'Comment', str_repeat('я', 1024), str_repeat('я', 1024)],
            'country' => ['Country', 'Country', 'Россия', 'Россия'],
            'currency' => ['Currency', 'Currency', 'USD', 'USD'],
            'customer ID' => ['CustomerId', 'Customer_IDP', 1234, 1234],
            'deep link' => ['DeepLink', 'DeepLink', 'merchant://orders/123', 'merchant://orders/123'],
            'destination phone' => ['DestPhoneNum', 'DestPhoneNum', '+79991234567', '+79991234567'],
            'electronic money' => ['EMoneyType', 'EMoneyType', 0, 0],
            'wallet' => ['EWallet', 'EWallet', '000123', '000123'],
            'email' => ['Email', 'Email', 'buyer@example.test', 'buyer@example.test'],
            'first name' => ['FirstName', 'FirstName', 'Иван', 'Иван'],
            'additional data' => ['IData', 'IData', 'data', 'data'],
            'language' => ['Language', 'Language', 'ru', 'ru'],
            'last name' => ['LastName', 'LastName', 'Иванов', 'Иванов'],
            'form lifetime' => ['Lifetime', 'Lifetime', 1, 1],
            'payment means' => ['MeanType', 'MeanType', 0, 0],
            'merchant order ID' => ['MerchantOrderId', 'MerchantOrderId', 'заказ 1', 'заказ 1'],
            'middle name' => ['MiddleName', 'MiddleName', 'Иванович', 'Иванович'],
            'order lifetime' => ['OrderLifetime', 'OrderLifetime', 1, 1],
            'payment type limits' => ['PaymentTypeLimits', 'PaymentTypeLimits', [13 => ['100.50', '100.5']], '{"13":[100.50,100.5]}'],
            'phone' => ['Phone', 'Phone', '+79991234567', '+79991234567'],
            'verified phone' => ['PhoneVerified', 'PhoneVerified', '+79991234567', '+79991234567'],
            'payment type code' => ['PtCode', 'PT_Code', '1234567890', '1234567890'],
            'state' => ['State', 'State', 'SVE', 'SVE'],
            'success URL' => ['UrlReturnOk', 'URL_RETURN_OK', 'https://merchant.test/ok', 'https://merchant.test/ok'],
            'failure URL' => ['UrlReturnNo', 'URL_RETURN_NO', 'https://merchant.test/no', 'https://merchant.test/no'],
            'zip' => ['Zip', 'Zip', '001234', '001234'],
            'preauth' => ['PreAuth', 'Preauth', true, '1'],
            'recurrent start' => ['IsRecurrentStart', 'IsRecurrentStart', true, '1'],
        ];
    }

    /** @dataProvider invalidParameters */
    public function testRejectsInvalidParameter(string $setter, $value, string $field): void
    {
        $builder = (new Uniteller())->payment();
        $this->expectException(NotValidParameterException::class);
        $this->expectExceptionMessageMatches('/^Invalid ' . preg_quote($field, '/') . '[.:]/');
        $builder->$setter($value);
    }

    public function invalidParameters(): array
    {
        return [
            'empty string' => ['setAddress', '', 'Address'],
            'spaces only' => ['setAddress', '   ', 'Address'],
            'leading space' => ['setAddress', ' street', 'Address'],
            'trailing space' => ['setAddress', 'street ', 'Address'],
            'multibyte length limit' => ['setAddress', str_repeat('а', 129), 'Address'],
            'card ID length limit' => ['setCardId', str_repeat('x', 129), 'Card_IDP'],
            'customer ID length limit' => ['setCustomerId', str_repeat('x', 65), 'Customer_IDP'],
            'empty order ID' => ['setOrderId', '', 'Order_IDP'],
            'order ID length limit' => ['setOrderId', str_repeat('x', 128), 'Order_IDP'],
            'merchant ID with semicolon' => ['setMerchantOrderId', 'order;10', 'MerchantOrderId'],
            'merchant ID with equals' => ['setMerchantOrderId', 'order=10', 'MerchantOrderId'],
            'email length limit' => ['setEmail', str_repeat('a', 65), 'Email'],
            'state length limit' => ['setState', '1234', 'State'],
            'below minimum bill lifetime' => ['setBillLifetime', 0, 'BillLifetime'],
            'above maximum bill lifetime' => ['setBillLifetime', 1081, 'BillLifetime'],
            'numeric lifetime string' => ['setBillLifetime', '1', 'BillLifetime'],
            'zero form lifetime' => ['setLifetime', 0, 'Lifetime'],
            'zero order lifetime' => ['setOrderLifetime', 0, 'OrderLifetime'],
            'URL length limit' => ['setBackUrl', 'https://merchant.test/' . str_repeat('x', 255), 'BackUrl'],
            'Cyrillic URL' => ['setUrlReturn', 'https://merchant.test/возврат', 'URL_RETURN'],
            'empty URL' => ['setUrlReturnOk', '', 'URL_RETURN_OK'],
            'invalid destination phone' => ['setDestPhoneNum', '7999', 'DestPhoneNum'],
            'phone with leading space' => ['setDestPhoneNum', ' +79991234567', 'DestPhoneNum'],
            'unsupported currency' => ['setCurrency', 'banana', 'Currency'],
            'unsupported language' => ['setLanguage', 'xx', 'Language'],
            'unsupported callback field' => ['setCallbackFields', ['Total', 'Unknown'], 'CallbackFields'],
            '30 callback characters' => ['setCallbackFields', ['Card_IDP', 'CardNumber', 'BillNumber'], 'CallbackFields'],
            'payment type code length limit' => ['setPtCode', str_repeat('a', 11), 'PT_Code'],
            'long deep link' => ['setDeepLink', str_repeat('a', 256), 'DeepLink'],
            'float amount' => ['setSubtotal', 10.5, 'Subtotal_P'],
            'zero amount' => ['setSubtotal', 0, 'Subtotal_P'],
        ];
    }

    /** @dataProvider missingRequiredParameters */
    public function testRequiredParameterIsValidatedWhenPreparingPayment(string $setter, string $field): void
    {
        $builder = $this->payment()->setUrlReturn('https://merchant.test/return');
        $builder->$setter(null);
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage($field);
        $builder->process();
    }

    public function missingRequiredParameters(): array
    {
        return [
            ['setOrderId', 'Order_IDP'],
            ['setShopId', 'Shop_IDP'],
            ['setPassword', 'Password'],
            ['setSubtotal', 'Subtotal_P'],
            ['setUrlReturn', 'URL_RETURN'],
        ];
    }

    public function testIssuerAndSbpCallbackFieldsInPaymentFormsAndRegistrations(): void
    {
        $sdk = new Uniteller();
        $receipt = $this->sampleReceipt('100.50');
        $builders = [
            $sdk->payment(),
            $sdk->paymentRegistration(),
            $sdk->fiscalPayment()->setReceipt($receipt),
            $sdk->fiscalPaymentRegistration()->setReceipt($receipt),
        ];
        foreach ($builders as $builder) {
            $builder->setShopId('shop')->setPassword('secret')->setOrderId('123')
                ->setSubtotal('100.50')->setUrlReturn('https://merchant.test/return')
                ->setCallbackFields([
                    CallbackFields::TOTAL, CallbackFields::QRC_ID,
                    CallbackFields::ISSUER_NAME, CallbackFields::QRC_ID, CallbackFields::OPKC_ID,
                ]);
            $this->assertSame('Total IssuerName OpkcID QrcId', $builder->toArray()['CallbackFields']);
            $builder->setCallbackFields([CallbackFields::TOKEN_IDP, CallbackFields::QRC_ID]);
            $this->assertSame('QrcId Token_IDP', $builder->toArray()['CallbackFields']);
        }
    }

    public function testProcessBuildsSignedPaymentLink(): void
    {
        $builder = $this->payment()
            ->setLogin('merchant-login')
            ->setOrderId('000123')
            ->setUrlReturnOk('https://merchant.test/ok')
            ->setUrlReturnNo('https://merchant.test/error?order=000123');

        $url = $builder->process()->getUrl();
        $this->assertSame('https://wpay.uniteller.ru/pay', strtok($url, '?'));
        parse_str(parse_url($url, PHP_URL_QUERY), $parameters);
        $this->assertSame([
            'Shop_IDP' => 'shop',
            'Order_IDP' => '000123',
            'Subtotal_P' => '100.50',
            'URL_RETURN_OK' => 'https://merchant.test/ok',
            'URL_RETURN_NO' => 'https://merchant.test/error?order=000123',
            'Signature' => $this->md5Signature(['shop', '000123', '100.50', '', '', '', '', '', '', '', 'secret']),
        ], $parameters);
    }

    public function testOptionalParametersAreSignedInProtocolOrder(): void
    {
        $builder = $this->payment()
            ->setUrlReturn('https://merchant.test/return')
            ->setMeanType(1)->setEMoneyType(13)->setLifetime(600)
            ->setCustomerId('customer')->setCardId('card')->setIData('metadata')->setPtCode('fast')
            ->setOrderLifetime(3600)->setPhoneVerified('+79991234567')
            ->setPaymentTypeLimits([13 => ['100.50', '100.50']])->setMerchantOrderId('external-order');

        $expected = $this->md5Signature([
            'shop', '123', '100.50', '1', '13', '600', 'customer', 'card', 'metadata', 'fast',
            '3600', '+79991234567', '{"13":[100.50,100.50]}', 'external-order', 'secret',
        ]);
        $this->assertSame($expected, $builder->toArray()['Signature']);
    }

    public function testRejectsUnknownPaymentEndpoint(): void
    {
        $builder = $this->payment();
        $this->expectException(ConfigurationException::class);
        $builder->setEndpoint('https://merchant.test/payment');
    }

    /** @dataProvider paymentModes */
    public function testFacadeSetsPaymentEndpointAndFlags(string $method, string $endpoint, array $flags): void
    {
        $sdk = new Uniteller();
        $builder = $sdk->$method()
            ->setShopId('shop')->setOrderId('123')->setSubtotal('100.50')->setPassword('secret')
            ->setUrlReturn('https://merchant.test/return');
        $this->assertSame($endpoint, $builder->getEndpoint());
        $parameters = $builder->toArray();
        foreach ($flags as $key => $value) {
            $this->assertSame($value, $parameters[$key]);
        }
    }

    public function paymentModes(): array
    {
        return [
            ['payment', 'https://wpay.uniteller.ru/pay', []],
            ['preAuthPayment', 'https://wpay.uniteller.ru/pay', ['Preauth' => '1']],
            ['fiscalPreAuthPayment', 'https://fpay.uniteller.ru/v2/preauth2', ['Preauth' => '1']],
            ['fiscalPreAuthPaymentWithAdvanceReceipt', 'https://fpay.uniteller.ru/v2/preauth', ['Preauth' => '1']],
            ['recurrentStartPayment', 'https://wpay.uniteller.ru/pay', ['IsRecurrentStart' => '1']],
            ['sbpPayment', 'https://wpay.uniteller.ru/pay', ['PaymentTypeLimits' => '{"13":[100.50,100.50]}']],
        ];
    }

    public function testFacadeDoesNotCarryFlagsOrOrderIntoNextPayment(): void
    {
        $sdk = new Uniteller();
        $sdk->preAuthPayment()->setOrderId('previous');
        $builder = $sdk->payment();

        $this->assertFalse($builder->hasPreAuth());
        $this->assertFalse($builder->hasOrderId());
    }

    public function testFiscalPaymentRequiresReceipt(): void
    {
        $builder = (new Uniteller())->fiscalPayment()
            ->setShopId('shop')->setOrderId('123')->setSubtotal('100.50')->setPassword('secret')
            ->setUrlReturn('https://merchant.test/return');
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Receipt');
        $builder->toArray();
    }

    public function testRecurrentStartFiscalPaymentRequiresReceipt(): void
    {
        $builder = (new Uniteller())->recurrentStartFiscalPayment()
            ->setShopId('shop')->setOrderId('123')->setSubtotal('100.50')->setPassword('secret')
            ->setUrlReturn('https://merchant.test/return');
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Receipt');
        $builder->toArray();
    }

    /** @dataProvider recurrentStartOperations */
    public function testRecurrentStartModesAndReset(string $operation): void
    {
        $builder = (new Uniteller())->$operation()
            ->setShopId('shop')->setOrderId('123')->setSubtotal('100.50')->setPassword('secret')
            ->setUrlReturn('https://merchant.test/return');
        $this->assertSame('1', $builder->toArray()['IsRecurrentStart']);
        foreach ([1, '1', 2, '2', 3, '3'] as $mode) {
            $builder->setIsRecurrentStart($mode);
            $this->assertSame((string)$mode, $builder->getIsRecurrentStart());
            $this->assertSame((string)$mode, $builder->toArray()['IsRecurrentStart']);
        }
        foreach ([false, null] as $disabled) {
            $builder->setIsRecurrentStart(true)->setIsRecurrentStart($disabled);
            $this->assertFalse($builder->hasIsRecurrentStart());
            $this->assertArrayNotHasKey('IsRecurrentStart', $builder->toArray());
        }
    }

    public function recurrentStartOperations(): array
    {
        return [['recurrentStartPayment'], ['recurrentStartPaymentRegistration']];
    }

    /** @dataProvider invalidRecurrentModes */
    public function testInvalidRecurrentStartMode($mode): void
    {
        $this->expectException(NotValidParameterException::class);
        $this->expectExceptionMessage('IsRecurrentStart');
        (new Uniteller())->recurrentStartPayment()->setIsRecurrentStart($mode);
    }

    public function invalidRecurrentModes(): array
    {
        return [[0], [4], ['01'], ['true'], [2.0], [[]]];
    }

    /** @dataProvider unsupportedFiscalModes */
    public function testFiscalStartAcceptsOnlyModeOne(string $operation, int $mode): void
    {
        $builder = (new Uniteller())->$operation()
            ->setShopId('shop')->setOrderId('123')->setSubtotal('100.50')->setPassword('secret')
            ->setUrlReturn('https://merchant.test/return')
            ->setReceipt($this->sampleReceipt('100.50'));
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('IsRecurrentStart');
        $builder->setIsRecurrentStart($mode)->toArray();
    }

    public function unsupportedFiscalModes(): array
    {
        return [
            ['recurrentStartFiscalPayment', 2],
            ['recurrentStartFiscalPayment', 3],
            ['recurrentStartFiscalPaymentRegistration', 2],
            ['recurrentStartFiscalPaymentRegistration', 3],
        ];
    }

    public function testRecurrentStartFiscalPaymentSendsReceipt(): void
    {
        $receipt = $this->sampleReceipt('100.50');
        $builder = (new Uniteller())->recurrentStartFiscalPayment()
            ->setShopId('shop')->setOrderId('123')->setSubtotal('100.50')->setPassword('secret')
            ->setUrlReturn('https://merchant.test/return')->setReceipt($receipt);

        $parameters = $builder->toArray();
        $this->assertSame(ApiEndpoints::FISCAL_PAYMENT, $builder->getEndpoint());
        $this->assertSame('1', $parameters['IsRecurrentStart']);
        $this->assertSame($receipt->toBase64(), $parameters['Receipt']);
        $this->assertNotEmpty($parameters['ReceiptSignature']);
    }

    public function testFiscalPaymentSendsEncodedReceiptAndItsSignature(): void
    {
        $receipt = $this->sampleReceipt('100.50');
        $builder = (new Uniteller())->fiscalPayment()
            ->setShopId('shop')->setOrderId('123')->setSubtotal('100.50')->setPassword('secret')
            ->setUrlReturn('https://merchant.test/return')->setReceipt($receipt);
        $parameters = $builder->toArray();

        $encoded = $parameters['Receipt'];
        $this->assertSame('https://fpay.uniteller.ru/v2/pay', $builder->getEndpoint());
        $this->assertSame($receipt->toJson(), base64_decode($encoded, true));
        $parts = array_map(static function (string $part): string {
            return hash('sha256', $part);
        }, ['shop', '123', '100.50', $encoded, 'secret']);
        $this->assertSame(strtoupper(hash('sha256', implode('&', $parts))), $parameters['ReceiptSignature']);
    }

    private function payment(): PaymentBuilder
    {
        return (new Uniteller())->payment()
            ->setShopId('shop')->setOrderId('123')->setSubtotal('100.50')->setPassword('secret');
    }

    private function md5Signature(array $parts): string
    {
        return strtoupper(md5(implode('&', array_map('md5', $parts))));
    }
}
