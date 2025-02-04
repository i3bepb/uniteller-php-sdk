<?php

namespace Tmconsulting\Uniteller\Payment;

use Tmconsulting\Uniteller\Builder\BaseBuilder;
use Tmconsulting\Uniteller\Builder\BuilderInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareTrait;
use Tmconsulting\Uniteller\Exception\Configuration\ConfigurationException;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Exception\PaymentRegistrationException;
use Tmconsulting\Uniteller\Parameter\AmountParameter;
use Tmconsulting\Uniteller\Parameter\BooleanParameter;
use Tmconsulting\Uniteller\Parameter\CallbackFieldsParameter;
use Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName;
use Tmconsulting\Uniteller\Parameter\Enum\Currency;
use Tmconsulting\Uniteller\Parameter\Enum\PaymentType;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Parameter\EnumParameter;
use Tmconsulting\Uniteller\Parameter\IntParameter;
use Tmconsulting\Uniteller\Parameter\PaymentTypeLimitsParameter;
use Tmconsulting\Uniteller\Parameter\ReceiptParameter;
use Tmconsulting\Uniteller\Parameter\RecurrentStartParameter;
use Tmconsulting\Uniteller\Parameter\ScalarParameter;
use Tmconsulting\Uniteller\Parameter\StringParameter;
use Tmconsulting\Uniteller\Parameter\UrlParameter;
use Tmconsulting\Uniteller\Receipt\Receipt;
use Tmconsulting\Uniteller\Receipt\ReceiptValidator;
use Tmconsulting\Uniteller\Support\DecimalAmount;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\Format;
use Tmconsulting\Uniteller\Request\ParserInterface;
use Tmconsulting\Uniteller\Request\RequestManager;

/**
 * Настраивает параметры POST-регистрации заказа для обычной оплаты, оплаты с чеком или преавторизации.
 * Для отправки запроса и получения платёжной ссылки вызовите process().
 *
 * @method $this setShopId(string|int|null $shopId) Идентификатор точки продажи Uniteller, до 16 символов.
 * @method string|int|null getShopId()
 * @method bool hasShopId()
 *
 * @method $this setPassword(string|null $password) Пароль точки продажи для расчёта подписи.
 * @method string|null getPassword()
 * @method bool hasPassword()
 *
 * @method $this setOrderId(string|int|null $orderId) Необязательный идентификатор заказа магазина, до 64 символов.
 * @method string|int|null getOrderId()
 * @method bool hasOrderId()
 *
 * @method $this setOrderLifetime(int|null $seconds) Время жизни заказа в секундах, кратно 60 и до 999 часов 59 минут.
 * @method int|null getOrderLifetime()
 * @method bool hasOrderLifetime()
 *
 * @method $this setSubtotal(string|int|null $subtotal) Сумма платежа. При передаче чека должна совпадать с его итогом.
 * @method string|int|null getSubtotal()
 * @method bool hasSubtotal()
 *
 * @method $this setLifetime(int|null $seconds) Время жизни платёжной формы в секундах для регистрации без фискализации.
 * @method int|null getLifetime()
 * @method bool hasLifetime()
 *
 * @method $this setReceipt(Receipt|null $receipt) Чек для фискализируемого платежа с немедленным списанием.
 * @method string|null getReceipt() Чек в Base64.
 * @method bool hasReceipt()
 *
 * @method $this setCurrency(string|null $currency) Валюта из Currency. Для фискальной преавторизации допустим RUB.
 * @method string|null getCurrency()
 * @method bool hasCurrency()
 *
 * @method $this setPreAuth(bool|null $preAuth) Признак преавторизации платежа.
 * @method string|null getPreAuth() Возвращает '1' при преавторизации.
 * @method bool hasPreAuth()
 *
 * @method $this setIsRecurrentStart(bool|int|string|null $isRecurrentStart) 1 (true), 2 (без графика и CIT), 3 (по графику).
 * @method string|null getIsRecurrentStart()
 * @method bool hasIsRecurrentStart()
 *
 * @method $this setPaymentType(string|null $paymentType) Тип из PaymentType для автоматического расчёта PaymentTypeLimits.
 * @method string|null getPaymentType()
 * @method bool hasPaymentType()
 *
 * @method $this setPaymentTypeLimits(array|null $paymentTypeLimits) Разрешённые типы оплаты и пара сумм для каждого типа.
 * @method string|null getPaymentTypeLimits() Лимиты в формате JSON.
 * @method bool hasPaymentTypeLimits()
 *
 * @method $this setUrlReturn(string|null $urlReturn) URL возврата покупателя при любом результате оплаты, до 255 символов.
 * @method string|null getUrlReturn()
 * @method bool hasUrlReturn()
 *
 * @method $this setUrlReturnOk(string|null $urlReturnOk) URL возврата после успешной оплаты, до 255 символов.
 * @method string|null getUrlReturnOk()
 * @method bool hasUrlReturnOk()
 *
 * @method $this setUrlReturnNo(string|null $urlReturnNo) URL возврата после неуспешной оплаты, до 255 символов.
 * @method string|null getUrlReturnNo()
 * @method bool hasUrlReturnNo()
 *
 * @method $this setBackUrl(string|null $backUrl) URL возврата из банковского приложения после оплаты, до 255 символов.
 * @method string|null getBackUrl()
 * @method bool hasBackUrl()
 *
 * @method $this setDeepLink(string|null $deepLink) Ссылка для возврата в мобильное приложение, до 255 символов.
 * @method string|null getDeepLink()
 * @method bool hasDeepLink()
 *
 * @method $this setCallbackFields(string[]|null $callbackFields) Поля уведомления, до 29 символов вместе с пробелами.
 * @method string|null getCallbackFields() Список полей через пробел.
 * @method bool hasCallbackFields()
 *
 * @method $this setMerchantOrderId(string|int|null $merchantOrderId) Внешний номер заказа, до 256 символов.
 * @method string|int|null getMerchantOrderId()
 * @method bool hasMerchantOrderId()
 *
 * @method $this setCustomerId(string|int|null $customerId) Идентификатор покупателя, до 64 символов.
 * @method string|int|null getCustomerId()
 * @method bool hasCustomerId()
 *
 * @method $this setCardId(string|int|null $cardId) Идентификатор зарегистрированной карты, до 128 символов.
 * @method string|int|null getCardId()
 * @method bool hasCardId()
 *
 * @method $this setTokenId(int|null $tokenId) Идентификатор привязанного счёта СБП, до 11 цифр.
 * @method int|null getTokenId()
 * @method bool hasTokenId()
 *
 * @method $this setEmail(string|null $email) Электронная почта покупателя, до 64 символов.
 * @method string|null getEmail()
 * @method bool hasEmail()
 */
class PaymentRegistrationBuilder extends BaseBuilder implements BuilderInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;
    use ValidatesPaymentOptions;

    protected $endpoint = ApiEndpoints::PAYMENT_REGISTER;

    /**
     * Связывает канонические параметры билдера с именами полей POST API.
     */
    protected function registerParameters(): void
    {
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::ORDER_ID, UnitellerParameterName::ORDER_ID, 64)
        );
        $this->parameters->add(new ScalarParameter(CanonicalParameterName::SHOP_ID, UnitellerParameterName::UPID, 16));
        $this->parameters->add(
            new IntParameter(
                CanonicalParameterName::ORDER_LIFETIME,
                UnitellerParameterName::REGISTRATION_ORDER_LIFETIME,
                1
            )
        );
        $this->parameters->add(
            new AmountParameter(CanonicalParameterName::SUBTOTAL, UnitellerParameterName::SUBTOTAL_P)
        );
        $this->parameters->add(new IntParameter(CanonicalParameterName::LIFETIME, UnitellerParameterName::LIFETIME, 1));
        $this->parameters->add(new BooleanParameter(CanonicalParameterName::PREAUTH, UnitellerParameterName::PREAUTH));
        $this->parameters->add(new ReceiptParameter(CanonicalParameterName::RECEIPT, UnitellerParameterName::RECEIPT));
        $this->parameters->add(
            new StringParameter(CanonicalParameterName::PASSWORD, UnitellerParameterName::PASSWORD, null, false)
        );
        $this->parameters->add(
            new EnumParameter(
                CanonicalParameterName::PAYMENT_TYPE,
                UnitellerParameterName::PAYMENT_TYPE,
                PaymentType::forLimits(),
                false
            )
        );
        $this->parameters->add(
            new UrlParameter(CanonicalParameterName::URL_RETURN, UnitellerParameterName::URL_RETURN, 255)
        );
        $this->parameters->add(
            new UrlParameter(CanonicalParameterName::URL_RETURN_OK, UnitellerParameterName::URL_RETURN_OK, 255)
        );
        $this->parameters->add(
            new UrlParameter(CanonicalParameterName::URL_RETURN_NO, UnitellerParameterName::URL_RETURN_NO, 255)
        );
        $this->parameters->add(
            new UrlParameter(CanonicalParameterName::BACK_URL, UnitellerParameterName::BACK_URL, 255)
        );
        $this->parameters->add(
            new StringParameter(CanonicalParameterName::DEEP_LINK, UnitellerParameterName::DEEP_LINK, 255)
        );
        $this->parameters->add(
            new EnumParameter(CanonicalParameterName::CURRENCY, UnitellerParameterName::CURRENCY, Currency::toArray())
        );
        $this->parameters->add(
            new RecurrentStartParameter(CanonicalParameterName::IS_RECURRENT_START, UnitellerParameterName::IS_RECURRENT_START)
        );
        $this->parameters->add(
            new CallbackFieldsParameter(
                CanonicalParameterName::CALLBACK_FIELDS,
                UnitellerParameterName::CALLBACK_FIELDS
            )
        );
        $this->parameters->add(
            new ScalarParameter(
                CanonicalParameterName::MERCHANT_ORDER_ID,
                UnitellerParameterName::MERCHANT_ORDER_ID,
                256,
                ';='
            )
        );
        $this->parameters->add(
            new PaymentTypeLimitsParameter(
                CanonicalParameterName::PAYMENT_TYPE_LIMITS,
                UnitellerParameterName::PAYMENT_TYPE_LIMITS
            )
        );
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::CUSTOMER_ID, UnitellerParameterName::CUSTOMER_IDP, 64)
        );
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::CARD_ID, UnitellerParameterName::CARD_IDP, 128)
        );
        $this->parameters->add(
            new IntParameter(CanonicalParameterName::TOKEN_ID, UnitellerParameterName::TOKEN_IDP, 0, 99999999999)
        );
        $this->parameters->add(new StringParameter(CanonicalParameterName::EMAIL, UnitellerParameterName::EMAIL, 64));
    }

    /**
     * @return string Адрес регистрации обычного или фискального платежа.
     */
    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * @return string Формат ответа API регистрации.
     */
    public function getResponseFormat(): string
    {
        return Format::JSON;
    }

    /**
     * Проверяет обязательные поля и ограничения выбранного сценария регистрации.
     *
     * @throws ConfigurationException При несовместимых параметрах или значениях вне диапазона.
     * @throws RequiredParameterException При отсутствии обязательного поля.
     */
    protected function validateRequired(): void
    {
        if (!$this->hasPassword()) {
            throw new RequiredParameterException(UnitellerParameterName::PASSWORD);
        }
        if (!$this->hasShopId()) {
            throw new RequiredParameterException(UnitellerParameterName::UPID);
        }
        $seconds = $this->getOrderLifetime();
        if ($seconds !== null && ($seconds % 60 !== 0 || intdiv($seconds, 3600) > 999)) {
            throw new ConfigurationException('Registration OrderLifeTime must be whole minutes up to 999:59.');
        }

        $endpoint = $this->getEndpoint();
        if ($endpoint === ApiEndpoints::PAYMENT_REGISTER) {
            $this->validateSubtotal(UnitellerParameterName::SUBTOTAL_P);
            if (!$this->hasUrlReturn() && !($this->hasUrlReturnOk() && $this->hasUrlReturnNo())) {
                throw new RequiredParameterException(
                    UnitellerParameterName::URL_RETURN
                    . ' or ' . UnitellerParameterName::URL_RETURN_OK . '/' . UnitellerParameterName::URL_RETURN_NO
                );
            }
            $this->validatePaymentOptions($this->getPaymentType());
            $this->rejectUnsupportedParameters([CanonicalParameterName::RECEIPT]);
            return;
        }
        if ($endpoint !== ApiEndpoints::FISCAL_PAYMENT_REGISTER) {
            throw new ConfigurationException('Unsupported endpoint for payment registration.');
        }

        $this->validateFiscalRecurrentStart();
        $this->validateFiscalPaymentTypes();
        $this->rejectUnsupportedParameters([CanonicalParameterName::LIFETIME, CanonicalParameterName::TOKEN_ID]);
        $this->validatePaymentOptions($this->getPaymentType());
        if ($this->getPreAuth()) {
            if ($this->hasCurrency() && $this->getCurrency() !== Currency::RUB) {
                throw new ConfigurationException('Fiscal preauthorization registration requires RUB.');
            }
            $this->validateSubtotal(UnitellerParameterName::SUBTOTAL);
            $this->rejectUnsupportedParameters([
                CanonicalParameterName::RECEIPT,
                CanonicalParameterName::BACK_URL,
                CanonicalParameterName::DEEP_LINK,
            ]);
            return;
        }

        $receipt = $this->parameters->get(CanonicalParameterName::RECEIPT)->getReceipt();
        if ($receipt === null) {
            throw new RequiredParameterException(UnitellerParameterName::RECEIPT);
        }
        ReceiptValidator::validate($receipt);
        if ($this->hasSubtotal()
            && DecimalAmount::minorUnits($this->getSubtotal()) !== DecimalAmount::minorUnits($receipt->getTotal())) {
            throw new ConfigurationException('Registration amount must match the Receipt total.');
        }
        $this->rejectUnsupportedParameters([CanonicalParameterName::CURRENCY]);
    }

    private function validateFiscalPaymentTypes(): void
    {
        /** @var PaymentTypeLimitsParameter $limits */
        $limits = $this->parameters->get(CanonicalParameterName::PAYMENT_TYPE_LIMITS);
        $types = $limits->getPaymentTypes();
        if ($types === [] && $this->hasPaymentType()) {
            $types = [$this->getPaymentType()];
        }

        $allowed = PaymentType::forFiscalRegistration((bool)$this->getPreAuth());
        if (array_diff($types, $allowed)) {
            throw new ConfigurationException(
                'Invalid PaymentTypeLimits for fiscal registration. Allowed values: ' . implode(', ', $allowed) . '.'
            );
        }
    }

    /**
     * @param string $field Имя поля суммы для выбранного сценария.
     *
     * @throws ConfigurationException Если в целой части суммы больше 10 цифр.
     * @throws RequiredParameterException Если сумма отсутствует.
     */
    private function validateSubtotal(string $field): void
    {
        if (!$this->hasSubtotal()) {
            throw new RequiredParameterException($field);
        }
        if (strlen(explode('.', (string)$this->getSubtotal())[0]) > 10) {
            throw new ConfigurationException('Registration amount allows at most 10 digits before the decimal point.');
        }
    }

    /**
     * @param string[] $names Канонические имена полей, недоступных в выбранном сценарии.
     *
     * @throws ConfigurationException Если одно из полей задано.
     */
    private function rejectUnsupportedParameters(array $names): void
    {
        foreach ($names as $name) {
            $parameter = $this->parameters->get($name);
            if ($parameter->hasValue()) {
                throw new ConfigurationException('Unsupported payment registration field: ' . $parameter->getUnitellerName() . '.');
            }
        }
    }

    /**
     * Формирует поля POST-запроса. Переводит срок заказа в формат HHH:MM, добавляет текущее
     * московское время и рассчитывает SHA-256-подпись для выбранного сценария.
     *
     * @return array<string, string|int|null> Параметры регистрации с подписью.
     * @throws ConfigurationException При недопустимых параметрах регистрации.
     * @throws RequiredParameterException При отсутствии обязательного поля.
     */
    public function toArray(): array
    {
        $parameters = parent::toArray();
        $seconds = $parameters[UnitellerParameterName::REGISTRATION_ORDER_LIFETIME] ?? null;
        $orderLifetime = $seconds === null
            ? ''
            : sprintf('%03d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
        $signed = [
            UnitellerParameterName::ORDER_ID => (string)($parameters[UnitellerParameterName::ORDER_ID] ?? ''),
            UnitellerParameterName::UPID => (string)$parameters[UnitellerParameterName::UPID],
            UnitellerParameterName::REGISTRATION_ORDER_LIFETIME => $orderLifetime,
            UnitellerParameterName::CURRENT_DATE => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow')))
                ->format('Y-m-d H:i:s'),
        ];

        if ($this->getEndpoint() === ApiEndpoints::PAYMENT_REGISTER) {
            $signed[UnitellerParameterName::SUBTOTAL_P] = (string)$parameters[UnitellerParameterName::SUBTOTAL_P];
            $signed[UnitellerParameterName::LIFETIME] = $parameters[UnitellerParameterName::LIFETIME] ?? '';
            $this->applyPaymentTypeLimits($parameters, $signed[UnitellerParameterName::SUBTOTAL_P]);
        } elseif ($this->getPreAuth()) {
            $signed[UnitellerParameterName::PREAUTH] = '1';
            $signed[UnitellerParameterName::SUBTOTAL] = (string)$parameters[UnitellerParameterName::SUBTOTAL_P];
            $this->applyPaymentTypeLimits($parameters, $signed[UnitellerParameterName::SUBTOTAL]);
            unset($parameters[UnitellerParameterName::SUBTOTAL_P], $parameters[UnitellerParameterName::CURRENCY]);
        } else {
            $signed[UnitellerParameterName::RECEIPT] = $parameters[UnitellerParameterName::RECEIPT];
            $receipt = $this->parameters->get(CanonicalParameterName::RECEIPT)->getReceipt();
            $this->applyPaymentTypeLimits($parameters, $receipt->getTotal());
            unset($parameters[UnitellerParameterName::SUBTOTAL_P], $parameters[UnitellerParameterName::PREAUTH]);
        }

        $signature = $this->signatureCreator
            ->setParameters($signed + [UnitellerParameterName::PASSWORD => $this->getPassword()])
            ->createSha256();

        return $signed + [UnitellerParameterName::SIGNATURE => $signature] + $parameters;
    }

    /**
     * Заполняет PaymentTypeLimits по выбранному способу оплаты и сумме, если лимиты не заданы.
     *
     * @param array<string, string|int|null> $parameters Параметры POST-запроса.
     * @param string|int $amount Сумма платежа или итог чека.
     */
    private function applyPaymentTypeLimits(array &$parameters, $amount): void
    {
        $this->parameters->get(CanonicalParameterName::PAYMENT_TYPE_LIMITS)->assertMatchesAmount($amount);
        $paymentType = $this->getPaymentType();
        if ($paymentType === null || isset($parameters[UnitellerParameterName::PAYMENT_TYPE_LIMITS])) {
            return;
        }
        $limits = clone $this->parameters->get(CanonicalParameterName::PAYMENT_TYPE_LIMITS);
        $limits->setValue([$paymentType => [$amount, $amount]]);
        $parameters[UnitellerParameterName::PAYMENT_TYPE_LIMITS] = $limits->getValue();
    }

    /**
     * Отправляет один POST-запрос регистрации. Коды 00 и 04 возвращают платёжную ссылку из поля Link.
     *
     * @return PaymentRegistrationResult Результат регистрации со ссылкой и идентификатором заказа.
     * @throws ConfigurationException При недопустимых параметрах или отсутствии контейнера.
     * @throws RequiredParameterException При отсутствии обязательного поля.
     * @throws \Psr\Container\NotFoundExceptionInterface При отсутствии зависимости в контейнере.
     * @throws \Psr\Http\Client\ClientExceptionInterface При ошибке HTTP-клиента.
     * @throws \Tmconsulting\Uniteller\Exception\RequestException При HTTP-статусе 4xx.
     * @throws \Tmconsulting\Uniteller\Exception\ServerErrorException При HTTP-статусе 5xx.
     * @throws InvalidResponseException При некорректном ответе регистрации.
     * @throws PaymentRegistrationException Если Uniteller вернул код отказа.
     */
    public function process(): PaymentRegistrationResult
    {
        $this->validateRequired();
        if ($this->container === null) {
            throw new ConfigurationException('Payment registration requires a container with an HTTP transport.');
        }
        $this->container->set(ParserInterface::class, Format::getParserByFormat($this->getResponseFormat()));
        $requestManager = $this->container->get(RequestManager::class);
        $response = $requestManager->executeRequest($this);
        $data = $response->getData();

        $code = $data['Code'] ?? null;
        if ($response->getResponse()->getStatusCode() !== 200 || !is_string($code) || !preg_match('/^\d{2}$/D', $code)) {
            throw new InvalidResponseException('Invalid payment registration response.');
        }
        $note = $data['Note'] ?? null;
        if ($note !== null && (!is_string($note) || mb_strlen($note, 'UTF-8') > 1024)) {
            throw new InvalidResponseException('Invalid Note in payment registration response.');
        }
        if (!in_array($code, ['00', '04'], true)) {
            throw new PaymentRegistrationException($code, $note, $response->getRequest(), $response->getResponse());
        }
        $link = $data['Link'] ?? null;
        if (!is_string($link) || strlen($link) > 500 || !filter_var($link, FILTER_VALIDATE_URL)
            || !in_array(parse_url($link, PHP_URL_SCHEME), ['https', 'http'], true)) {
            throw new InvalidResponseException('Invalid Link in payment registration response.');
        }

        $orderId = $data['OrderID'] ?? null;
        if (!is_string($orderId) || trim($orderId) === '' || mb_strlen($orderId, 'UTF-8') > 64) {
            throw new InvalidResponseException('Invalid OrderID in payment registration response.');
        }
        if ($this->hasOrderId() && $orderId !== (string)$this->getOrderId()) {
            throw new InvalidResponseException('Registration response does not match the requested order.');
        }

        return new PaymentRegistrationResult($link, $orderId, $code, $note);
    }
}
