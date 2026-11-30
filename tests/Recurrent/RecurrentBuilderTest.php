<?php
/**
 * Created by gitkv.
 * E-mail: gitkv@ya.ru
 * GitHub: gitkv
 */

namespace Tmconsulting\Uniteller\Tests\Recurrent;

use Tmconsulting\Uniteller\Dependency\Container;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Recurrent\RecurrentBuilder;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Signature\Signature;
use Tmconsulting\Uniteller\Tests\TestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Recurrent\RecurrentBuilder
 */
class RecurrentBuilderTest extends TestCase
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
        $this->builder->setShopId('shop')->setOrderId('order')->setParentOrderId('parent');
        $this->expectException(RequiredParameterException::class);
        $this->expectExceptionMessage('Subtotal_P');
        $this->builder->toArray();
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

    public function testSetCallbackFormat()
    {
        $callbackFormat = 'json';
        $this->builder->setCallbackFormat($callbackFormat);
        $this->assertSame($callbackFormat, $this->builder->getCallbackFormat());
    }

    public function testGetSignature()
    {
        $this->builder->setShopId('shop')
            ->setPassword('secret')
            ->setOrderId('12345')
            ->setSubtotal('100.50')
            ->setParentOrderId('parent123')
            ->setParentShopId('shop123')
            ->setCustomerId('customer123')
            ->setCallbackFormat('json');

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
            ->setParentShopId('shop123')
            ->setCustomerId('customer123')
            ->setCallbackFormat('json');

        $result = $this->builder->toArray();

        $this->assertArrayHasKey('Shop_IDP', $result);
        $this->assertArrayHasKey('Order_IDP', $result);
        $this->assertArrayHasKey('Subtotal_P', $result);
        $this->assertArrayHasKey('Parent_Order_IDP', $result);
        $this->assertArrayHasKey('Signature', $result);
    }

    public function testProcess()
    {
        $decoded = new \Tmconsulting\Uniteller\Request\DecodedResponse(
            [['OrderNumber' => '123']],
            new \GuzzleHttp\Psr7\Request('POST', $this->builder->getEndpoint()),
            new \GuzzleHttp\Psr7\Response(200)
        );
        $requestManager = $this->createMock(RequestManager::class);
        $requestManager->expects($this->once())->method('executeRequest')->with($this->builder)->willReturn($decoded);
        $this->builder->setContainer(new Container([RequestManager::class => $requestManager]));
        $result = $this->builder->process();
        $this->assertInstanceOf(\Tmconsulting\Uniteller\Order\Order::class, $result[0]);
        $this->assertSame('123', $result[0]->getOrderNumber());
    }

    public function testGetRequestName()
    {
        $this->assertSame(ApiEndpoints::RECURRENT, $this->builder->getEndpoint());
    }
}
