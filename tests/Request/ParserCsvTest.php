<?php

namespace Tmconsulting\Uniteller\Tests\Request;

use Tmconsulting\Uniteller\Request\ParserCsv;
use Tmconsulting\Uniteller\Tests\TestCase;

class ParserCsvTest extends TestCase
{
    public function testParseSimpleCsv()
    {
        $this->assertSame([
            ['field1' => 'value1', 'field2' => 'value2']
        ], (new ParserCsv())->parse("field1,field2\nvalue1,value2"));
    }

    public function testParseEmptyCsv()
    {
        $this->assertSame([], (new ParserCsv())->parse(''));
    }

    public function testSingleColumnKeepsUnderscoreInFieldName(): void
    {
        $this->assertSame([
            ['Response_Code' => 'AS000'],
        ], (new ParserCsv())->parse("Response_Code\r\nAS000\r\n"));
    }

    public function testTrailingTabPreservesEmptyLastColumn(): void
    {
        $this->assertSame([
            ['OrderNumber' => 'order123', 'Status' => ''],
        ], (new ParserCsv())->parse("OrderNumber\tStatus\r\norder123\t\r\n"));
    }

    public function testErrorPrefixInsideCsvValueIsPreserved(): void
    {
        $this->assertSame([
            ['OrderNumber' => 'order123', 'Message' => 'ERROR: a; b'],
        ], (new ParserCsv())->parse("OrderNumber;Message\norder123;\"ERROR: a; b\""));
    }

    public function testLeavesEndpointFieldsUndecoded()
    {
        $this->assertSame([
            ['ErrorCode' => '1', 'ErrorMessage' => 'Authentication error', 'Receipt' => 'not-base64']
        ], (new ParserCsv())->parse("ErrorCode,ErrorMessage,Receipt\n1,Authentication error,not-base64"));
    }
}
