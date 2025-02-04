<?php

namespace Tmconsulting\Uniteller\Cancel;

use Tmconsulting\Uniteller\Builder\BaseBuilder;
use Tmconsulting\Uniteller\Builder\BuilderInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareTrait;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\AmountParameter;
use Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName;
use Tmconsulting\Uniteller\Parameter\Enum\Currency;
use Tmconsulting\Uniteller\Parameter\Enum\Language;
use Tmconsulting\Uniteller\Parameter\Enum\RVRReason;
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
 * Отмена или возврат платежа без фискализации.
 *
 * @method $this setShopId(string|int $shopId) Идентификатор точки продажи, до 64 символов.
 * @method string|int|null getShopId()
 * @method bool hasShopId()
 *
 * @method $this setOrderId(string|int|null $orderId) Номер заказа в системе мерчанта, до 127 символов.
 * @method string|int|null getOrderId()
 * @method bool hasOrderId()
 *
 * @method $this setBillNumber(string|int|null $billNumber) RRN исходного платежа. Строка сохраняет ведущие нули.
 * @method string|int|null getBillNumber()
 * @method bool hasBillNumber()
 *
 * @method $this setLogin(string|int|null $login) Логин для отмены по Billnumber.
 * @method string|int|null getLogin()
 * @method bool hasLogin()
 *
 * @method $this setPassword(string $password) Пароль из раздела «Параметры Авторизации».
 * @method string|null getPassword()
 * @method bool hasPassword()
 *
 * @method $this setSubtotal(string|int|null $subtotal) Сумма возврата от 0.01. При отсутствии выполняется полная отмена.
 * @method string|int|null getSubtotal()
 * @method bool hasSubtotal()
 *
 * @method $this setCurrency(string|null $currency) Код валюты исходного платежа.
 * @method string|null getCurrency()
 * @method bool hasCurrency()
 *
 * @method $this setRVRReason(int|null $reason) Причина отмены из RVRReason.
 * @method int|null getRVRReason()
 * @method bool hasRVRReason()
 *
 * @method $this setLanguage(string|null $language) Язык ответа.
 * @method string|null getLanguage()
 * @method bool hasLanguage()
 *
 * @method $this setSFields(string[]|null $fields) Поля, возвращаемые в ответе.
 * @method string|null getSFields()
 * @method bool hasSFields()
 */
class CancelBuilder extends BaseBuilder implements BuilderInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;

    /**
     * Регистрирует отправляемые параметры в порядке расчёта подписи для OrderID.
     *
     * @return void
     */
    protected function registerParameters(): void
    {
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::ORDER_ID, UnitellerParameterName::ORDER_ID, 127)
        );
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::SHOP_ID, UnitellerParameterName::SHOP_ID, 64)
        );
        $this->parameters->add(
            new AmountParameter(CanonicalParameterName::SUBTOTAL, UnitellerParameterName::SUBTOTAL_P)
        );
        $this->parameters->add(
            new EnumParameter(CanonicalParameterName::CURRENCY, UnitellerParameterName::CURRENCY, Currency::toArray())
        );
        $this->parameters->add(
            new EnumParameter(
                CanonicalParameterName::RVR_REASON,
                UnitellerParameterName::RVR_REASON,
                RVRReason::toArray()
            )
        );
        $this->parameters->add(
            new EnumParameter(CanonicalParameterName::LANGUAGE, UnitellerParameterName::LANGUAGE, Language::toArray())
        );
        $this->parameters->add(
            new SFieldsParameter(CanonicalParameterName::S_FIELDS, UnitellerParameterName::S_FIELDS)
        );
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::BILLNUMBER, UnitellerParameterName::BILLNUMBER)
        );
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::LOGIN, UnitellerParameterName::LOGIN, null, null, false)
        );
        $this->parameters->add(
            new StringParameter(CanonicalParameterName::PASSWORD, UnitellerParameterName::PASSWORD, null, false)
        );
    }

    /**
     * Проверяет параметры выбранного способа идентификации платежа.
     *
     * @return void
     *
     * @throws RequiredParameterException
     * @throws NotValidParameterException Если переданы оба идентификатора.
     */
    protected function validateRequired(): void
    {
        if (!$this->hasOrderId() && !$this->hasBillNumber()) {
            throw new RequiredParameterException(
                UnitellerParameterName::ORDER_ID . ' or ' . UnitellerParameterName::BILLNUMBER
            );
        }
        if ($this->hasOrderId() && $this->hasBillNumber()) {
            throw new NotValidParameterException('Specify either OrderID or Billnumber.');
        }
        if (!$this->hasShopId()) {
            throw new RequiredParameterException(UnitellerParameterName::SHOP_ID);
        }
        if (!$this->hasPassword()) {
            throw new RequiredParameterException(UnitellerParameterName::PASSWORD);
        }
        if ($this->hasBillNumber() && !$this->hasLogin()) {
            throw new RequiredParameterException(UnitellerParameterName::LOGIN);
        }
    }

    /**
     * Возвращает SHA-256-подпись для отмены по OrderID или null для отмены по Billnumber.
     *
     * @return string|null
     */
    public function getSignature(): ?string
    {
        $parameters = parent::toArray();

        return $this->hasOrderId() ? $this->signOrder($parameters) : null;
    }

    /**
     * @param array $parameters Отправляемые параметры в порядке из спецификации Uniteller.
     *
     * @return string
     */
    private function signOrder(array $parameters): string
    {
        $parameters[UnitellerParameterName::PASSWORD] = $this->getPassword();

        return $this->signatureCreator->setParameters($parameters)->createSha256();
    }

    /**
     * Формирует параметры запроса с подписью для OrderID или учётными данными для Billnumber.
     *
     * @return array
     */
    public function toArray(): array
    {
        $parameters = parent::toArray();
        if ($this->hasOrderId()) {
            $parameters[UnitellerParameterName::SIGNATURE] = $this->signOrder($parameters);
        } else {
            $parameters[UnitellerParameterName::LOGIN] = $this->getLogin();
            $parameters[UnitellerParameterName::PASSWORD] = $this->getPassword();
        }

        return $parameters;
    }

    /**
     * @return string
     */
    public function getEndpoint(): string
    {
        return ApiEndpoints::CANCEL;
    }

    /**
     * @return string Формат ответа. Uniteller возвращает CSV, если Format отсутствует.
     */
    public function getResponseFormat(): string
    {
        return Format::CSV;
    }

    /**
     * Отправляет отмену или возврат и разбирает CSV. Для СБП операция может ещё выполняться.
     *
     * @return \Tmconsulting\Uniteller\Order\Order[] Заказы из ответа Uniteller.
     *
     * @throws \Throwable При ошибке подготовки запроса, отправки или разбора ответа.
     */
    public function process(): array
    {
        try {
            $format = $this->getResponseFormat();
            $this->container->set(ParserInterface::class, Format::getParserByFormat($format));
            $requestManager = $this->container->get(RequestManager::class);
            $response = $requestManager->executeRequest($this);
            $parser = $this->container->get(OrderResponseParserFactory::class)->create($format);

            $orders = $parser->parse($response);
            if (!$orders) {
                throw new InvalidResponseException('Empty cancellation response.');
            }
            if ($this->hasOrderId()) {
                foreach ($orders as $order) {
                    // При выборочном S_FIELDS номер заказа может отсутствовать.
                    $number = $order->getOrderNumber();
                    if ($number !== null && $number !== (string)$this->getOrderId()) {
                        throw new InvalidResponseException('Cancellation response does not match the requested order.');
                    }
                }
            }

            return $orders;
        } catch (\Throwable $e) {
            $this->logger->error(
                'uniteller.cancel.failed',
                [
                    'uniteller' => [
                        'error' => ExceptionContext::fromThrowable($e),
                        'message' => ExceptionContext::logMessage($e, 'Uniteller operation failed'),
                    ]
                ]
            );
            throw $e;
        }
    }
}
