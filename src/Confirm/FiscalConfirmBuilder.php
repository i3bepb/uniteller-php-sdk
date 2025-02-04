<?php

namespace Tmconsulting\Uniteller\Confirm;

use Tmconsulting\Uniteller\Builder\BaseBuilder;
use Tmconsulting\Uniteller\Builder\BuilderInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareInterface;
use Tmconsulting\Uniteller\Dependency\ContainerAwareTrait;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException;
use Tmconsulting\Uniteller\Parameter\AmountParameter;
use Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Parameter\ReceiptParameter;
use Tmconsulting\Uniteller\Parameter\ScalarParameter;
use Tmconsulting\Uniteller\Parameter\ShopIdParameter;
use Tmconsulting\Uniteller\Parameter\StringParameter;
use Tmconsulting\Uniteller\Receipt\ReceiptValidator;
use Tmconsulting\Uniteller\Request\ApiEndpoints;
use Tmconsulting\Uniteller\Request\Format;
use Tmconsulting\Uniteller\Request\ParserInterface;
use Tmconsulting\Uniteller\Request\RequestManager;
use Tmconsulting\Uniteller\Support\ExceptionContext;

/**
 * Подтверждение платежа с фискализацией.
 *
 * @method $this setPassword(string|int $password) Пароль. Доступен Merchant-у в Личном кабинете.
 * @method string|null getPassword()
 * @method bool hasPassword()
 *
 * @method $this setShopId(string|int $shopId) Идентификатор точки продажи в системе Uniteller.
 * @method string|int|null getShopId()
 * @method bool hasShopId()
 *
 * @method $this setOrderId(string|int $orderId) Идентификатор заказа в системе Merchant.
 * @method string|int|null getOrderId()
 * @method bool hasOrderId()
 *
 * @method $this setSubtotal(string|int $subtotal) Сумма оплаты.
 * @method string|int|null getSubtotal()
 * @method bool hasSubtotal()
 *
 * @method $this setReceipt(\Tmconsulting\Uniteller\Receipt\Receipt $receipt) Чек
 * @method string|null getReceipt()
 * @method bool hasReceipt()
 */
class FiscalConfirmBuilder extends BaseBuilder implements BuilderInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;

    /**
     * @return void
     */
    protected function registerParameters(): void
    {
        // Пароль. Доступен Merchant-у в Личном кабинете, пункт меню «Параметры Авторизации».
        $this->parameters->add(
            new StringParameter(CanonicalParameterName::PASSWORD, UnitellerParameterName::PASSWORD, null, false)
        );
        // Идентификатор точки продажи в системе Uniteller.
        $this->parameters->add(
            new ShopIdParameter(CanonicalParameterName::SHOP_ID, UnitellerParameterName::SHOPID)
        );
        // Идентификатор заказа в системе Merchant, соответствующий данному платежу. Строка UTF-8 длиной до 64 символов.
        $this->parameters->add(
            new ScalarParameter(CanonicalParameterName::ORDER_ID, UnitellerParameterName::ORDER_ID, 64)
        );
        // Чек
        $this->parameters->add(
            new ReceiptParameter(CanonicalParameterName::RECEIPT, UnitellerParameterName::RECEIPT)
        );
        // Уточненная сумма покупки в валюте, оговорённой в договоре с банком-эквайером.
        $this->parameters->add(
            new AmountParameter(CanonicalParameterName::SUBTOTAL, UnitellerParameterName::SUBTOTAL)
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
            throw new RequiredParameterException(UnitellerParameterName::SHOPID);
        }
        if (!$this->hasOrderId()) {
            throw new RequiredParameterException(UnitellerParameterName::ORDER_ID);
        }
        if (!$this->hasReceipt()) {
            throw new RequiredParameterException(UnitellerParameterName::RECEIPT);
        }
        if (!$this->hasSubtotal()) {
            throw new RequiredParameterException(UnitellerParameterName::SUBTOTAL);
        }
        ReceiptValidator::validate(
            $this->parameters->get(CanonicalParameterName::RECEIPT)->getReceipt(),
            $this->getSubtotal()
        );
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
        $arr = [
            UnitellerParameterName::SHOPID   => $this->getShopId(),
            UnitellerParameterName::ORDER_ID => $this->getOrderId(),
            UnitellerParameterName::SUBTOTAL => $this->getSubtotal(),
            UnitellerParameterName::PASSWORD => $this->getPassword(),
        ];
        return $this->signatureCreator->setParameters($arr)->createMd5WithoutDelimiter();
    }

    /**
     * @return string Сигнатура чека.
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    public function getReceiptSignature(): string
    {
        $arr = [
            UnitellerParameterName::SHOPID   => $this->getShopId(),
            UnitellerParameterName::ORDER_ID => $this->getOrderId(),
            UnitellerParameterName::SUBTOTAL => $this->getSubtotal(),
            UnitellerParameterName::RECEIPT  => $this->getReceipt(),
            UnitellerParameterName::PASSWORD => $this->getPassword(),
        ];

        return $this->signatureCreator->setParameters($arr)->createSha256();
    }

    /**
     * @return array
     */
    public function toArray(): array
    {
        $arr = parent::toArray();
        $arr[UnitellerParameterName::SIGNATURE] = $this->getSignature();
        $arr[UnitellerParameterName::RECEIPT_SIGNATURE] = $this->getReceiptSignature();

        return $arr;
    }

    /**
     * @return string
     */
    public function getEndpoint(): string
    {
        return ApiEndpoints::FISCAL_CONFIRM;
    }

    /**
     * @return string Формат ответа.
     */
    public function getResponseFormat(): string
    {
        return Format::XML;
    }

    /**
     * Отправляет запрос подтверждение и возвращает результат разбора XML-ответа.
     *
     * @return FiscalConfirmResult Результат запроса подтверждения.
     *
     * @throws \Throwable При ошибке подготовки запроса, отправки или разбора ответа.
     */
    public function process(): FiscalConfirmResult
    {
        $this->container->set(ParserInterface::class, Format::getParserByFormat($this->getResponseFormat()));
        $requestManager = $this->container->get(RequestManager::class);

        if ($this->debug) {
            $this->logger->debug(
                'uniteller.fiscal_confirm.request_prepared',
                ['uniteller' => ['parameters' => $this->toArray()]]
            );
        }

        try {
            $response = $requestManager->executeRequest($this);
            $data = $response->getData();
            $result = $this->container->get(FiscalConfirmResultParser::class)->parse($data);
        } catch (\Throwable $e) {
            $this->logger->error(
                'uniteller.fiscal_confirm.failed',
                [
                    'uniteller' => [
                        'error'   => ExceptionContext::fromThrowable($e),
                        'message' => ExceptionContext::logMessage($e, 'Uniteller operation failed'),
                    ]
                ]
            );
            throw $e;
        }

        return $result;
    }
}
