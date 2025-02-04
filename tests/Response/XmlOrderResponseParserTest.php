<?php

namespace Tmconsulting\Uniteller\Tests\Response;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tmconsulting\Uniteller\Exception\ErrorException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Order\Order;
use Tmconsulting\Uniteller\Parameter\Enum\ResponsePaymentType;
use Tmconsulting\Uniteller\Request\ParserReceiptFromBase64;
use Tmconsulting\Uniteller\Request\ParserXml;
use Tmconsulting\Uniteller\Request\DecodedResponse;
use Tmconsulting\Uniteller\Response\XmlOrderResponseParser;
use Tmconsulting\Uniteller\Tests\TestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Response\XmlOrderResponseParser
 */
class XmlOrderResponseParserTest extends TestCase
{
    /**
     * @var \Tmconsulting\Uniteller\Request\ParserReceiptFromBase64
     */
    private $parserReceiptMock;

    /**
     * @var \Tmconsulting\Uniteller\Response\XmlOrderResponseParser
     */
    private $parserXml;

    protected function setUp(): void
    {
        $this->parserReceiptMock = $this->createMock(ParserReceiptFromBase64::class);
        $this->parserXml = new XmlOrderResponseParser($this->parserReceiptMock);
    }

    public function testParseOrders()
    {
        $response = $this->getStubContents('results');
        $data = (new ParserXml())->parse($response);
        $orders = $this->parseOrders($data);
        $this->assertCount(2, $orders);
        $this->assertEquals('134.255.154.134', $orders[0]->getIp());
        $this->assertSame(ResponsePaymentType::BANK_CARD, $orders[0]->getPaymentType());
        $this->assertSame(ResponsePaymentType::SBP, $orders[1]->getPaymentType());
    }

    public function testParseOrdersWithEmptyData()
    {
        $result = $this->parseOrders([]);
        $this->assertSame([], $result);
    }

    public function testPaymentTypeIsOptionalAndPreservesKnownCodes(): void
    {
        $data = (new ParserXml())->parse(
            '<unitellerresult><orders>'
            . '<order><ordernumber>123</ordernumber></order>'
            . '<order><paymenttype/></order>'
            . '<order><paymenttype>01</paymenttype></order>'
            . '<order><paymenttype>3</paymenttype></order>'
            . '<order><paymenttype>14</paymenttype></order>'
            . '<order><paymenttype>15</paymenttype></order>'
            . '</orders></unitellerresult>'
        );
        $orders = $this->parseOrders($data);

        $this->assertNull($orders[0]->getPaymentType());
        $this->assertNull($orders[1]->getPaymentType());
        $this->assertSame(ResponsePaymentType::BANK_CARD, $orders[2]->getPaymentType());
        $this->assertSame(ResponsePaymentType::E_MONEY, $orders[3]->getPaymentType());
        $this->assertSame(ResponsePaymentType::SBER_PAY, $orders[4]->getPaymentType());
        $this->assertSame(ResponsePaymentType::T_PAY, $orders[5]->getPaymentType());
    }

    /** @dataProvider invalidPaymentTypes */
    public function testInvalidPaymentTypeRejectsTheResponse(string $value): void
    {
        $data = (new ParserXml())->parse(
            '<unitellerresult><orders><order><paymenttype>' . $value . '</paymenttype></order></orders></unitellerresult>'
        );

        $this->expectException(InvalidResponseException::class);
        $this->expectExceptionMessage('PaymentType');
        $this->parseOrders($data);
    }

    public function invalidPaymentTypes(): array
    {
        return [['abc'], ['13x'], ['0'], ['18'], ['1.0'], ['1e0'], ['+1'], ['<code>13</code>']];
    }

    public function testGdsPaymentPurposeIsIndependentOfFirstName()
    {
        $data = (new ParserXml())->parse(
            '<unitellerresult><orders><order><firstname>John</firstname>' .
            '<gds_payment_purpose_id>123</gds_payment_purpose_id></order></orders></unitellerresult>'
        );
        $orders = $this->parseOrders($data);

        $this->assertSame('John', $orders[0]->getFirstName());
        $this->assertSame(123, $orders[0]->getGdsPaymentPurposeId());
    }

    public function testMissingGdsPaymentPurposeDoesNotUseNumericFirstName()
    {
        $orders = $this->parseOrders(['orders' => ['order' => ['firstname' => '123']]]);

        $this->assertSame('123', $orders[0]->getFirstName());
        $this->assertNull($orders[0]->getGdsPaymentPurposeId());
    }

    public function testLoanIdAliasesAndOptionalFieldsAcrossOrders(): void
    {
        $data = (new ParserXml())->parse(
            '<unitellerresult><orders>'
            . '<order><loan_id>001</loan_id><opkcid>000123</opkcid></order>'
            . '<order><loanid>002</loanid><token_idp>000456</token_idp></order>'
            . '</orders></unitellerresult>'
        );
        $orders = $this->parseOrders($data);

        $this->assertSame('001', $orders[0]->getLoanId());
        $this->assertSame('000123', $orders[0]->getOpkcID());
        $this->assertNull($orders[0]->getTokenIdp());
        $this->assertSame('002', $orders[1]->getLoanId());
        $this->assertNull($orders[1]->getOpkcID());
        $this->assertSame('000456', $orders[1]->getTokenIdp());
    }

    /** @dataProvider invalidOrderFields */
    public function testRejectsAmbiguousOrNestedOrderFields(string $fields, string $name): void
    {
        $data = (new ParserXml())->parse(
            '<unitellerresult><orders><order>' . $fields . '</order></orders></unitellerresult>'
        );

        $this->expectException(InvalidResponseException::class);
        $this->expectExceptionMessage($name);
        $this->parseOrders($data);
    }

    public function invalidOrderFields(): array
    {
        return [
            'duplicate token' => ['<token_idp>1</token_idp><token_idp>2</token_idp>', 'Token_IDP'],
            'conflicting aliases' => ['<loanid>1</loanid><loan_id>2</loan_id>', 'LoanID'],
            'nested refund id' => ['<opkcid><value>1</value></opkcid>', 'OpkcID'],
        ];
    }

    public function testParseOrdersWithSingleOrder()
    {
        $this->parserReceiptMock->method('parse')
            ->willReturn(['receipt_data']);

        $orderData = [
            'orders' => [
                'order' => [
                    [
                        'ordernumber' => '123',
                        'receipt' => 'base64receipt',
                        'cvc2' => '1',
                        'billnumber' => '10',
                        'error_code' => '20',
                        'paymenttype' => '1',
                        'isothercard' => '1',
                        'need_confirm' => '1',
                        'sum' => '100.50',
                        'signature' => 'sig123'
                    ]
                ]
            ]
        ];

        $result = $this->parseOrders($orderData);

        $this->assertCount(1, $result);
        $this->assertInstanceOf(Order::class, $result[0]);

        /** @var \Tmconsulting\Uniteller\Order\Order $order */
        $order = $result[0];
        $this->assertSame('123', $order->getOrderNumber());
        $this->assertSame(['receipt_data'], $order->getReceipts());
        $this->assertTrue($order->isCvc2());
        $this->assertSame('10', $order->getBillNumber());
        $this->assertSame(20, $order->getErrorCode());
        $this->assertSame(1, $order->getPaymentType());
        $this->assertTrue($order->isOtherCard());
        $this->assertTrue($order->isNeedConfirm());
        $this->assertSame('100.50', $order->getSum());
    }

    public function testParseOrdersWithMultipleOrders()
    {
        $this->parserReceiptMock->method('parse')
            ->willReturn([]);

        $orderData = [
            'orders' => [
                'order' => [
                    [
                        'ordernumber' => '123',
                        'message' => 'Message 1'
                    ],
                    [
                        'ordernumber' => '456',
                        'message' => 'Message 2'
                    ]
                ]
            ]
        ];

        $result = $this->parseOrders($orderData);

        $this->assertCount(2, $result);
        $this->assertSame('123', $result[0]->getOrderNumber());
        $this->assertSame('Message 1', $result[0]->getMessage());
        $this->assertSame('456', $result[1]->getOrderNumber());
        $this->assertSame('Message 2', $result[1]->getMessage());
    }

    public function testParseOrdersWithSingleOrderNotInArray()
    {
        $this->parserReceiptMock->method('parse')
            ->willReturn([]);

        $orderData = [
            'orders' => [
                'order' => [
                    'ordernumber' => '123',
                    'message' => 'Single order'
                ]
            ]
        ];

        $result = $this->parseOrders($orderData);

        $this->assertCount(1, $result);
        $this->assertSame('123', $result[0]->getOrderNumber());
        $this->assertSame('Single order', $result[0]->getMessage());
    }

    public function testParseErrorsWithErrorCodeAndMessage()
    {
        $requestMock = $this->createMock(RequestInterface::class);
        $responseMock = $this->createMock(ResponseInterface::class);

        $errorData = [
            'Result' => '100',
            'ErrorMessage' => 'Test error'
        ];

        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Test error');

        $this->parseErrors($errorData, $requestMock, $responseMock);
    }

    public function testParseErrorsWithOnlyErrorMessage()
    {
        $requestMock = $this->createMock(RequestInterface::class);
        $responseMock = $this->createMock(ResponseInterface::class);

        $errorData = [
            'ErrorMessage' => 'Generic error'
        ];

        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Generic error');

        $this->parseErrors($errorData, $requestMock, $responseMock);
    }

    public function testResponseWithoutOrdersContainsNoOrders(): void
    {
        $this->assertSame([], $this->parseOrders(['OtherField' => 'value']));
    }

    private function parseOrders(array $data): array
    {
        return $this->parserXml->parse(new DecodedResponse(
            $data,
            $this->createMock(RequestInterface::class),
            $this->createMock(ResponseInterface::class)
        ));
    }

    private function parseErrors(array $data, RequestInterface $request, ResponseInterface $response): void
    {
        $this->parserXml->parse(new DecodedResponse($data, $request, $response));
    }
}
