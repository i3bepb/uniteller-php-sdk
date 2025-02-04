<?php

namespace Tmconsulting\Uniteller\Request;

use ParseCsv\Csv;
use Tmconsulting\Uniteller\Exception\InvalidResponseException;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;

/**
 * Декодирует CSV с автоматическим определением разделителя и заголовков.
 */
class ParserCsv implements ParserInterface
{
    /**
     * @param string $response Тело CSV-ответа.
     *
     * @return array Массив строк с именами столбцов в качестве ключей.
     *
     * @throws InvalidResponseException Если ответ не содержит корректный CSV или сообщение об ошибке.
     */
    public function parse(string $response): array
    {
        // Табуляция в конце строки может отделять последнее пустое поле.
        $response = rtrim(ltrim($response), "\r\n");
        if (strncmp($response, "\xEF\xBB\xBF", 3) === 0) {
            $response = ltrim(substr($response, 3));
        }
        if ($response === '') {
            return [];
        }

        // ТП интернет-эквайринга, п. 8.3.1.1. Обе формы ошибки обрабатывает CsvOrderResponseParser.
        if (strncmp($response, 'ERROR:', 6) === 0) {
            $message = trim(substr($response, 6));
            if ($message === '') {
                throw new InvalidResponseException('Empty Uniteller error message');
            }

            return [['ErrorMessage' => $message]];
        }

        // ParseCsv пропускает последнюю запись с незакрытой кавычкой без сообщения об ошибке.
        if (substr_count($response, '"') % 2 !== 0) {
            throw new InvalidResponseException('Unclosed CSV field');
        }

        // Определяем разделитель только по заголовку. В названиях полей встречается «_».
        $csv = new Csv();
        $csv->auto_non_chars .= '_';
        $csv->autoDetectionForDataString($response . "\n", true, 1, $csv->auto_preferred, $csv->enclosure);
        if ($csv->error || !$csv->titles || !is_array($csv->data)) {
            throw new InvalidResponseException('Invalid CSV response');
        }

        // Без строк данных произвольный текст можно принять за заголовок пустой выборки.
        if ($csv->data === [] && !array_intersect($csv->titles, SFields::toArray())) {
            throw new InvalidResponseException('Invalid CSV header');
        }
        foreach ($csv->data as $row) {
            if (count($row) !== count($csv->titles)) {
                throw new InvalidResponseException('Invalid CSV column count');
            }
        }

        return $csv->data;
    }
}
