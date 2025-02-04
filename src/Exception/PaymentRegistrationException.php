<?php

namespace Tmconsulting\Uniteller\Exception;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** Registration Code is a two-character string, distinct from HTTP status and API ErrorCode. */
class PaymentRegistrationException extends OperationFailedException
{
    /** @var string */
    private $registrationCode;

    /** @var string|null */
    private $note;

    public function __construct(string $code, ?string $note, RequestInterface $request, ResponseInterface $response)
    {
        parent::__construct(trim("Payment registration failed ($code): $note"), $request, $response);
        $this->registrationCode = $code;
        $this->note = $note;
    }

    public function getRegistrationCode(): string
    {
        return $this->registrationCode;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }
}
