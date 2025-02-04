<?php

namespace Tmconsulting\Uniteller\Results;

use Tmconsulting\Uniteller\Builder\BaseBuilder;
use Tmconsulting\Uniteller\Builder\BuilderInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareTrait;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName;
use Tmconsulting\Uniteller\Parameter\Enum\EMoneyType;
use Tmconsulting\Uniteller\Parameter\Enum\MeanType;
use Tmconsulting\Uniteller\Parameter\Enum\PaymentsResults;
use Tmconsulting\Uniteller\Parameter\Enum\Success;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Parameter\EnumParameter;
use Tmconsulting\Uniteller\Parameter\IntParameter;
use Tmconsulting\Uniteller\Parameter\ScalarParameter;
use Tmconsulting\Uniteller\Parameter\SFieldsParameter;
use Tmconsulting\Uniteller\Parameter\StringParameter;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\Format;
use Tmconsulting\Uniteller\Request\ParserInterface;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Response\OrderResponseParserFactory;
use Tmconsulting\Uniteller\Support\ExceptionContext;

/**
 * Результаты оплат.
 *
 * @method $this setLogin(string|int $login) Логин. Доступен Merchant-у в Личном кабинете.
 * @method string|int|null getLogin()
 * @method bool hasLogin()
 *
 * @method $this setPassword(string|int $password) Пароль. Доступен Merchant-у в Личном кабинете.
 * @method string|null getPassword()
 * @method bool hasPassword()
 *
 * @method $this setOrderId(string|int $orderId) Идентификатор заказа в системе Merchant.
 * @method string|int|null getOrderId()
 * @method bool hasOrderId()
 *
 * @method $this setShopId(string|int $shopId) Идентификатор точки продажи в системе Uniteller.
 * @method string|int|null getShopId()
 * @method bool hasShopId()
 *
 * @method $this setSuccess(int $success) Какие операции включать в ответ.
 * @method int|null getSuccess()
 * @method bool hasSuccess()
 *
 * @method $this setStartDay(int $startDay)
 * @method int|null getStartDay()
 * @method bool hasStartDay()
 *
 * @method $this setStartMonth(int $startMonth)
 * @method int|null getStartMonth()
 * @method bool hasStartMonth()
 *
 * @method $this setStartYear(int $startYear)
 * @method int|null getStartYear()
 * @method bool hasStartYear()
 *
 * @method $this setStartHour(int|null $startHour)
 * @method int|null getStartHour()
 * @method bool hasStartHour()
 *
 * @method $this setStartMin(int|null $startMin)
 * @method int|null getStartMin()
 * @method bool hasStartMin()
 *
 * @method $this setEndDay(int $endDay)
 * @method int|null getEndDay()
 * @method bool hasEndDay()
 *
 * @method $this setEndMonth(int $endMonth)
 * @method int|null getEndMonth()
 * @method bool hasEndMonth()
 *
 * @method $this setEndYear(int $endYear)
 * @method int|null getEndYear()
 * @method bool hasEndYear()
 *
 * @method $this setEndHour(int|null $endHour)
 * @method int|null getEndHour()
 * @method bool hasEndHour()
 *
 * @method $this setEndMin(int|null $endMin)
 * @method int|null getEndMin()
 * @method bool hasEndMin()
 *
 * @method $this setStartDayOfChange(int $startDayOfChange)
 * @method int|null getStartDayOfChange()
 * @method bool hasStartDayOfChange()
 *
 * @method $this setStartMonthOfChange(int $startMonthOfChange)
 * @method int|null getStartMonthOfChange()
 * @method bool hasStartMonthOfChange()
 *
 * @method $this setStartYearOfChange(int $startYearOfChange)
 * @method int|null getStartYearOfChange()
 * @method bool hasStartYearOfChange()
 *
 * @method $this setStartHourOfChange(int|null $startHourOfChange)
 * @method int|null getStartHourOfChange()
 * @method bool hasStartHourOfChange()
 *
 * @method $this setStartMinOfChange(int|null $startMinOfChange)
 * @method int|null getStartMinOfChange()
 * @method bool hasStartMinOfChange()
 *
 * @method $this setEndDayOfChange(int $endDayOfChange)
 * @method int|null getEndDayOfChange()
 * @method bool hasEndDayOfChange()
 *
 * @method $this setEndMonthOfChange(int $endMonthOfChange)
 * @method int|null getEndMonthOfChange()
 * @method bool hasEndMonthOfChange()
 *
 * @method $this setEndYearOfChange(int $endYearOfChange)
 * @method int|null getEndYearOfChange()
 * @method bool hasEndYearOfChange()
 *
 * @method $this setEndHourOfChange(int|null $endHourOfChange)
 * @method int|null getEndHourOfChange()
 * @method bool hasEndHourOfChange()
 *
 * @method $this setEndMinOfChange(int|null $endMinOfChange)
 * @method int|null getEndMinOfChange()
 * @method bool hasEndMinOfChange()
 *
 * @method $this setMeanType(string $meanType) Тип платёжного средства.
 * @method string|null getMeanType()
 * @method bool hasMeanType()
 *
 * @method $this setEMoneyType(string $eMoneyType) Тип электронной валюты.
 * @method string|null getEMoneyType()
 * @method bool hasEMoneyType()
 *
 * @method $this setPaymentsResults(int $paymentsResults) Фильтр результатов оплат.
 * @method int|null getPaymentsResults()
 * @method bool hasPaymentsResults()
 *
 * @method $this setSFields(array $fields)
 * @method string|null getSFields()
 * @method bool hasSFields()
 */
class ResultsBuilder extends BaseBuilder implements BuilderInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;

    /**
     * @return void
     */
    protected function registerParameters(): void
    {
        // Логин. Доступен Merchant-у в Личном кабинете, пункт меню «Параметры Авторизации».
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::LOGIN, UnitellerParameterName::LOGIN)
        );
        // Пароль. Доступен Merchant-у в Личном кабинете, пункт меню «Параметры Авторизации».
        $this->parameters->add(
            new StringParameter(CanonicalParameterName::PASSWORD, UnitellerParameterName::PASSWORD)
        );
        // Идентификатор точки продажи в системе Uniteller.
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::SHOP_ID, UnitellerParameterName::SHOP_ID)
        );
        // Идентификатор заказа в системе Merchant.
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::ORDER_ID, UnitellerParameterName::SHOP_ORDER_NUMBER, 127)
        );
        /**
         * Какие операции включать в ответ.
         *
         * @see \Tmconsulting\Uniteller\Parameter\Enum\Success
         */
        $this->parameters->add(
            new EnumParameter(CanonicalParameterName::SUCCESS, UnitellerParameterName::SUCCESS, Success::toArray())
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::START_DAY, UnitellerParameterName::START_DAY, 1, 31)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::START_MONTH, UnitellerParameterName::START_MONTH, 1, 12)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::START_YEAR, UnitellerParameterName::START_YEAR, date('Y') - 2)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::START_HOUR, UnitellerParameterName::START_HOUR, 0, 23)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::START_MIN, UnitellerParameterName::START_MIN, 0, 59)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::END_DAY, UnitellerParameterName::END_DAY, 1, 31)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::END_MONTH, UnitellerParameterName::END_MONTH, 1, 12)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::END_YEAR, UnitellerParameterName::END_YEAR, date('Y') - 2)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::END_HOUR, UnitellerParameterName::END_HOUR, 0, 23)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::END_MIN, UnitellerParameterName::END_MIN, 0, 59)
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::START_DAY_OF_CHANGE,
                UnitellerParameterName::START_DAY_OF_CHANGE,
                1,
                31
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::START_MONTH_OF_CHANGE,
                UnitellerParameterName::START_MONTH_OF_CHANGE,
                1,
                12
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::START_YEAR_OF_CHANGE,
                UnitellerParameterName::START_YEAR_OF_CHANGE,
                date('Y') - 2
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::START_HOUR_OF_CHANGE,
                UnitellerParameterName::START_HOUR_OF_CHANGE,
                0,
                23
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::START_MIN_OF_CHANGE,
                UnitellerParameterName::START_MIN_OF_CHANGE,
                0,
                59
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::END_DAY_OF_CHANGE, UnitellerParameterName::END_DAY_OF_CHANGE, 1, 31
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::END_MONTH_OF_CHANGE,
                UnitellerParameterName::END_MONTH_OF_CHANGE,
                1,
                12
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::END_YEAR_OF_CHANGE,
                UnitellerParameterName::END_YEAR_OF_CHANGE,
                date('Y') - 2
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::END_HOUR_OF_CHANGE,
                UnitellerParameterName::END_HOUR_OF_CHANGE,
                0,
                23
            )
        );
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::END_MIN_OF_CHANGE, UnitellerParameterName::END_MIN_OF_CHANGE, 0, 59
            )
        );
        /**
         * Операции с каким типом платёжного средства нужно включать в отчёт.
         *
         * @see \Tmconsulting\Uniteller\Parameter\Enum\MeanType
         */
        $this->parameters->add(
            new EnumParameter(
                CanonicalParameterName::MEAN_TYPE,
                UnitellerParameterName::MEAN_TYPE,
                MeanType::toArray()
            )
        );
        /**
         * Операции с каким типом электронного платёжного средства нужно включать в отчёт.
         *
         * @see \Tmconsulting\Uniteller\Parameter\Enum\EMoneyType
         */
        $this->parameters->add(
            new EnumParameter(
                CanonicalParameterName::E_MONEY_TYPE,
                UnitellerParameterName::E_MONEY_TYPE,
                EMoneyType::toArray()
            )
        );
        /**
         * Фильтр результатов оплат (последняя, успешные, все, с возвратами).
         *
         * @see \Tmconsulting\Uniteller\Parameter\Enum\PaymentsResults
         */
        $this->parameters->add(
            new EnumParameter(
                CanonicalParameterName::PAYMENTS_RESULTS,
                UnitellerParameterName::PAYMENTS_RESULTS,
                PaymentsResults::toArray()
            )
        );
        /**
         * Будет ли возвращаться в ответе параметр Partly canceled в случае частичной отмены/возврата платежа.
         * Возможные значения: 1 или 0 (или отсутствует)
         */
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::SHOW_PARTLY_CANCELED, UnitellerParameterName::SHOW_PARTLY_CANCELED, 0, 1
            )
        );
        /**
         * Набор информационных полей, возвращаемых в ответе на запрос.
         * Если параметр не передаётся или передаётся пустое значение, то будет возвращён полный список полей.
         *
         * @see \Tmconsulting\Uniteller\Parameter\Enum\SFields
         */
        $this->parameters->add(
            new SFieldsParameter(CanonicalParameterName::S_FIELDS, UnitellerParameterName::S_FIELDS)
        );
    }

    /**
     * @param \DateTime $dateTime Начало периода создания заказа. Дата и время.
     * @param bool $useHourAndMin Использовать час и минуту.
     *
     * @return \Tmconsulting\Uniteller\Results\ResultsBuilder
     */
    public function setStart(\DateTime $dateTime, bool $useHourAndMin = false): ResultsBuilder
    {
        $this->setStartDay((int)$dateTime->format('j'));
        $this->setStartMonth((int)$dateTime->format('n'));
        $this->setStartYear((int)$dateTime->format('Y'));
        $this->setStartHour($useHourAndMin ? (int)$dateTime->format('H') : null);
        $this->setStartMin($useHourAndMin ? (int)$dateTime->format('i') : null);

        return $this;
    }

    /**
     * @param \DateTime $dateTime Конец периода создания заказа. Дата и время.
     * @param bool $useHourAndMin Использовать час и минуту.
     *
     * @return \Tmconsulting\Uniteller\Results\ResultsBuilder
     */
    public function setEnd(\DateTime $dateTime, bool $useHourAndMin = false): ResultsBuilder
    {
        $this->setEndDay((int)$dateTime->format('j'));
        $this->setEndMonth((int)$dateTime->format('n'));
        $this->setEndYear((int)$dateTime->format('Y'));
        $this->setEndHour($useHourAndMin ? (int)$dateTime->format('H') : null);
        $this->setEndMin($useHourAndMin ? (int)$dateTime->format('i') : null);

        return $this;
    }

    /**
     * @param \DateTime $dateTime Начало периода изменения заказа. Дата и время.
     * @param bool $useHourAndMin Использовать час и минуту.
     *
     * @return \Tmconsulting\Uniteller\Results\ResultsBuilder
     */
    public function setStartOfChange(\DateTime $dateTime, bool $useHourAndMin = false): ResultsBuilder
    {
        $this->setStartDayOfChange((int)$dateTime->format('j'));
        $this->setStartMonthOfChange((int)$dateTime->format('n'));
        $this->setStartYearOfChange((int)$dateTime->format('Y'));
        $this->setStartHourOfChange($useHourAndMin ? (int)$dateTime->format('H') : null);
        $this->setStartMinOfChange($useHourAndMin ? (int)$dateTime->format('i') : null);

        return $this;
    }

    /**
     * @param \DateTime $dateTime Конец периода изменения заказа. Дата и время.
     * @param bool $useHourAndMin Использовать час и минуту.
     *
     * @return \Tmconsulting\Uniteller\Results\ResultsBuilder
     */
    public function setEndOfChange(\DateTime $dateTime, bool $useHourAndMin = false): ResultsBuilder
    {
        $this->setEndDayOfChange((int)$dateTime->format('j'));
        $this->setEndMonthOfChange((int)$dateTime->format('n'));
        $this->setEndYearOfChange((int)$dateTime->format('Y'));
        $this->setEndHourOfChange($useHourAndMin ? (int)$dateTime->format('H') : null);
        $this->setEndMinOfChange($useHourAndMin ? (int)$dateTime->format('i') : null);

        return $this;
    }

    /**
     * Проверка присутствия обязательных полей.
     *
     * @return void
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    protected function validateRequired(): void
    {
        if (!$this->hasLogin()) {
            throw new RequiredParameterException(UnitellerParameterName::LOGIN);
        }
        if (!$this->hasPassword()) {
            throw new RequiredParameterException(UnitellerParameterName::PASSWORD);
        }
        if (!$this->hasShopId()) {
            throw new RequiredParameterException(UnitellerParameterName::SHOP_ID);
        }
    }

    /**
     * Return request name.
     *
     * @return string
     */
    public function getEndpoint(): string
    {
        return ApiEndpoints::RESULTS;
    }

    /**
     * @return string Формат ответа.
     */
    public function getResponseFormat(): string
    {
        return Format::CSV;
    }

    public function toArray(): array
    {
        $parameters = parent::toArray();
        $this->validatePeriod($parameters);
        $parameters[UnitellerParameterName::FORMAT] = Format::resolve($this->getResponseFormat(), $this->getEndpoint());
        // Парсер сопоставляет значения с названиями из первой строки CSV.
        $parameters[UnitellerParameterName::HEADER1] = 1;
        $parameters[UnitellerParameterName::DELIMITER] = ';';

        return $parameters;
    }

    /** Таблица 34. Периоды создания и изменения взаимоисключающие, границы включены. */
    private function validatePeriod(array $parameters): void
    {
        $hasPeriod = false;
        foreach (['', 'OfChange'] as $suffix) {
            $start = $this->readBoundary($parameters, 'Start', $suffix);
            $end = $this->readBoundary($parameters, 'End', $suffix);
            if ($start === null && $end === null) {
                continue;
            }
            if ($hasPeriod) {
                throw new NotValidParameterException('Cannot combine creation and change periods.');
            }
            if ($start === null || $end === null) {
                throw new RequiredParameterException('Start' . $suffix . ' and End' . $suffix . ' dates');
            }
            if ($start > $end || $end > $start->modify('+7 days')) {
                throw new NotValidParameterException('Invalid results period: expected an ordered range of up to 7 days.');
            }
            $hasPeriod = true;
        }
    }

    private function readBoundary(array $fields, string $prefix, string $suffix): ?\DateTimeImmutable
    {
        $year = $fields[$prefix . 'Year' . $suffix] ?? null;
        $month = $fields[$prefix . 'Month' . $suffix] ?? null;
        $day = $fields[$prefix . 'Day' . $suffix] ?? null;
        $hour = $fields[$prefix . 'Hour' . $suffix] ?? null;
        $minute = $fields[$prefix . 'Min' . $suffix] ?? null;
        if ($year === null && $month === null && $day === null && $hour === null && $minute === null) {
            return null;
        }
        if ($year === null || $month === null || $day === null || ($hour === null) !== ($minute === null)) {
            throw new RequiredParameterException($prefix . $suffix . ' date (year, month, day and optional hour/minute pair)');
        }
        if (!checkdate($month, $day, $year)) {
            throw new NotValidParameterException('Invalid calendar date for ' . $prefix . $suffix . '.');
        }
        // Сравниваем передаваемые компоненты независимо от часового пояса PHP и переходов на летнее время.
        $date = (new \DateTimeImmutable('today', new \DateTimeZone('UTC')))->setDate($year, $month, $day);
        if ($hour === null) {
            return $prefix === 'End' ? $date->setTime(23, 59, 59) : $date;
        }

        return $date->setTime($hour, $minute);
    }

    /**
     * Запрашивает результаты платежей и разбирает заказы и ошибки в формате CSV.
     *
     * @return \Tmconsulting\Uniteller\Order\Order[] Заказы из ответа Uniteller.
     *
     * @throws \Throwable
     * @throws \Tmconsulting\Uniteller\Exception\FormatNotSupportedException
     * @throws \Tmconsulting\Uniteller\Exception\EndpointNotSupportedException
     */
    public function process()
    {
        $this->container->set(ParserInterface::class, Format::getParserByFormat($this->getResponseFormat()));
        $request = $this->container->get(RequestManager::class);

        $eventPrefix = $this->getEndpoint() === ApiEndpoints::FISCAL_RESULTS
            ? 'uniteller.fiscal_results' : 'uniteller.results';

        if ($this->debug) {
            $this->logger->debug(
                $eventPrefix . '.request_prepared', ['uniteller' => ['parameters' => $this->toArray()]]
            );
        }

        try {
            $response = $request->executeRequest($this);
            $parser = $this->container->get(OrderResponseParserFactory::class)->create($this->getResponseFormat());
            $result = $parser->parse($response);
        } catch (\Throwable $e) {
            $this->logger->error(
                $eventPrefix . '.failed',
                ['uniteller' => [
                    'error' => ExceptionContext::fromThrowable($e),
                    'message' => ExceptionContext::logMessage($e, 'Uniteller operation failed'),
                ]]
            );
            throw $e;
        }

        return $result;
    }
}
