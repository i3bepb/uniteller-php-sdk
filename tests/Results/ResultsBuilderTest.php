<?php

namespace Tmconsulting\Uniteller\Tests\Results;

use Psr\Log\LoggerInterface;
use Tmconsulting\Uniteller\Dependency\Container;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\EMoneyType;
use Tmconsulting\Uniteller\Parameter\Enum\MeanType;
use Tmconsulting\Uniteller\Parameter\Enum\PaymentsResults;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Parameter\Enum\Success;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Results\ResultsBuilder;
use Tmconsulting\Uniteller\Signature\Signature;
use Tmconsulting\Uniteller\Tests\TestCase;

/**
 * @coversDefaultClass \Tmconsulting\Uniteller\Results\ResultsBuilder
 */
class ResultsBuilderTest extends TestCase
{
    /**
     * @var \Psr\Log\LoggerInterface
     */
    private $logger;
    /**
     * @var \Tmconsulting\Uniteller\Results\ResultsBuilder
     */
    private $builder;

    protected function setUp(): void
    {
        $this->logger = $this->createMock(LoggerInterface::class);
        $signatureCreator = $this->createMock(Signature::class);

        $this->builder = new ResultsBuilder($signatureCreator);
        $this->builder->setLogger($this->logger);

        // Настройка базовых параметров, необходимых для всех запросов
        $this->builder->setShopId('test_shop');
        $this->builder->setLogin('test_login');
        $this->builder->setPassword('test_password');
    }

    public static function dataProviderSetGetOrderId(): array
    {
        return [
            [101, '101'],
            ['53c0714c-b036-408c-aeb6-58eb50f71098', '53c0714c-b036-408c-aeb6-58eb50f71098'],
        ];
    }

    /**
     * @param $set
     * @param string $get
     *
     * @dataProvider dataProviderSetGetOrderId
     */
    public function testSetGetOrderId($set, string $get)
    {
        $this->builder->setOrderId($set);
        $this->assertEquals($get, $this->builder->getOrderId());
    }

    public static function dataProviderSetGetSuccess(): array
    {
        return [
            [Success::SUCCESSFUL, 1],
            [Success::ALL, 2],
            [Success::FAILED, 0],
        ];
    }

    /**
     * @dataProvider dataProviderSetGetSuccess
     */
    public function testSetGetSuccess($set, $get)
    {
        $this->builder->setSuccess($set);
        $this->assertEquals($get, $this->builder->getSuccess());
    }

    public function testSetSuccessInvalid()
    {
        $this->expectException(NotValidParameterException::class);
        $this->builder->setSuccess(999);
    }

    public function testGetSuccessNotSet()
    {
        $this->assertNull($this->builder->getSuccess());
    }

    public function testDateSetters()
    {
        $year = (int) date('Y') - 1;
        $date = new \DateTime(sprintf('%04d-01-15 14:30:00', $year));

        // Тест для setStart
        $this->builder->setStart($date, true);
        $this->assertEquals(15, $this->builder->getStartDay());
        $this->assertEquals(1, $this->builder->getStartMonth());
        $this->assertEquals($year, $this->builder->getStartYear());
        $this->assertEquals(14, $this->builder->getStartHour());
        $this->assertEquals(30, $this->builder->getStartMin());

        // Тест для setEnd
        $this->builder->setEnd($date, false);
        $this->assertEquals(15, $this->builder->getEndDay());
        $this->assertEquals(1, $this->builder->getEndMonth());
        $this->assertEquals($year, $this->builder->getEndYear());
        $this->assertNull($this->builder->getEndHour());
        $this->assertNull($this->builder->getEndMin());
    }

    public static function dataProviderSetGetPaymentsResultsValid(): array
    {
        return [
            [PaymentsResults::ALL_PAYMENTS, 2],
            [PaymentsResults::LAST_PAYMENT, 0],
            [PaymentsResults::SUCCESSFUL_PAYMENTS, 1],
            [PaymentsResults::LAST_PAYMENT_AND_SUCCESSFUL_RETURNS, 3],
        ];
    }

    /**
     * @dataProvider dataProviderSetGetPaymentsResultsValid
     */
    public function testSetGetPaymentsResultsValid($set, $get)
    {
        $this->builder->setPaymentsResults($set);
        $this->assertEquals($get, $this->builder->getPaymentsResults());
    }

    public function testSetPaymentsResultsInvalid()
    {
        $this->expectException(NotValidParameterException::class);
        $this->builder->setPaymentsResults(999);
    }

    public function testSetFields()
    {
        $fields = [SFields::STATUS, SFields::ORDER_NUMBER];
        $this->builder->setSFields($fields);
        $this->assertEquals('OrderNumber;Status', $this->builder->getSFields());
    }

    public function testGetRequestName()
    {
        $this->assertEquals(ApiEndpoints::RESULTS, $this->builder->getEndpoint());
    }

    public function testProcessSuccess()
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

    public function testGetStartNotSet()
    {
        $this->assertNull($this->builder->getStartDay());
        $this->assertNull($this->builder->getStartHour());
        $this->assertNull($this->builder->getStartMin());
        $this->assertNull($this->builder->getStartMonth());
        $this->assertNull($this->builder->getStartYear());
    }

    public function testGetEndNotSet()
    {
        $this->assertNull($this->builder->getEndDay());
        $this->assertNull($this->builder->getEndHour());
        $this->assertNull($this->builder->getEndMin());
        $this->assertNull($this->builder->getEndMonth());
        $this->assertNull($this->builder->getEndYear());
    }

    public function testGetStartOfChangeNotSet()
    {
        $this->assertNull($this->builder->getStartDayOfChange());
        $this->assertNull($this->builder->getStartHourOfChange());
        $this->assertNull($this->builder->getStartMinOfChange());
        $this->assertNull($this->builder->getStartMonthOfChange());
        $this->assertNull($this->builder->getStartYearOfChange());
    }

    public function testGetEndOfChangeNotSet()
    {
        $this->assertNull($this->builder->getEndDayOfChange());
        $this->assertNull($this->builder->getEndHourOfChange());
        $this->assertNull($this->builder->getEndMinOfChange());
        $this->assertNull($this->builder->getEndMonthOfChange());
        $this->assertNull($this->builder->getEndYearOfChange());
    }

    public static function dataProviderDateTime(): array
    {
        $year = (int) date('Y') - 1;

        return [
            [\DateTime::createFromFormat('Y-m-d', sprintf('%04d-10-04', $year)), false, 4, 10, $year, null, null],
            [\DateTime::createFromFormat('Y-m-d H:i', sprintf('%04d-02-10 01:05', $year)), true, 10, 2, $year, 1, 5],
            [\DateTime::createFromFormat('Y-m-d H:i', sprintf('%04d-03-15 00:00', $year)), true, 15, 3, $year, 0, 0],
        ];
    }

    /**
     * @dataProvider dataProviderDateTime
     */
    public function testSetStart(
        \DateTime $set,
        bool $useHourAndMin,
        ?int $day,
        ?int $month,
        ?int $year,
        ?int $hour,
        ?int $min
    ) {
        $this->builder->setStart($set, $useHourAndMin);
        $this->assertSame($day, $this->builder->getStartDay());
        $this->assertSame($month, $this->builder->getStartMonth());
        $this->assertSame($year, $this->builder->getStartYear());
        $this->assertSame($hour, $this->builder->getStartHour());
        $this->assertSame($min, $this->builder->getStartMin());
    }

    /**
     * @dataProvider dataProviderDateTime
     */
    public function testSetStartOfChange(
        \DateTime $set,
        bool $useHourAndMin,
        ?int $day,
        ?int $month,
        ?int $year,
        ?int $hour,
        ?int $min
    ) {
        $this->builder->setStartOfChange($set, $useHourAndMin);
        $this->assertSame($day, $this->builder->getStartDayOfChange());
        $this->assertSame($month, $this->builder->getStartMonthOfChange());
        $this->assertSame($year, $this->builder->getStartYearOfChange());
        $this->assertSame($hour, $this->builder->getStartHourOfChange());
        $this->assertSame($min, $this->builder->getStartMinOfChange());
    }

    /**
     * @dataProvider dataProviderDateTime
     */
    public function testSetEnd(
        \DateTime $set,
        bool $useHourAndMin,
        ?int $day,
        ?int $month,
        ?int $year,
        ?int $hour,
        ?int $min
    ) {
        $this->builder->setEnd($set, $useHourAndMin);
        $this->assertSame($day, $this->builder->getEndDay());
        $this->assertSame($month, $this->builder->getEndMonth());
        $this->assertSame($year, $this->builder->getEndYear());
        $this->assertSame($hour, $this->builder->getEndHour());
        $this->assertSame($min, $this->builder->getEndMin());
    }

    /**
     * @dataProvider dataProviderDateTime
     */
    public function testSetEndOfChange(
        \DateTime $set,
        bool $useHourAndMin,
        ?int $day,
        ?int $month,
        ?int $year,
        ?int $hour,
        ?int $min
    ) {
        $this->builder->setEndOfChange($set, $useHourAndMin);
        $this->assertSame($day, $this->builder->getEndDayOfChange());
        $this->assertSame($month, $this->builder->getEndMonthOfChange());
        $this->assertSame($year, $this->builder->getEndYearOfChange());
        $this->assertSame($hour, $this->builder->getEndHourOfChange());
        $this->assertSame($min, $this->builder->getEndMinOfChange());
    }

    /**
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException
     */
    public function testGetShowPartlyCanceled()
    {
        $this->assertNull($this->builder->getShowPartlyCanceled());
        $this->builder->setShowPartlyCanceled(1);
        $this->assertEquals(1, $this->builder->getShowPartlyCanceled());
        $this->builder->setShowPartlyCanceled(0);
        $this->assertEquals(0, $this->builder->getShowPartlyCanceled());
        $this->expectException(NotValidParameterException::class);
        $this->builder->setShowPartlyCanceled(3);
    }

    /**
     * @covers \Tmconsulting\Uniteller\Results\ResultsBuilder::toArray
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    /** @dataProvider invalidPeriods */
    public function testInvalidResultsPeriod(array $fields, string $exception): void
    {
        foreach ($fields as $method => $value) {
            $this->builder->$method($value);
        }
        $this->expectException($exception);
        $this->builder->toArray();
    }

    public function invalidPeriods(): array
    {
        $day = new \DateTime(date('Y') . '-01-01');
        $next = (clone $day)->modify('+1 day');
        $range = ['setStart' => $day, 'setEnd' => $next];
        $missing = RequiredParameterException::class;
        $invalid = NotValidParameterException::class;
        return [
            [['setStart' => $day], $missing],
            [['setEndOfChange' => $day], $missing],
            [['setStartYear' => (int)date('Y'), 'setEnd' => $day], $missing],
            [$range + ['setEndMin' => 0], $missing],
            [$range + ['setStartHour' => 0], $missing],
            [$range + ['setEndMonth' => 2, 'setEndDay' => 31], $invalid],
            [$range + ['setStartOfChange' => $day, 'setEndOfChange' => $next], $invalid],
            [['setStart' => $next, 'setEnd' => $day], $invalid],
            [['setStartOfChange' => $day, 'setEndOfChange' => (clone $day)->modify('+7 days')], $invalid],
        ];
    }

    public function testSevenDayLimitUsesInclusiveDatesAndPreservesMidnight(): void
    {
        $start = new \DateTime(date('Y') . '-01-01 00:00:00');
        $end = (clone $start)->modify('+6 days');
        $this->builder->setStart($start)->setEnd($end);
        $this->assertSame(7, $this->builder->toArray()['EndDay']);
        $this->builder->setStart($start, true)->setEnd($end->modify('+1 day'), true);
        $this->assertSame(0, $this->builder->toArray()['StartMin']);
        $this->expectException(NotValidParameterException::class);
        $this->builder->setEndMin(1)->toArray();
    }

    public function testNotSetNotExistToArray()
    {
        $date = new \DateTime(sprintf('%04d-01-24 00:00', (int) date('Y') - 1));

        $this->builder
            ->setShopId('009999')
            ->setLogin('Roquie')
            ->setPassword('password');
        $arr = $this->builder->toArray();
        $this->assertArrayHasKey(UnitellerParameterName::SHOP_ID, $arr);
        $this->assertArrayHasKey(UnitellerParameterName::LOGIN, $arr);
        $this->assertArrayHasKey(UnitellerParameterName::PASSWORD, $arr);
        $this->assertArrayHasKey(UnitellerParameterName::FORMAT, $arr);

        $this->assertArrayNotHasKey(UnitellerParameterName::SUCCESS, $this->builder->toArray());
        $this->builder->setSuccess(Success::ALL);
        $this->assertArrayHasKey(UnitellerParameterName::SUCCESS, $this->builder->toArray());

        foreach (['', 'OfChange'] as $suffix) {
            $builder = new ResultsBuilder(new Signature());
            $builder->setShopId('shop')->setLogin(1)->setPassword('secret');
            $arr = $builder->toArray();
            foreach (['Start', 'End'] as $prefix) {
                foreach (['Day', 'Month', 'Year', 'Hour', 'Min'] as $part) {
                    $this->assertArrayNotHasKey($prefix . $part . $suffix, $arr);
                }
            }
            foreach ([true, false] as $includeTime) {
                $builder->{'setStart' . $suffix}($date, $includeTime);
                $builder->{'setEnd' . $suffix}($date, $includeTime);
                $arr = $builder->toArray();
                foreach (['Start', 'End'] as $prefix) {
                    foreach (['Day', 'Month', 'Year'] as $part) {
                        $this->assertArrayHasKey($prefix . $part . $suffix, $arr);
                    }
                    foreach (['Hour', 'Min'] as $part) {
                        $this->assertSame($includeTime, isset($arr[$prefix . $part . $suffix]));
                    }
                }
            }
        }

        $this->assertArrayNotHasKey(UnitellerParameterName::MEAN_TYPE, $this->builder->toArray());
        $this->builder->setMeanType(MeanType::VISA);
        $this->assertArrayHasKey(UnitellerParameterName::MEAN_TYPE, $this->builder->toArray());

        $this->assertArrayNotHasKey(UnitellerParameterName::E_MONEY_TYPE, $this->builder->toArray());
        $this->builder->setEMoneyType(EMoneyType::ANY);
        $this->assertArrayHasKey(UnitellerParameterName::E_MONEY_TYPE, $this->builder->toArray());

        $this->assertArrayNotHasKey(UnitellerParameterName::PAYMENTS_RESULTS, $this->builder->toArray());
        $this->builder->setPaymentsResults(PaymentsResults::ALL_PAYMENTS);
        $this->assertArrayHasKey(UnitellerParameterName::PAYMENTS_RESULTS, $this->builder->toArray());

        $this->assertArrayNotHasKey(UnitellerParameterName::SHOW_PARTLY_CANCELED, $this->builder->toArray());
        $this->builder->setShowPartlyCanceled(1);
        $this->assertArrayHasKey(UnitellerParameterName::SHOW_PARTLY_CANCELED, $this->builder->toArray());

        $this->assertSame(1, $arr[UnitellerParameterName::FORMAT]);
        $this->assertSame(1, $arr[UnitellerParameterName::HEADER1]);
        $this->assertSame(';', $arr[UnitellerParameterName::DELIMITER]);

        $this->assertArrayNotHasKey(UnitellerParameterName::S_FIELDS, $this->builder->toArray());
        $this->builder->setSFields([SFields::CARD_IDP, SFields::CURRENCY]);
        $this->assertArrayHasKey(UnitellerParameterName::S_FIELDS, $this->builder->toArray());
    }
}
