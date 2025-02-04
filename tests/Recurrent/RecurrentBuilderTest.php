<?php
/**
 * Created by gitkv.
 * E-mail: gitkv@ya.ru
 * GitHub: gitkv
 */

namespace Tmconsulting\Uniteller\Tests\Recurrent;

use GuzzleHttp\Psr7\Response;
use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\ErrorException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Recurrent\RecurrentBuilder;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Signature\Signature;
use Tmconsulting\Uniteller\Tests\ResponseTestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Recurrent\RecurrentBuilder
 */
class RecurrentBuilderTest extends ResponseTestCase
{
    private $builder;

    protected function setUp(): void
    {
        $this->builder = new RecurrentBuilder(new Signature());
    }

    public static function dataProviderGetOrderId(): array
    {
        return [
            ['my101', 'my101'],
            [101, 101],
            ['53c0714c-b036-408c-aeb6-58eb50f71098', '53c0714c-b036-408c-aeb6-58eb50f71098'],
        ];
    }

    /**
     * @dataProvider dataProviderGetOrderId
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException
     */
    public function testGetOrderId($set, $get)
    {
        $this->builder->setOrderId($set);
        $this->assertSame($get, $this->builder->getOrderId());
    }

    /**
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException
     */
    public function testSetOrderIdThrowsExceptionForTooLongOrderId()
    {
        $this->expectException(NotValidParameterException::class);
        $this->builder->setOrderId(str_repeat('a', 128));
    }

    public static function dataProviderGetSubtotal(): array
    {
        return [
            [10000, 10000],
            ['10000.05', '10000.05'],
        ];
    }

    /**
     * @dataProvider dataProviderGetSubtotal
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    public function testGetSubtotal($set, $get)
    {
        $this->builder->setSubtotal($set);
        $this->assertSame($get, $this->builder->getSubtotal());
    }

    /**
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    public function testPreparingRequestRequiresSubtotal()
    {
        $this->builder->setShopId('shop')->setPassword('secret')->setOrderId('order')->setParentOrderId('parent');
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Subtotal_P');
        $this->builder->toArray();
    }

    public function testPreparingRequestRequiresPassword(): void
    {
        $builder = (new \Tmconsulting\Uniteller\Uniteller())->recurrentContinuePayment()
            ->setShopId('shop')->setOrderId('order')->setParentOrderId('parent')->setSubtotal('100.00');

        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Password');
        $builder->toArray();
    }

    public function testSetParentOrderId()
    {
        $parentOrderId = 'parent123';
        $this->builder->setParentOrderId($parentOrderId);
        $this->assertSame($parentOrderId, $this->builder->getParentOrderId());
    }

    public function testSetParentShopId()
    {
        $parentShopId = 'shop123';
        $this->builder->setParentShopId($parentShopId);
        $this->assertSame($parentShopId, $this->builder->getParentShopId());
    }

    public function testSetCustomerId()
    {
        $customerIdp = 'customer123';
        $this->builder->setCustomerId($customerIdp);
        $this->assertSame($customerIdp, $this->builder->getCustomerId());
    }

    public function testSetCustomerIdThrowsExceptionForTooLong()
    {
        $this->expectException(NotValidParameterException::class);
        $this->builder->setCustomerId(str_repeat('a', 65));
    }

    public function testGetSignature()
    {
        $this->builder->setShopId('shop')
            ->setPassword('secret')
            ->setOrderId('12345')
            ->setSubtotal('100.50')
            ->setParentOrderId('parent123')
            ->setParentShopId('shop123');

        $expected = strtoupper(md5(implode('&', array_map('md5', [
            'shop', 'shop123', '12345', '100.50', 'parent123', 'secret',
        ]))));
        $this->assertSame($expected, $this->builder->getSignature());
    }

    public function testToArray()
    {
        $this->builder->setShopId('shop')
            ->setPassword('secret')
            ->setOrderId('12345')
            ->setSubtotal('100.50')
            ->setParentOrderId('parent123')
            ->setParentShopId('shop123');

        $result = $this->builder->toArray();

        $this->assertArrayHasKey('Shop_IDP', $result);
        $this->assertArrayHasKey('Order_IDP', $result);
        $this->assertArrayHasKey('Subtotal_P', $result);
        $this->assertArrayHasKey('Parent_Order_IDP', $result);
        $this->assertArrayHasKey('Signature', $result);
        $this->assertArrayNotHasKey('CallbackFormat', $result);
    }

    public function testCardChargeSignsCustomerBeforeCardAndVerifiesOriginalCsvValues(): void
    {
        $body = "OrderNumber;Total;Status;BillNumber;Signature\n00123;20.00;paid;00001234;"
            . strtoupper(md5('0012320.00secret'));
        $container = $this->responseContainer([new Response(200, [], $body)], function ($request) {
            $this->assertSame('POST', $request->getMethod());
            $this->assertSame('https://wpay.uniteller.ru/recurrent/', (string)$request->getUri());
            $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
            parse_str((string)$request->getBody(), $fields);
            $this->assertSame([
                'Shop_IDP' => 'shop',
                'Order_IDP' => '00123',
                'Subtotal_P' => '20.00',
                'Customer_IDP' => 'customer',
                'Card_IDP' => '00042',
                'MerchantOrderId' => 'Заказ 123',
                'Signature' => strtoupper(md5(implode('&', array_map('md5', [
                    'shop', '00123', '20.00', 'customer', '00042', 'secret',
                ])))),
            ], $fields);
        });
        $orders = $container->get(RecurrentBuilder::class)->setShopId('shop')->setPassword('secret')
            ->setLogin('login')->setOrderId('00123')->setSubtotal('20.00')->setCardId('00042')
            ->setCustomerId('customer')->setMerchantOrderId('Заказ 123')->process();
        $this->assertCount(1, $orders);
        $this->assertSame('00123', $orders[0]->getOrderNumber());
        $this->assertSame('00001234', $orders[0]->getBillNumber());
        $this->assertSame('paid', $orders[0]->getStatus());
        $this->assertNull($orders[0]->getReceipts());
    }

    public function testParentChargeIncludesOptionalTypeAndCanClearIt(): void
    {
        $builder = $this->builder->setShopId('shop')->setPassword('secret')
            ->setOrderId('new')->setParentOrderId('first')->setSubtotal('10.00');
        $original = $builder->toArray();
        $this->assertSame(strtoupper(md5(implode('&', array_map('md5', [
            'shop', 'new', '10.00', 'first', 'secret',
        ])))), $original['Signature']);
        foreach ([1, 2, 3] as $type) {
            $fields = $builder->setRecurrentType($type)->toArray();
            $this->assertSame($type, $fields['RecurrentType']);
            $this->assertSame(strtoupper(md5(implode('&', array_map('md5', [
                'shop', 'new', '10.00', 'first', (string)$type, 'secret',
            ])))), $fields['Signature']);
        }
        $this->assertSame($original, $builder->setRecurrentType(null)->toArray());
    }

    public function testCannotSignMixedPaymentSources(): void
    {
        $this->expectException(NotValidParameterException::class);
        $this->builder->setShopId('shop')->setPassword('secret')->setOrderId('new')
            ->setSubtotal('10.00')->setParentOrderId('parent')->setCustomerId('customer')->getSignature();
    }

    public function testCanSwitchFromParentToSavedCardAtLengthLimits(): void
    {
        $builder = $this->builder->setShopId('shop')->setPassword('secret')->setOrderId(str_repeat('a', 127))
            ->setSubtotal('10.00')->setParentOrderId(str_repeat('b', 127))->setParentShopId('other')
            ->setMerchantOrderId(str_repeat('я', 256));
        $this->assertSame(str_repeat('b', 127), $builder->toArray()['Parent_Order_IDP']);
        $fields = $builder->setParentOrderId(null)->setParentShopId(null)
            ->setCustomerId(str_repeat('c', 64))->setCardId(str_repeat('d', 128))->toArray();
        $this->assertArrayNotHasKey('Parent_Order_IDP', $fields);
        $this->assertArrayNotHasKey('Parent_Shop_IDP', $fields);
        $this->assertSame(str_repeat('c', 64), $fields['Customer_IDP']);
        $this->assertSame(str_repeat('d', 128), $fields['Card_IDP']);
        $this->assertSame(str_repeat('я', 256), $fields['MerchantOrderId']);
    }

    /** @dataProvider invalidCombinations */
    public function testInvalidCombinationStopsBeforeHttp(array $options, string $exception, string $field): void
    {
        $builder = $this->responseContainer([])->get(RecurrentBuilder::class)
            ->setShopId('shop')->setPassword('secret')->setOrderId('new')->setSubtotal('10.00');
        $this->expectException($exception);
        $this->expectExceptionMessage($field);
        foreach ($options as $setter => $value) {
            $builder->$setter($value);
        }
        $builder->process();
    }

    public function invalidCombinations(): array
    {
        $required = RequiredParameterException::class;
        $invalid = NotValidParameterException::class;
        $card = ['setCustomerId' => 'user', 'setCardId' => 'card'];
        $parent = ['setParentOrderId' => 'first'];
        return [
            [[], $required, 'Parent_Order_IDP'],
            [['setCardId' => 'card'], $required, 'Customer_IDP'],
            [['setCustomerId' => 'user'], $required, 'Card_IDP'],
            [$card + $parent, $invalid, 'Parent_Order_IDP'],
            [$parent + ['setCustomerId' => 'user'], $invalid, 'Customer_IDP'],
            [$parent + ['setCardId' => 'card'], $invalid, 'Card_IDP'],
            [$card + ['setParentShopId' => 'other'], $required, 'Parent_Order_IDP'],
            [['setCustomerId' => 'Nobody'] + $card, $invalid, 'Customer_IDP'],
            [['setCardId' => str_repeat('c', 129)] + $card, $invalid, 'Card_IDP'],
            [['setParentOrderId' => str_repeat('a', 128)], $invalid, 'Parent_Order_IDP'],
            [$parent + ['setMerchantOrderId' => str_repeat('я', 257)], $invalid, 'MerchantOrderId'],
            [$parent + ['setRecurrentType' => 0], $invalid, 'RecurrentType'],
            [$parent + ['setRecurrentType' => 4], $invalid, 'RecurrentType'],
            [$parent + ['setEndpoint' => ApiEndpoints::PAYMENT], ConfigurationException::class, 'endpoint'],
        ];
    }

    /** @dataProvider invalidResponses */
    public function testInvalidResponseIsRejected(string $body): void
    {
        $builder = $this->responseContainer([new Response(200, [], $body)])->get(RecurrentBuilder::class);
        $this->expectException(InvalidResponseException::class);
        $builder->setShopId('shop')->setPassword('secret')->setOrderId('new')
            ->setParentOrderId('first')->setSubtotal('10.00')->process();
    }

    public function invalidResponses(): array
    {
        $header = "OrderNumber;Total;Signature\n";
        $signature = strtoupper(md5('new10.00secret'));
        return [
            [''],
            ["OrderNumber;Total\nnew;10.00"],
            [$header . 'new;10.00;invalid'],
            [$header . 'new;10.01;' . $signature],
            [$header . 'other;10.00;' . strtoupper(md5('other10.00secret'))],
            [$header . 'new;10.00;' . $signature . "\nnew;10.00;invalid"],
        ];
    }

    public function testSelfServiceErrorIsNotTreatedAsUnsignedPayment(): void
    {
        $response = new Response(200, [], "ErrorCode;ErrorMessage\n28;Payment result not received");
        $container = $this->responseContainer([$response], function ($request) {
            $this->assertSame('https://api.uniteller.ru/recurrent/', (string)$request->getUri());
        });
        try {
            $container->get(RecurrentBuilder::class)->setEndpoint(ApiEndpoints::RECURRENT_SELF_SERVICE)
                ->setShopId('shop')->setPassword('secret')->setOrderId('new')
                ->setParentOrderId('first')->setSubtotal('10.00')->process();
            $this->fail('Expected Uniteller error');
        } catch (ErrorException $error) {
            $this->assertSame(28, $error->getErrorCode());
        }
    }

    public function testGetRequestName()
    {
        $this->assertSame(ApiEndpoints::RECURRENT, $this->builder->getEndpoint());
    }
}
