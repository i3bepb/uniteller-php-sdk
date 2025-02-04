<?php

namespace Tmconsulting\Uniteller\Response;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tmconsulting\Uniteller\Exception\ExceptionFactory;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Request\DecodedResponse;
use Tmconsulting\Uniteller\Request\ParserReceiptFromBase64;

/**
 * Разбирает заказы и ошибки XML-ответов.
 */
class XmlOrderResponseParser implements OrderResponseParserInterface
{
    /** @var OrderMapper */
    private $mapper;

    /**
     * @param ParserReceiptFromBase64 $parserReceipt Парсер чеков в кодировке Base64.
     */
    public function __construct(ParserReceiptFromBase64 $parserReceipt)
    {
        $this->mapper = new OrderMapper($parserReceipt);
    }

    /**
     * Проверяет ошибки Uniteller и преобразует данные ответа в заказы.
     *
     * @param DecodedResponse $response Декодированный XML-ответ с исходными HTTP-сообщениями.
     *
     * @return \Tmconsulting\Uniteller\Order\Order[] Заказы с декодированными чеками.
     *
     * @throws \Tmconsulting\Uniteller\Exception\ErrorException Если ответ содержит ошибку Uniteller.
     * @throws InvalidResponseException Если неверно указан PaymentType.
     * @throws \RuntimeException Если не удалось декодировать чеки.
     */
    public function parse(DecodedResponse $response): array
    {
        $data = $response->getData();
        $this->parseErrors($data, $response->getRequest(), $response->getResponse());

        return $this->parseOrders($data);
    }

    /**
     * Преобразует один или несколько элементов orders/order в заказы.
     *
     * @param array $data Декодированные данные XML-ответа.
     *
     * @return \Tmconsulting\Uniteller\Order\Order[]
     *
     * @throws \Exception
     */
    protected function parseOrders(array $data): array
    {
        $items = $data['orders']['order'] ?? [];
        if ($items === []) {
            return [];
        }
        if (!is_array($items)) {
            throw new InvalidResponseException('Invalid order in XML response');
        }
        if (!isset($items[0])) {
            $items = [$items];
        }

        // XML использует имена S_FIELDS в нижнем регистре. Для LoanID встречаются оба варианта.
        $fields = SFields::toArray();
        $names = array_combine(array_map('strtolower', $fields), $fields);
        $names['loan_id'] = SFields::LOAN_ID;

        $orders = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidResponseException('Invalid order in XML response');
            }
            $row = [];
            foreach ($item as $tag => $value) {
                $field = $names[strtolower($tag)] ?? null;
                if ($field === null) {
                    continue;
                }
                // XmlToArray представляет пустой тег как [], а пропущенный тег не создаёт ключа.
                if ($value === []) {
                    $value = '';
                }
                if (is_array($value) || array_key_exists($field, $row)) {
                    throw new InvalidResponseException('Invalid ' . $field . ' in order response');
                }
                $row[$field] = $value;
            }
            $orders[] = $this->mapper->map($row);
        }

        return $orders;
    }

    /**
     * Проверяет атрибуты firstcode/secondcode, а также ErrorMessage и код из ErrorCode либо Result.
     * При отсутствии кода подбирает исключение по тексту сообщения.
     *
     * @param array $data Декодированные поля XML-ответа.
     * @param RequestInterface $request Исходный HTTP-запрос.
     * @param ResponseInterface $response Исходный HTTP-ответ.
     *
     * @return void
     *
     * @throws \Tmconsulting\Uniteller\Exception\ErrorException Если ответ содержит ошибку Uniteller.
     */
    protected function parseErrors($data, RequestInterface $request, ResponseInterface $response)
    {
        $attributes = $data['@attributes'] ?? [];
        if (!empty($attributes['firstcode'])) {
            throw ExceptionFactory::create($attributes['firstcode'], $attributes['secondcode'] ?? '', $request, $response);
        }
        if (isset($data['ErrorMessage']) && isset($data['ErrorCode'])) {
            throw ExceptionFactory::create($data['ErrorCode'], $data['ErrorMessage'], $request, $response);
        }
        if (isset($data['ErrorMessage']) && isset($data['Result'])) {
            throw ExceptionFactory::create($data['Result'], $data['ErrorMessage'], $request, $response);
        }
        if (isset($data['ErrorMessage'])) {
            throw ExceptionFactory::createFromMessage($data['ErrorMessage'], $request, $response);
        }
    }
}
