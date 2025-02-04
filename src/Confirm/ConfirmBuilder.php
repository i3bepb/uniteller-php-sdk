<?php

namespace Tmconsulting\Uniteller\Confirm;

use Tmconsulting\Uniteller\Builder\BaseBuilder;
use Tmconsulting\Uniteller\Builder\BuilderInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareTrait;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\AmountParameter;
use Tmconsulting\Uniteller\Parameter\BillNumberParameter;
use Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName;
use Tmconsulting\Uniteller\Parameter\Enum\Currency;
use Tmconsulting\Uniteller\Parameter\Enum\Language;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Parameter\EnumParameter;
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
 * Подтверждение без фискализации.
 *
 * @method $this setLogin(string|int|null $login) Логин из личного кабинета, до 64 символов.
 * @method string|int|null getLogin()
 * @method bool hasLogin()
 *
 * @method $this setPassword(string|null $password) Пароль из личного кабинета, ровно 80 символов.
 * @method string|null getPassword()
 * @method bool hasPassword()
 *
 * @method $this setBillNumber(string|int|null $billNumber) RRN из 12 цифр. Передавайте строку для сохранения ведущих нулей.
 * @method string|int|null getBillNumber()
 * @method bool hasBillNumber()
 *
 * @method $this setShopId(string|int|null $shopId) Идентификатор точки продажи, до 64 символов.
 * @method string|int|null getShopId()
 * @method bool hasShopId()
 *
 * @method $this setSubtotal(string|int|null $subtotal) Только для изменения суммы, не более суммы авторизации.
 * @method string|int|null getSubtotal()
 * @method bool hasSubtotal()
 *
 * @method $this setCurrency(string|null $currency) Валюта исходной авторизации.
 * @method string|null getCurrency()
 * @method bool hasCurrency()
 *
 * @method $this setLanguage(string $language) Код языка.
 * @method string|null getLanguage()
 * @method bool hasLanguage()
 *
 * @method $this setSFields(array $fields)
 * @method string|null getSFields()
 * @method bool hasSFields()
 */
class ConfirmBuilder extends BaseBuilder implements BuilderInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;

    /**
     * @return void
     */
    protected function registerParameters(): void
    {
        // Логин. Доступен Merchant-у в Личном кабинете, пункт меню «Параметры Авторизации».
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::LOGIN, UnitellerParameterName::LOGIN, 64)
        );
        // Пароль. Доступен Merchant-у в Личном кабинете, пункт меню «Параметры Авторизации».
        $this->parameters->add(
            new StringParameter(CanonicalParameterName::PASSWORD, UnitellerParameterName::PASSWORD)
        );
        // Номер платежа в системе Uniteller (RRN). 12 цифр.
        $this->parameters->add(
            new BillNumberParameter(CanonicalParameterName::BILLNUMBER, UnitellerParameterName::BILLNUMBER)
        );
        // Идентификатор точки продажи в системе Uniteller.
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::SHOP_ID, UnitellerParameterName::SHOP_ID, 64)
        );
        /**
         * Измененная сумма транзакции. Должна быть не более суммы исходного платежа.
         * Передается только в случае необходимости изменения суммы платежа.
         */
        $this->parameters->add(
            new AmountParameter(CanonicalParameterName::SUBTOTAL, UnitellerParameterName::SUBTOTAL_P)
        );
        /**
         * Валюта платежа. Одно из \Tmconsulting\Uniteller\Parameter\Enum\Currency.
         *
         * @see \Tmconsulting\Uniteller\Parameter\Enum\Currency
         */
        $this->parameters->add(
            new EnumParameter(CanonicalParameterName::CURRENCY, UnitellerParameterName::CURRENCY, Currency::toArray())
        );
        /**
         * Код языка интерфейса платёжной страницы (2 символа).
         *
         * @see \Tmconsulting\Uniteller\Parameter\Enum\Language
         */
        $this->parameters->add(
            new EnumParameter(CanonicalParameterName::LANGUAGE, UnitellerParameterName::LANGUAGE, Language::toArray())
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
        if (!$this->hasBillNumber()) {
            throw new RequiredParameterException(UnitellerParameterName::BILLNUMBER);
        }
        if (!$this->hasShopId()) {
            throw new RequiredParameterException(UnitellerParameterName::SHOP_ID);
        }
        if (mb_strlen($this->getPassword(), 'UTF-8') !== 80) {
            throw new NotValidParameterException('Invalid Password: expected exactly 80 characters.');
        }
    }

    /**
     * @return string
     */
    public function getEndpoint(): string
    {
        return ApiEndpoints::CONFIRM;
    }

    /**
     * @return string Формат ответа.
     */
    public function getResponseFormat(): string
    {
        return Format::CSV;
    }

    /**
     * Отправляет подтверждение и разбирает заказы и ошибки в формате CSV.
     *
     * @return \Tmconsulting\Uniteller\Order\Order[] Заказы из ответа Uniteller.
     *
     * @throws \Throwable При ошибке подготовки запроса, отправки или разбора ответа.
     */
    public function process()
    {
        $this->container->set(ParserInterface::class, Format::getParserByFormat($this->getResponseFormat()));
        $requestManager = $this->container->get(RequestManager::class);

        if ($this->debug) {
            $this->logger->debug(
                'uniteller.confirm.request_prepared', ['uniteller' => ['parameters' => $this->toArray()]]
            );
        }

        try {
            $response = $requestManager->executeRequest($this);
            $parser = $this->container->get(OrderResponseParserFactory::class)->create($this->getResponseFormat());
            $result = $parser->parse($response);
        } catch (\Throwable $e) {
            $this->logger->error(
                'uniteller.confirm.failed',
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
