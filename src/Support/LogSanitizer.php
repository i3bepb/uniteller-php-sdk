<?php

namespace Tmconsulting\Uniteller\Support;

use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Request\Format;

/**
 * Подготавливает данные к записи в лог, маскируя чувствительные значения.
 */
final class LogSanitizer
{
    /**
     * Маркер, заменяющий скрытое значение целиком.
     *
     * @var string
     */
    private const MASK = '[REDACTED]';

    /**
     * Правила для полей Uniteller и контекста HTTP. Имена в самих логах не меняются.
     *
     * @var array<string, string>
     */
    private const FIELD_TYPES = [
        UnitellerParameterName::PASSWORD => 'secret',
        UnitellerParameterName::TOKEN_IDP => 'secret',
        SFields::BOOKINGCOM_PINCODE => 'secret',
        'Authorization' => 'secret',
        'Proxy-Authorization' => 'secret',
        'Cookie' => 'secret',
        'Set-Cookie' => 'secret',
        UnitellerParameterName::RECEIPT => 'receipt',
        'Receipts' => 'receipt',
        SFields::CARD_NUMBER => 'card',
        UnitellerParameterName::CARD_IDP => 'personal',
        UnitellerParameterName::E_WALLET => 'personal',
        UnitellerParameterName::EMAIL => 'personal',
        UnitellerParameterName::PHONE => 'personal',
        UnitellerParameterName::PHONE_VERIFIED => 'personal',
        UnitellerParameterName::DEST_PHONE_NUM => 'personal',
        UnitellerParameterName::FIRST_NAME => 'personal',
        UnitellerParameterName::LAST_NAME => 'personal',
        UnitellerParameterName::MIDDLE_NAME => 'personal',
        UnitellerParameterName::ADDRESS => 'personal',
        UnitellerParameterName::COUNTRY => 'personal',
        UnitellerParameterName::STATE => 'personal',
        UnitellerParameterName::CITY => 'personal',
        UnitellerParameterName::ZIP => 'personal',
        UnitellerParameterName::CUSTOMER_IDP => 'personal',
        UnitellerParameterName::I_DATA => 'personal',
        UnitellerParameterName::SIGNATURE => 'personal',
        UnitellerParameterName::RECEIPT_SIGNATURE => 'personal',
        SFields::CARD_HOLDER => 'personal',
        SFields::IP_ADDRESS => 'personal',
        'uri' => 'url',
        'url' => 'url',
        UnitellerParameterName::URL_RETURN => 'url',
        UnitellerParameterName::URL_RETURN_OK => 'url',
        UnitellerParameterName::URL_RETURN_NO => 'url',
        UnitellerParameterName::BACK_URL => 'url',
        UnitellerParameterName::DEEP_LINK => 'url',
        SFields::LK_ORDER_URL => 'url',
    ];

    /**
     * Возвращает копию параметров с замаскированными чувствительными данными.
     *
     * Рекурсивно обрабатывает массивы и распознаёт специальные поля headers, body, raw_post, uri, url и query.
     * Формат произвольных строковых значений по их содержимому не определяется.
     *
     * Секреты заменяются целиком независимо от политики. Персональные данные и чеки скрываются только
     * при включённой настройке маскирования. Чеки обрабатываются как непрозрачные значения:
     * заменяются целиком на MASK либо возвращаются без изменений, без разбора их содержимого.
     *
     * @param array $parameters Параметры или структурированный контекст записи.
     * @param \Tmconsulting\Uniteller\Support\LoggingPolicy $policy Политика маскирования данных.
     * @param int $depth Текущая глубина обработки; при достижении 64 вложенные массивы скрываются целиком.
     *
     * @return array Обработанная копия параметров с сохранением ключей.
     */
    public static function sanitize(array $parameters, LoggingPolicy $policy, int $depth = 0): array
    {
        $contentType = self::contentType($parameters['headers'] ?? []);
        foreach ($parameters as $key => $value) {
            $name = (string)$key;
            $type = self::fieldType($name);
            if (self::shouldMask($type, $value, $policy)) {
                $parameters[$key] = self::MASK;
            } elseif ($type === 'receipt') {
                continue;
            } elseif (is_array($value)) {
                $parameters[$key] = $depth < 64 ? self::sanitize($value, $policy, $depth + 1) : self::MASK;
            } elseif (is_string($value)) {
                if ($value === self::MASK) {
                    continue;
                }
                if (in_array($name, ['body', 'raw_post'], true)) {
                    if ($name === 'body' && array_key_exists('expected_format', $parameters)) {
                        $expectedFormat = $parameters['expected_format'];
                        $parameters = array_replace($parameters, self::sanitizeBodyDetails(
                            $value,
                            $policy,
                            $contentType,
                            $depth + 1,
                            is_string($expectedFormat) ? $expectedFormat : null
                        ));
                    } else {
                        $parameters[$key] = self::sanitizeBody($value, $policy, $contentType, $depth + 1);
                    }
                } elseif ($type === 'url') {
                    $parameters[$key] = self::sanitizeUrl($value, $policy, $depth + 1);
                } elseif (in_array($name, ['query', 'querystring'], true)) {
                    $parameters[$key] = self::sanitizeBody($value, $policy, 'application/x-www-form-urlencoded', $depth + 1);
                }
            } elseif (is_object($value)) {
                // Never hand arbitrary objects (and their internal HTTP data) to a log formatter.
                $parameters[$key] = '[object ' . get_class($value) . ']';
            }
        }

        return $parameters;
    }

    /**
     * Подготавливает к логированию параметры вычисления подписи.
     *
     * Маскирует значения по документированным именам полей Uniteller.
     * Те же ключи используются для исходных параметров и промежуточных хешей,
     * поэтому пароль и персональные данные скрываются в обоих представлениях.
     *
     * @param array $parameters Параметры вычисления подписи в порядке их передачи.
     * @param \Tmconsulting\Uniteller\Support\LoggingPolicy $policy Политика маскирования данных.
     *
     * @return array Обработанная копия параметров подписи.
     */
    public static function sanitizeSignatureParameters(array $parameters, LoggingPolicy $policy): array
    {
        return self::sanitize($parameters, $policy);
    }

    /**
     * Подготавливает URL к логированию, маскируя параметры строки запроса.
     *
     * Сохраняет схему, хост, порт и путь; имя пользователя, пароль и фрагмент в результат не включаются.
     * Query-параметры обрабатываются как form-urlencoded. Содержимое пути не маскируется.
     *
     * @param string $uri Исходный URL.
     * @param \Tmconsulting\Uniteller\Support\LoggingPolicy $policy Политика маскирования query-параметров.
     * @param int $depth Глубина вложенности URL в контексте.
     *
     * @return string Обработанный URL или маркер [invalid URL], если parse_url() завершился ошибкой.
     */
    public static function sanitizeUrl(string $uri, LoggingPolicy $policy, int $depth = 0): string
    {
        $parts = parse_url($uri);
        if ($parts === false) {
            return '[invalid URL]';
        }
        $result = isset($parts['scheme']) ? $parts['scheme'] . ':' : '';
        if (isset($parts['host'])) {
            $result .= '//' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        }
        $result .= $parts['path'] ?? '';
        if (isset($parts['query'])) {
            $result .= '?' . self::sanitizeBody($parts['query'], $policy, 'application/x-www-form-urlencoded', $depth + 1);
        }

        return $result;
    }

    /**
     * Подготавливает строковое тело сообщения к логированию.
     *
     * Определяет JSON, XML и CSV по содержимому и Content-Type. Для form-urlencoded нужен явно указанный тип.
     * После разбора маскирует поля и заново сериализует данные, поэтому исходное форматирование может измениться.
     * XML загружается без сетевого доступа. Тела с внешним DTD или объявлениями сущностей пропускаются.
     *
     * Некорректное или неподдерживаемое тело заменяется маркером его размера.
     * При глубине больше 64 возвращается маркер маскирования целого значения.
     * Пустая строка и строка только из пробельных символов возвращаются без изменений в пределах допустимой глубины.
     *
     * @param string $body Исходное тело сообщения.
     * @param \Tmconsulting\Uniteller\Support\LoggingPolicy $policy Политика маскирования данных.
     * @param string $contentType Тип содержимого в нижнем регистре; пустая строка включает определение по содержимому.
     * @param int $depth Текущая глубина обработки вложенных данных.
     *
     * @return string Обработанное тело или маркер, заменяющий его содержимое.
     */
    public static function sanitizeBody(string $body, LoggingPolicy $policy, string $contentType = '', int $depth = 0): string
    {
        return self::sanitizeBodyDetails($body, $policy, $contentType, $depth)['body'];
    }

    /**
     * @return array Обработанное тело с определённым форматом или кодом ошибки разбора.
     */
    private static function sanitizeBodyDetails(
        string $body,
        LoggingPolicy $policy,
        string $contentType,
        int $depth,
        ?string $expectedFormat = null
    ): array {
        if ($body === '') {
            return ['body' => ''];
        }
        if ($depth > 64) {
            return ['body' => self::MASK];
        }
        $payload = strncmp($body, "\xEF\xBB\xBF", 3) === 0 ? substr($body, 3) : $body;
        $trimmed = ltrim($payload);
        if ($trimmed === '') {
            return ['body' => $body];
        }
        if ($trimmed[0] === '<') {
            $candidateFormats = [Format::XML];
        } elseif ($trimmed[0] === '{' || $trimmed[0] === '[') {
            $candidateFormats = [Format::JSON];
        } else {
            $format = self::formatFromContentType($contentType);
            $candidateFormats = $format === null ? [] : [$format];
            if ($format !== 'form_urlencoded') {
                if (in_array($expectedFormat, [Format::XML, Format::JSON, Format::CSV], true)) {
                    $candidateFormats[] = $expectedFormat;
                }
                if (strpos($body, "\n") !== false) {
                    $candidateFormats[] = Format::CSV;
                }
            }
        }

        $error = null;
        foreach (array_unique($candidateFormats) as $format) {
            $sanitized = self::sanitizeBodyAs($payload, $policy, $format, $depth);
            if ($sanitized !== null) {
                return ['body' => $sanitized, 'detected_format' => $format];
            }
            $error = $error ?? 'invalid_' . $format;
        }

        return ['body' => self::omittedBody($body), 'body_parse_error' => $error ?? 'unsupported_format'];
    }

    private static function formatFromContentType(string $contentType): ?string
    {
        $mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));
        switch ($mediaType) {
            case 'application/json':
            case 'text/json':
                return Format::JSON;
            case 'application/xml':
            case 'text/xml':
                return Format::XML;
            case 'text/csv':
            case 'application/csv':
                return Format::CSV;
            case 'application/x-www-form-urlencoded':
                return 'form_urlencoded';
        }
        if (preg_match('~^[^/\s]+/[^/\s]+\+(json|xml)$~D', $mediaType, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private static function sanitizeBodyAs(string $body, LoggingPolicy $policy, string $format, int $depth): ?string
    {
        if ($format === Format::JSON) {
            $data = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                $encoded = json_encode(
                    self::sanitize($data, $policy, $depth),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
                return $encoded === false ? null : $encoded;
            }
            return null;
        }
        if ($format === Format::XML) {
            $previous = libxml_use_internal_errors(true);
            try {
                $document = new \DOMDocument();
                if (!$document->loadXML($body, LIBXML_NONET)) {
                    return null;
                }
                // Значения в объявлениях сущностей остаются в DOCTYPE даже после очистки элементов.
                $doctype = $document->doctype;
                if ($doctype && ($doctype->systemId !== '' || $doctype->entities->length > 0)) {
                    return null;
                }
                self::sanitizeXmlElement($document->documentElement, $policy, $depth);
                foreach ($document->childNodes as $child) {
                    if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                        $child->nodeValue = self::MASK;
                    }
                }
                return $document->saveXML() ?: null;
            } catch (\DOMException $exception) {
                return null;
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        }
        if ($format === 'form_urlencoded') {
            // parse_str has a configurable input-variable limit. Never log a partially parsed body.
            $limit = (int)ini_get('max_input_vars');
            if ($limit > 0 && substr_count($body, '&') + substr_count($body, ';') + 1 > $limit) {
                return null;
            }
            $invalid = false;
            set_error_handler(static function () use (&$invalid) {
                $invalid = true;
                return true;
            });
            try {
                parse_str($body, $data);
            } finally {
                restore_error_handler();
            }
            if ($invalid) {
                return null;
            }
            return http_build_query(self::sanitize($data, $policy, $depth));
        }

        return self::sanitizeCsv($body, $policy, $depth);
    }

    /**
     * Рекурсивно маскирует содержимое XML-элемента и его атрибутов на месте.
     *
     * Имя поля определяется по локальному имени элемента, а для var, field
     * и param — по атрибуту name. При включённом маскировании персональных данных
     * чеки скрываются целиком с удалением атрибутов, кроме имени поля у обёртки.
     * При выключенном маскировании элементы чеков сохраняются без обработки содержимого.
     *
     * Чувствительные значения и элементы глубже 64 заменяются маркером.
     * Вложенные JSON-строки обрабатываются через sanitizeBody(); содержимое
     * комментариев и инструкций обработки скрывается.
     *
     * @param \DOMElement $element Элемент DOM, который изменяется при обработке.
     * @param \Tmconsulting\Uniteller\Support\LoggingPolicy $policy Политика маскирования персональных данных.
     * @param int $depth Текущая глубина обхода дерева XML.
     *
     * @return void
     * @throws \DOMException
     */
    private static function sanitizeXmlElement(\DOMElement $element, LoggingPolicy $policy, int $depth = 0): void
    {
        $type = self::fieldType($element->localName);
        $nameAttribute = null;
        if (in_array(strtolower($element->localName), ['var', 'field', 'param'], true)) {
            foreach ($element->attributes as $attribute) {
                if (strcasecmp($attribute->localName, 'name') === 0) {
                    $nameAttribute = $attribute;
                    $type = self::fieldType($attribute->value);
                    break;
                }
            }
        }

        if ($depth > 64 || self::shouldMask($type, $type === 'card' ? $element->textContent : null, $policy)) {
            // У обёрток оставляем имя поля, но не значения в атрибутах или дочерних элементах.
            for ($i = $element->attributes->length - 1; $i >= 0; --$i) {
                $attribute = $element->attributes->item($i);
                if ($attribute !== $nameAttribute) {
                    $element->removeAttributeNode($attribute);
                }
            }
            $element->textContent = self::MASK;
            return;
        }
        if ($type === 'receipt') {
            return;
        }

        foreach ($element->attributes as $attribute) {
            $attributeType = $type === 'url' && strcasecmp($attribute->localName, 'value') === 0
                ? 'url' : self::fieldType($attribute->localName);
            if (self::shouldMask($attributeType, $attribute->value, $policy)) {
                $attribute->value = self::MASK;
            } elseif ($attributeType === 'url') {
                $attribute->textContent = self::sanitizeUrl($attribute->value, $policy, $depth + 1);
            }
        }
        if ($type === 'url' && $element->childNodes->length === 1 && $element->firstChild instanceof \DOMElement
            && strcasecmp($element->firstChild->localName, 'string') === 0
        ) {
            $element->textContent = self::sanitizeUrl($element->textContent, $policy, $depth + 1);
            return;
        }
        if ($element->childNodes->length === 1 && $element->firstChild instanceof \DOMText) {
            $text = $element->textContent;
            if ($type === 'url') {
                $element->textContent = self::sanitizeUrl($text, $policy, $depth + 1);
            } elseif (preg_match('/^\s*[\[{]/', $text)) {
                $element->textContent = self::sanitizeBody($text, $policy, '', $depth + 1);
            }
            return;
        }
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                self::sanitizeXmlElement($child, $policy, $depth + 1);
            } elseif ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $child->nodeValue = self::MASK;
            }
        }
    }

    /**
     * Маскирует значения CSV по именам колонок из первой строки.
     *
     * Выбирает разделитель из точки с запятой, запятой и табуляции по количеству
     * колонок в первой строке. Для одной колонки требуется известное имя поля заказа.
     * Проверяет уникальность имён колонок,
     * начинающимися с латинской буквы или подчёркивания и содержащими только
     * латинские буквы, цифры, подчёркивания, пробелы и дефисы.
     *
     * Каждая строка обрабатывается через sanitize() как ассоциативный массив.
     * При некорректном заголовке или несовпадении числа значений и колонок возвращается null.
     *
     * @param string $body Исходный CSV с заголовком колонок.
     * @param \Tmconsulting\Uniteller\Support\LoggingPolicy $policy Политика маскирования данных.
     * @param int $depth Глубина обработки, передаваемая в sanitize().
     *
     * @return string|null Заново сформированный CSV или null при ошибке.
     */
    private static function sanitizeCsv(string $body, LoggingPolicy $policy, int $depth): ?string
    {
        $firstLine = strtok($body, "\r\n");
        $delimiter = ';';
        foreach ([',', "\t"] as $candidate) {
            if (count(str_getcsv($firstLine, $candidate, '"', '\\')) > count(str_getcsv($firstLine, $delimiter, '"', '\\'))) {
                $delimiter = $candidate;
            }
        }
        $input = fopen('php://temp', 'r+');
        $output = fopen('php://temp', 'r+');
        try {
            fwrite($input, $body);
            rewind($input);
            $header = fgetcsv($input, 0, $delimiter, '"', '\\');
            if (!$header || count(array_unique($header)) !== count($header)) {
                return null;
            }
            if (count($header) === 1 && !in_array(strtolower((string)$header[0]), array_map('strtolower', SFields::toArray()), true)) {
                return null;
            }
            foreach ($header as $name) {
                if (!preg_match('/^[A-Za-z_][A-Za-z0-9_ -]*$/D', $name)) {
                    return null;
                }
            }
            fputcsv($output, $header, $delimiter, '"', '\\');
            while (($row = fgetcsv($input, 0, $delimiter, '"', '\\')) !== false) {
                if (count($row) !== count($header)) {
                    return null;
                }
                $record = self::sanitize(array_combine($header, $row), $policy, $depth);
                fputcsv($output, array_values($record), $delimiter, '"', '\\');
            }
            rewind($output);
            $sanitized = stream_get_contents($output);
            return $sanitized === false ? null : $sanitized;
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    /**
     * Извлекает тип содержимого из массива HTTP-заголовков.
     *
     * Имя Content-Type сопоставляется без учёта регистра. Массив значений
     * объединяется через точку с запятой, результат приводится к нижнему регистру.
     *
     * @param mixed $headers Массив заголовков; остальные типы не обрабатываются.
     *
     * @return string Значение Content-Type или пустая строка, если оно не найдено.
     */
    private static function contentType($headers): string
    {
        if (is_array($headers)) {
            foreach ($headers as $name => $values) {
                if (strtolower($name) === 'content-type') {
                    return strtolower(is_array($values) ? implode(';', $values) : (string)$values);
                }
            }
        }
        return '';
    }

    /** Сравниваем имена без учёта регистра, сохраняя значимые разделители. */
    private static function fieldType(string $name): ?string
    {
        static $types;
        if ($types === null) {
            $types = array_change_key_case(self::FIELD_TYPES);
        }

        return $types[strtolower(trim($name))] ?? null;
    }

    private static function shouldMask(?string $type, $value, LoggingPolicy $policy): bool
    {
        if ($type === 'card') {
            // Uniteller возвращает первые шесть и последние четыре цифры карты.
            return !is_string($value) || !preg_match('/^[0-9]{6}\*+[0-9]{4}$/D', $value);
        }

        return $type === 'secret'
            || ($policy->shouldMaskPersonalData() && ($type === 'personal' || $type === 'receipt'));
    }

    /**
     * Формирует маркер тела, содержимое которого не удалось обработать.
     *
     * Включает только размер исходной строки в байтах, без её содержимого.
     *
     * @param string $body Исходное тело сообщения.
     *
     * @return string Маркер вида [unparsed body: N bytes].
     */
    private static function omittedBody(string $body): string
    {
        return '[unparsed body: ' . strlen($body) . ' bytes]';
    }
}
