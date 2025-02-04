<?php

namespace Tmconsulting\Uniteller\Cancel;

use Tmconsulting\Uniteller\Exception\ExceptionFactory;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Request\DecodedResponse;
use Tmconsulting\Uniteller\Request\ParserReceiptFromBase64;

/**
 * Разбирает результат отмены: декодирует чеки и проверяет код ошибки Uniteller.
 */
class CancelResultParser
{
    /** @var ParserReceiptFromBase64 Парсер фискальных чеков из поля Receipt. */
    private $parserReceipt;

    /**
     * @param ParserReceiptFromBase64 $parserReceipt Парсер чеков в кодировке Base64.
     */
    public function __construct(ParserReceiptFromBase64 $parserReceipt)
    {
        $this->parserReceipt = $parserReceipt;
    }

    /**
     * @param DecodedResponse $response Декодированный JSON-ответ с исходными HTTP-сообщениями.
     *
     * @return FiscalCancelResult Результат отмены с декодированными чеками.
     *
     * @throws \Tmconsulting\Uniteller\Exception\ErrorException Если Code отличается от строки «00».
     * @throws InvalidResponseException При некорректном ответе.
     */
    public function parse(DecodedResponse $response): FiscalCancelResult
    {
        $data = $response->getData();
        $code = $data['Code'] ?? null;
        // Некоторые старые ответы содержат однозначный код ошибки.
        if (!is_string($code) || !preg_match('/^\d{1,2}$/D', $code)) {
            throw new InvalidResponseException('Invalid Code in fiscal cancellation response.');
        }

        $note = $data['Note'] ?? null;
        if ($note !== null && !is_string($note)) {
            throw new InvalidResponseException('Invalid Note in fiscal cancellation response.');
        }
        if ($code !== '00') {
            throw ExceptionFactory::create(
                (int) $code, $note ?? '', $response->getRequest(), $response->getResponse()
            );
        }

        foreach (['Status', 'Balance', 'Receipt'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                throw new InvalidResponseException("Invalid {$field} in fiscal cancellation response.");
            }
        }

        if (isset($data['Receipt'])) {
            try {
                $data['Receipt'] = $data['Receipt'] === '' ? [] : $this->parserReceipt->parse($data['Receipt']);
            } catch (\Throwable $e) {
                throw new InvalidResponseException('Invalid Receipt in fiscal cancellation response.', 0, $e);
            }
        }

        return new FiscalCancelResult($data);
    }
}
