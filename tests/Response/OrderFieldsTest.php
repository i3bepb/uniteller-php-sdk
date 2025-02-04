<?php

namespace Tmconsulting\Uniteller\Tests\Response;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Request\DecodedResponse;
use Tmconsulting\Uniteller\Request\Format;
use Tmconsulting\Uniteller\Request\ParserCsv;
use Tmconsulting\Uniteller\Request\ParserReceiptFromBase64;
use Tmconsulting\Uniteller\Request\ParserXml;
use Tmconsulting\Uniteller\Response\OrderResponseParserFactory;
use Tmconsulting\Uniteller\Tests\TestCase;

class OrderFieldsTest extends TestCase
{
    public function testEverySFieldIsMappedInBothFormats(): void
    {
        $fields = [];
        foreach (SFields::toArray() as $name) {
            $fields[$name] = 'value-' . $name;
        }
        $fields = array_replace($fields, [
            'OrderNumber' => '000123', 'BillNumber' => '000456', 'Status' => 'paid',
            'Date' => '10.03.2017 15:42:42', 'PacketDate' => '11.03.2017 16:43:43',
            'Sum' => '100.50', 'Total' => '0', 'PaymentType' => '13', 'Response_Code' => 'AS000',
            'CVC2' => '0', 'Error_Code' => '42', 'IsOtherCard' => '0', 'need_confirm' => '1',
            'gds_payment_purpose_id' => '20', 'EOrderData' => 'ref=001',
            'Token_IDP' => '0007', 'OpkcID' => '0008', 'QrcId' => '0009', 'LoanID' => '0010',
            'LkOrderUrl' => 'https://example.test/order?id=1&shop=2',
        ]);
        $csv = implode(';', array_keys($fields)) . "\n" . implode(';', $fields);
        $xml = '<unitellerresult><orders><order>';
        foreach ($fields as $name => $value) {
            $tag = strtolower($name);
            $xml .= '<' . $tag . '>' . htmlspecialchars($value, ENT_XML1) . '</' . $tag . '>';
        }
        $xml .= '</order></orders></unitellerresult>';

        $expected = array_replace($fields, [
            'PaymentType' => 13, 'CVC2' => 0, 'Error_Code' => 42, 'IsOtherCard' => false,
            'need_confirm' => 1, 'gds_payment_purpose_id' => 20, 'EOrderData' => ['ref' => '001'],
            'Receipt' => ['decoded'],
        ]);
        foreach ([Format::CSV => $csv, Format::XML => $xml] as $format => $body) {
            $order = $this->parse($format, $body)[0];
            $actual = $order->toArray();
            foreach ($expected as $name => $value) {
                $this->assertArrayHasKey($name, $actual, $format);
                if ($name === 'Date' || $name === 'PacketDate') {
                    $this->assertSame(strtotime($value), $actual[$name]->getTimestamp());
                    continue;
                }
                $this->assertSame($value, $actual[$name], $format . ' ' . $name);
            }
        }
    }

    public function testSelectedFieldsPreserveZerosAndEmptyToken(): void
    {
        $csv = "OrderNumber;Token_IDP;QrcId;Sum\n0;;0;0.00";
        $xml = '<unitellerresult><orders><order><ordernumber>0</ordernumber><token_idp/>'
            . '<qrcid>0</qrcid><sum>0.00</sum></order></orders></unitellerresult>';
        foreach ([Format::CSV => $csv, Format::XML => $xml] as $format => $body) {
            $order = $this->parse($format, $body)[0];
            $this->assertSame('', $order->getTokenIdp());
            $this->assertNull($order->getOpkcID());
            $this->assertNull($order->getReceipts());
            $actual = $order->toArray();
            ksort($actual);
            $this->assertSame([
                'OrderNumber' => '0', 'QrcId' => '0', 'Sum' => '0.00', 'Token_IDP' => '',
            ], $actual);
        }
    }

    public function testUnknownStatusIsPreservedWithoutTreatingItAsAKnownStatus(): void
    {
        $csv = "OrderNumber;Status\n001;FutureStatus\n002;Paid\n003;";
        $xml = '<unitellerresult><orders><order><ordernumber>001</ordernumber><status>FutureStatus</status></order>'
            . '<order><ordernumber>002</ordernumber><status>Paid</status></order>'
            . '<order><ordernumber>003</ordernumber><status/></order></orders></unitellerresult>';

        foreach ([Format::CSV => $csv, Format::XML => $xml] as $format => $body) {
            [$unknown, $known, $empty] = $this->parse($format, $body);
            $this->assertNull($unknown->getStatus());
            $this->assertSame('FutureStatus', $unknown->getRawStatus());
            $this->assertSame('FutureStatus', $unknown->toArray()['Status']);
            $this->assertSame('paid', $known->getStatus());
            $this->assertSame('Paid', $known->getRawStatus());
            $this->assertNull($empty->getStatus());
            $this->assertNull($empty->getRawStatus());
        }
    }

    public function testEOrderDataInOrderResponses(): void
    {
        $data = 'ref=001, code=a=b, count=0, note=';
        $expected = ['ref' => '001', 'code' => 'a=b', 'count' => '0', 'note' => ''];
        $csv = "OrderNumber;EOrderData\n001;\"$data\"\n002;";
        $xml = '<unitellerresult><orders><order><ordernumber>001</ordernumber>'
            . '<eorderdata>' . $data . '</eorderdata></order>'
            . '<order><ordernumber>002</ordernumber><eorderdata/></order></orders></unitellerresult>';
        foreach ([Format::CSV => $csv, Format::XML => $xml] as $format => $body) {
            [$first, $second] = $this->parse($format, $body);
            $this->assertSame($expected, $first->getEOrderData());
            $this->assertSame($expected, $first->toArray()['EOrderData']);
            $this->assertNull($second->getEOrderData());
            $this->assertArrayNotHasKey('EOrderData', $second->toArray());
        }
    }

    /** @dataProvider invalidEOrderData */
    public function testRejectsMalformedEOrderData(string $format, string $body): void
    {
        $this->expectException(InvalidResponseException::class);
        $this->expectExceptionMessage('Invalid EOrderData in order response');
        $this->parse($format, $body);
    }

    public function invalidEOrderData(): array
    {
        $cases = [];
        foreach (['ref=001, broken', '=value', 'ref=001,  =value', '0', 'ref=001,', 'ref=001, '] as $value) {
            $cases['csv ' . $value] = [Format::CSV, "OrderNumber;EOrderData\n001;\"$value\""];
            $cases['xml ' . $value] = [
                Format::XML,
                "<unitellerresult><orders><order><eorderdata>$value</eorderdata></order></orders></unitellerresult>",
            ];
        }

        return $cases;
    }

    public function testEmptyAndMissingDatesInOrderResponses(): void
    {
        $csv = "OrderNumber;Date;PacketDate\n001;;\n002;2018.07.16 10:54:05;10.03.2017 15:42:42";
        $xml = '<unitellerresult><orders><order><ordernumber>001</ordernumber><date/></order>'
            . '<order><ordernumber>002</ordernumber><date>2018-07-16 10:54:05</date>'
            . '<packetdate>10.03.2017 15:42:42</packetdate></order></orders></unitellerresult>';
        foreach ([Format::CSV => $csv, Format::XML => $xml] as $format => $body) {
            [$first, $second] = $this->parse($format, $body);
            $this->assertSame(['OrderNumber' => '001'], $first->toArray());
            $this->assertSame((new \DateTime('2018-07-16 10:54:05'))->getTimestamp(), $second->getDate()->getTimestamp());
            $this->assertSame((new \DateTime('2017-03-10 15:42:42'))->getTimestamp(), $second->getPacketDate()->getTimestamp());
        }
    }

    /** @dataProvider invalidOrderDates */
    public function testRejectsInvalidOrderDates(string $format, string $field, string $value): void
    {
        $tag = strtolower($field);
        $body = $format === Format::CSV
            ? "OrderNumber;$field\n001;$value"
            : "<unitellerresult><orders><order><$tag>$value</$tag></order></orders></unitellerresult>";

        $this->expectException(InvalidResponseException::class);
        $this->expectExceptionMessage('Invalid ' . $field . ' in order response');
        $this->parse($format, $body);
    }

    public function invalidOrderDates(): array
    {
        $cases = [];
        foreach ([Format::CSV, Format::XML] as $format) {
            foreach (['Date', 'PacketDate'] as $field) {
                foreach ([
                    '29.02.2023 12:00:00', '2024.04.31 00:00:00', '2024-05-01 24:00:00',
                    '01-01-2025 00:60:00', '0000-01-01 00:00:00', '2025-01-01', 'tomorrow', '0', 'not-a-date',
                ] as $value) {
                    $cases[$format . ' ' . $field . ' ' . $value] = [$format, $field, $value];
                }
            }
        }

        return $cases;
    }

    private function parse(string $format, string $body): array
    {
        $decoder = $format === Format::CSV ? new ParserCsv() : new ParserXml();
        $receipt = $this->createMock(ParserReceiptFromBase64::class);
        $receipt->method('parse')->with('value-Receipt')->willReturn(['decoded']);
        $parser = (new OrderResponseParserFactory($receipt))->create($format);

        return $parser->parse(new DecodedResponse(
            $decoder->parse($body),
            $this->createMock(RequestInterface::class),
            $this->createMock(ResponseInterface::class)
        ));
    }
}
