<?php

namespace Tmconsulting\Uniteller\Recurrent;

use Tmconsulting\Uniteller\Builder\BaseBuilder;
use Tmconsulting\Uniteller\Builder\BuilderInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareTrait;
use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\AmountParameter;
use Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Parameter\IntParameter;
use Tmconsulting\Uniteller\Parameter\ScalarParameter;
use Tmconsulting\Uniteller\Parameter\StringParameter;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\Format;
use Tmconsulting\Uniteller\Request\ParserInterface;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Response\OrderResponseParserFactory;
use Tmconsulting\Uniteller\Support\ExceptionContext;

/**
 * Сценарии рекуррентного платежа.
 *
 * @method $this setShopId(string|int $shopId) Идентификатор точки продажи в системе Uniteller.
 * @method string|int|null getShopId()
 * @method bool hasShopId()
 *
 * @method $this setParentShopId(string|int|null $shopId) Идентификатор точки продажи родительского платежа.
 * @method string|int|null getParentShopId()
 * @method bool hasParentShopId()
 *
 * @method $this setPassword(string $password) Пароль для подписи запроса и проверки ответа.
 * @method string|null getPassword()
 * @method bool hasPassword()
 *
 * @method $this setLogin(string|null $login) Для совместимости. В рекуррентный запрос не передаётся.
 * @method string|null getLogin()
 * @method bool hasLogin()
 *
 * @method $this setOrderId(string|int $orderId) Идентификатор заказа в системе Merchant, соответствующий данному платежу.
 * @method string|int|null getOrderId()
 * @method bool hasOrderId()
 *
 * @method $this setParentOrderId(string|int|null $parentOrderId) Номер родительского заказа, до 127 символов.
 * @method string|int|null getParentOrderId()
 * @method bool hasParentOrderId()
 *
 * @method $this setSubtotal(string|int $subtotal) Сумма текущего рекуррентного платежа.
 * @method string|int|null getSubtotal()
 * @method bool hasSubtotal()
 *
 * @method $this setCustomerId(string|int|null $customerId) Идентификатор покупателя, до 64 символов.
 * @method string|int|null getCustomerId()
 * @method bool hasCustomerId()
 *
 * @method $this setCardId(string|int|null $cardId) Идентификатор сохранённой карты, до 128 символов.
 * @method string|int|null getCardId()
 * @method bool hasCardId()
 *
 * @method $this setMerchantOrderId(string|int|null $merchantOrderId) Внешний номер заказа, до 256 символов.
 * @method string|int|null getMerchantOrderId()
 * @method bool hasMerchantOrderId()
 *
 * @method $this setRecurrentType(int|null $recurrentType) 1 — MIT без графика, 2 — MIT по графику, 3 — CIT.
 * @method int|null getRecurrentType()
 * @method bool hasRecurrentType()
 *
 */
class RecurrentBuilder extends BaseBuilder implements BuilderInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;

    protected $endpoint = ApiEndpoints::RECURRENT;

    /**
     * @return void
     */
    protected function registerParameters(): void
    {
        // Логин. Доступен Merchant-у в Личном кабинете, пункт меню «Параметры Авторизации».
        $this->parameters->add(
            new StringParameter(CanonicalParameterName::LOGIN, UnitellerParameterName::LOGIN, null, false)
        );
        // Пароль. Доступен Merchant-у в Личном кабинете, пункт меню «Параметры Авторизации».
        $this->parameters->add(
            new StringParameter(CanonicalParameterName::PASSWORD, UnitellerParameterName::PASSWORD, null, false)
        );
        // Идентификатор точки продажи в системе Uniteller.
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::SHOP_ID, UnitellerParameterName::SHOP_IDP)
        );
        // Идентификатор точки продажи в системе Uniteller, через которую был проведён «родительский» платёж.
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::PARENT_SHOP_ID, UnitellerParameterName::PARENT_SHOP_IDP)
        );
        /**
         * Идентификатор заказа в системе Merchant, соответствующий данному платежу. Может быть любой непустой строкой
         * максимальной длиной 127 символов, не может содержать только пробелы.
         */
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::ORDER_ID, UnitellerParameterName::ORDER_IDP, 127)
        );
        /**
         * Номер (Order_IDP) «родительского» платежа в системе расчётов интернет-магазина.
         * Может быть любой непустой строкой максимальной длиной 127 символов, не может содержать только пробелы.
         */
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::PARENT_ORDER_ID, UnitellerParameterName::PARENT_ORDER_IDP, 127)
        );
        /**
         * Сумма текущего рекуррентного платежа.
         * В качестве десятичного разделителя используется точка, не более 2 знаков после разделителя. Например, 12.34
         */
        $this->parameters->add(
            new AmountParameter(CanonicalParameterName::SUBTOTAL, UnitellerParameterName::SUBTOTAL_P)
        );
        // Идентификатор Покупателя, используемый некоторыми интернет-магазинами (до 64 символов).
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::CUSTOMER_ID, UnitellerParameterName::CUSTOMER_IDP, 64)
        );
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::CARD_ID, UnitellerParameterName::CARD_IDP, 128)
        );
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::MERCHANT_ORDER_ID, UnitellerParameterName::MERCHANT_ORDER_ID, 256)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::RECURRENT_TYPE, UnitellerParameterName::RECURRENT_TYPE, 1, 3)
        );
    }

    /**
     * Проверка присутствия обязательных полей
     *
     * @return void
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    protected function validateRequired(): void
    {
        if (!$this->hasPassword()) {
            throw new RequiredParameterException(UnitellerParameterName::PASSWORD);
        }
        if (!$this->hasShopId()) {
            throw new RequiredParameterException(UnitellerParameterName::SHOP_IDP);
        }
        if (!$this->hasOrderId()) {
            throw new RequiredParameterException(UnitellerParameterName::ORDER_IDP);
        }
        if (!$this->hasSubtotal()) {
            throw new RequiredParameterException(UnitellerParameterName::SUBTOTAL_P);
        }
        if ($this->hasParentOrderId()) {
            if ($this->hasCustomerId() || $this->hasCardId()) {
                throw new NotValidParameterException('Specify either Parent_Order_IDP or Customer_IDP with Card_IDP.');
            }
            return;
        }
        if ($this->hasParentShopId()) {
            throw new RequiredParameterException(UnitellerParameterName::PARENT_ORDER_IDP);
        }
        if (!$this->hasCustomerId() && !$this->hasCardId()) {
            throw new RequiredParameterException('Parent_Order_IDP or Customer_IDP with Card_IDP');
        }
        if (!$this->hasCustomerId()) {
            throw new RequiredParameterException(UnitellerParameterName::CUSTOMER_IDP);
        }
        if (!$this->hasCardId()) {
            throw new RequiredParameterException(UnitellerParameterName::CARD_IDP);
        }
        if ($this->getCustomerId() === 'Nobody') {
            throw new NotValidParameterException('Invalid Customer_IDP: Nobody is reserved by Uniteller.');
        }
    }

    /**
     * Порядок следования полей важен т.к. иначе signature может не пройти!
     *
     * @return string Сигнатура.
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    public function getSignature(): string
    {
        $this->validateRequired();
        $arr = [
            UnitellerParameterName::SHOP_IDP => $this->getShopId(),
        ];
        if ($this->hasParentShopId()) {
            $arr[UnitellerParameterName::PARENT_SHOP_IDP] = $this->getParentShopId();
        }
        $arr[UnitellerParameterName::ORDER_IDP] = $this->getOrderId();
        $arr[UnitellerParameterName::SUBTOTAL_P] = $this->getSubtotal();
        if ($this->hasParentOrderId()) {
            $arr[UnitellerParameterName::PARENT_ORDER_IDP] = $this->getParentOrderId();
        } else {
            // Таблица 12 требует тот же порядок, что и при регистрации параметров запроса.
            $arr[UnitellerParameterName::CUSTOMER_IDP] = $this->getCustomerId();
            $arr[UnitellerParameterName::CARD_IDP] = $this->getCardId();
        }
        if ($this->hasRecurrentType()) {
            // Таблица 13 требует включить тип в подпись, но не уточняет позицию. Ставим перед паролем.
            $arr[UnitellerParameterName::RECURRENT_TYPE] = $this->getRecurrentType();
        }
        $arr[UnitellerParameterName::PASSWORD] = $this->getPassword();

        return $this->signatureCreator->setParameters($arr)->createMd5();
    }

    /**
     * @return array
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    public function toArray(): array
    {
        $arr = parent::toArray();
        $arr[UnitellerParameterName::SIGNATURE] = $this->getSignature();

        return $arr;
    }

    public function setEndpoint(string $endpoint)
    {
        if (!in_array($endpoint, [ApiEndpoints::RECURRENT, ApiEndpoints::RECURRENT_SELF_SERVICE], true)) {
            throw new ConfigurationException('Unsupported endpoint for recurring payments.');
        }

        return parent::setEndpoint($endpoint);
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * Отправляет рекуррентный платёж и разбирает заказы и ошибки в формате ответа билдера.
     *
     * @return \Tmconsulting\Uniteller\Order\Order[] Заказы из ответа Uniteller.
     *
     * @throws \Psr\Container\NotFoundExceptionInterface
     * @throws \ReflectionException
     * @throws \Throwable
     */
    public function process()
    {
        $this->container->set(ParserInterface::class, Format::getParserByFormat($this->getResponseFormat()));
        $request = $this->container->get(RequestManager::class);

        if ($this->debug) {
            $this->logger->debug(
                'uniteller.recurrent.request_prepared', ['uniteller' => ['parameters' => $this->toArray()]]
            );
        }

        try {
            $response = $request->executeRequest($this);
            $parser = $this->container->get(OrderResponseParserFactory::class)->create($this->getResponseFormat());
            $result = $parser->parse($response);
            $this->verifyResponse($response->getData());
        } catch (\Throwable $e) {
            $this->logger->error(
                'uniteller.recurrent.failed',
                ['uniteller' => [
                    'error' => ExceptionContext::fromThrowable($e),
                    'message' => ExceptionContext::logMessage($e, 'Uniteller operation failed'),
                ]]
            );
            throw $e;
        }

        return $result;
    }

    /** Пункт 8.3.3.1.1. Для подписи важна исходная запись Total, включая конечные нули. */
    private function verifyResponse(array $rows): void
    {
        if (!$rows) {
            throw new InvalidResponseException('Empty recurring payment response.');
        }
        foreach ($rows as $row) {
            $order = $row[SFields::ORDER_NUMBER] ?? '';
            $total = $row[SFields::TOTAL] ?? '';
            $signature = $row[UnitellerParameterName::SIGNATURE] ?? '';
            if ($order === '' || $order !== (string)$this->getOrderId() || $total === '' || $signature === '') {
                throw new InvalidResponseException('Missing or mismatched recurring payment fields.');
            }
            $valid = $this->signatureCreator->setParameters([
                SFields::ORDER_NUMBER => $order,
                SFields::TOTAL => $total,
                UnitellerParameterName::PASSWORD => $this->getPassword(),
            ])->verify($signature);
            if (!$valid) {
                throw new InvalidResponseException('Invalid recurring payment signature.');
            }
        }
    }

    /**
     * @return string Формат ответа.
     */
    public function getResponseFormat(): string
    {
        return Format::CSV;
    }
}
