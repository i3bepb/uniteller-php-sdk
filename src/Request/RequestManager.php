<?php

namespace Tmconsulting\Uniteller\Request;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Tmconsulting\Uniteller\Support\LoggingAwareInterface;
use Tmconsulting\Uniteller\Support\LoggingAwareTrait;
use Tmconsulting\Uniteller\Builder\BuilderInterface;
use Tmconsulting\Uniteller\Exception\RequestException;
use Tmconsulting\Uniteller\Exception\ServerErrorException;

/**
 * Отправляет HTTP-запросы, проверяет HTTP-статус и декодирует тело ответа.
 *
 * Разбор результата операции выполняется отдельным парсером на стороне билдера.
 */
class RequestManager implements LoggingAwareInterface
{
    use LoggingAwareTrait;

    /**
     * @var \Psr\Http\Message\RequestFactoryInterface
     */
    protected $requestFactory;

    /**
     * @var \Psr\Http\Message\StreamFactoryInterface
     */
    protected $streamFactory;

    /**
     * @var \Psr\Http\Client\ClientInterface
     */
    protected $httpClient;

    /**
     * @var \Tmconsulting\Uniteller\Request\ParserInterface
     */
    protected $parser;

    /**
     * @param \Psr\Http\Message\RequestFactoryInterface $requestFactory
     * @param \Psr\Http\Message\StreamFactoryInterface $streamFactory
     * @param \Psr\Http\Client\ClientInterface $httpClient
     * @param \Tmconsulting\Uniteller\Request\ParserInterface $parser
     */
    public function __construct(
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        ClientInterface $httpClient,
        ParserInterface $parser
    ) {
        $this->requestFactory = $requestFactory;
        $this->streamFactory = $streamFactory;
        $this->httpClient = $httpClient;
        $this->parser = $parser;
    }

    /**
     * @param string $requestId
     * @param \Psr\Http\Message\RequestInterface $request
     * @param string $uri
     * @param array|null $data
     */
    private function logRequest(string $requestId, RequestInterface $request, string $uri, ?array $data)
    {
        $this->logger->info('uniteller.http.request_sending', [
            'uniteller' => [
                'url'        => $uri,
                'request_id' => $requestId,
                'method'     => $request->getMethod(),
                'headers'    => ['Content-Type' => $request->getHeaderLine('Content-Type')],
                'parameters' => $data ?: null,
            ]
        ]);
    }

    /**
     * @param string $requestId
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param string $expectedFormat Формат ответа, запрошенный билдером.
     */
    private function logResponse(string $requestId, ResponseInterface $response, string $expectedFormat)
    {
        $body = (string)$response->getBody();
        $response->getBody()->rewind();

        $this->logger->info('uniteller.http.response_received', [
            'uniteller' => [
                'request_id'      => $requestId,
                'statusCode'      => $response->getStatusCode(),
                'headers'         => ['Content-Type' => $response->getHeaderLine('Content-Type')],
                'expected_format' => $expectedFormat,
                'body'            => $body,
            ]
        ]);
    }

    /**
     * @param \Psr\Http\Message\RequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     *
     * @throws \Tmconsulting\Uniteller\Exception\UnitellerException
     */
    protected function validateResponse(RequestInterface $request, ResponseInterface $response)
    {
        $statusCode = $response->getStatusCode();

        if ($statusCode >= 500) {
            throw ServerErrorException::create($request, $response);
        }
        if ($statusCode >= 400 && $statusCode < 500) {
            throw RequestException::create($request, $response);
        }
    }

    /**
     * Отправляет POST-запрос с параметрами билдера и декодирует тело ответа.
     *
     * Проверяет HTTP-статус; поля ошибок Uniteller обрабатываются парсером результата операции.
     * Формат заголовка Accept должен соответствовать парсеру, переданному в конструктор.
     *
     * @param BuilderInterface $builder Источник адреса, параметров и формата ответа.
     *
     * @return DecodedResponse Декодированные данные с исходными HTTP-сообщениями.
     *
     * @throws \Psr\Http\Client\ClientExceptionInterface При ошибке HTTP-клиента.
     * @throws \Random\RandomException Если не удалось создать идентификатор запроса.
     * @throws \Tmconsulting\Uniteller\Exception\UnitellerException При ошибке HTTP-статуса или декодирования.
     */
    public function executeRequest(BuilderInterface $builder): DecodedResponse
    {
        return $this->executePost($builder->getEndpoint(), $builder->toArray(), $builder->getResponseFormat());
    }

    /**
     * Отправляет параметры формы и декодирует ответ настроенным парсером.
     */
    public function executePost(string $url, array $data, string $expectedFormat): DecodedResponse
    {
        $requestId = $this->generateRequestId();

        $body = http_build_query($data);

        $request = $this->requestFactory->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($this->streamFactory->createStream($body));

        $this->logRequest($requestId, $request, $url, $data);
        $response = $this->httpClient->sendRequest($request);
        $this->logResponse($requestId, $response, $expectedFormat);

        $this->validateResponse($request, $response);

        return new DecodedResponse($this->parser->parse((string)$response->getBody()), $request, $response);
    }

    /**
     * @return string
     *
     * @throws \Random\RandomException
     */
    private function generateRequestId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
