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
 * Разбирает заказы и ошибки CSV-ответов.
 */
class CsvOrderResponseParser implements OrderResponseParserInterface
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
     * @param DecodedResponse $response Декодированный CSV-ответ с исходными HTTP-сообщениями.
     *
     * @return \Tmconsulting\Uniteller\Order\Order[] Заказы с декодированными чеками.
     *
     * @throws \Tmconsulting\Uniteller\Exception\ErrorException Если ответ содержит ошибку Uniteller.
     * @throws InvalidResponseException Если нет распознаваемых полей заказа или неверно указан PaymentType.
     * @throws \RuntimeException Если не удалось декодировать чеки.
     */
    public function parse(DecodedResponse $response): array
    {
        $data = $response->getData();
        $this->parseErrors($data, $response->getRequest(), $response->getResponse());
        if ($data && !array_intersect(array_keys($data[0]), SFields::toArray())) {
            throw new InvalidResponseException('Missing order fields in CSV response');
        }

        return $this->parseOrders($data);
    }

    /**
     * Преобразует строки CSV в заказы.
     * Отсутствующее поле чека сохраняется как null.
     *
     * @param array $data Декодированные данные CSV-ответа.
     *
     * @return \Tmconsulting\Uniteller\Order\Order[]
     *
     * @throws \RuntimeException Если не удалось декодировать чеки.
     */
    protected function parseOrders(array $data): array
    {
        $orders = [];
        foreach ($data as $item) {
            $orders[] = $this->mapper->map($item);
        }

        return $orders;
    }

    /**
     * Проверяет ErrorMessage и ErrorCode в первой строке CSV-ответа.
     * При отсутствии кода подбирает исключение по тексту сообщения.
     *
     * @param array $data Декодированные строки CSV.
     * @param \Psr\Http\Message\RequestInterface $request Исходный HTTP-запрос.
     * @param \Psr\Http\Message\ResponseInterface $response Исходный HTTP-ответ.
     *
     * @return void
     *
     * @throws \Tmconsulting\Uniteller\Exception\ErrorException
     */
    protected function parseErrors($data, RequestInterface $request, ResponseInterface $response)
    {
        $row = $data[0] ?? [];
        if (isset($row['firstcode'], $row['secondcode']) && $row['firstcode'] !== '') {
            $code = $row['firstcode'];
            $message = $row['secondcode'];
        } elseif (isset($row['ErrorCode'], $row['ErrorMessage'])) {
            $code = $row['ErrorCode'];
            $message = $row['ErrorMessage'];
        } elseif (isset($row['ErrorMessage'])) {
            throw ExceptionFactory::createFromMessage($row['ErrorMessage'], $request, $response);
        } else {
            return;
        }
        if (!preg_match('/\A[0-9]+\z/', (string)$code)) {
            throw new InvalidResponseException('Invalid CSV error code');
        }
        throw ExceptionFactory::create((int)$code, $message, $request, $response);
    }
}
