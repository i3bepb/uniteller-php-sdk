<?php

namespace Tmconsulting\Uniteller\Parameter;

use Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException;
use Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName;
use Tmconsulting\Uniteller\Parameter\Traits\MaxLengthValidation;
use Tmconsulting\Uniteller\Parameter\Traits\TrimmedStringValidation;

class UrlParameter extends BaseParameter
{
    use TrimmedStringValidation;
    use MaxLengthValidation;

    /**
     * @var int|null Сколько разрешено символов.
     */
    private $max = null;

    /**
     * @param string $canonicalName Каноническое имя параметра внутри библиотеки.
     *                              Одно из \Tmconsulting\Uniteller\Builder\Enum\CanonicalParameterName.
     * @param string $unitellerName Наименнование параметра в API Uniteller.
     *                              Одно из \Tmconsulting\Uniteller\Builder\Enum\UnitellerParameterName.
     * @param int|null $max Сколько разрешено символов.
     * @param bool $shouldBeSent Включается ли параметр в запрос.
     *
     * @see \Tmconsulting\Uniteller\Parameter\Enum\CanonicalParameterName
     * @see \Tmconsulting\Uniteller\Parameter\Enum\UnitellerParameterName
     */
    public function __construct(
        string $canonicalName,
        string $unitellerName,
        ?int $max = null,
        bool $shouldBeSent = true
    ) {
        parent::__construct($canonicalName, $unitellerName, $shouldBeSent);
        $this->max = $max;
    }

    /**
     * @param mixed $value
     *
     * @return void
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\NotValidParameterException
     */
    protected function validate($value): void
    {
        if (!is_string($value)) {
            throw new NotValidParameterException(
                "Invalid {$this->unitellerName}: must be string."
            );
        }
        $this->assertValidTrimmedString($this->unitellerName, $value);
        $isBackUrl = $this->unitellerName === UnitellerParameterName::BACK_URL;
        $url = $isBackUrl ? $value : rawurldecode($value);
        if (preg_match('/\p{Cyrillic}/u', $url)) {
            throw new NotValidParameterException(
                "Invalid {$this->unitellerName}: Cyrillic characters are not allowed."
                . " Use punycode for internationalized domain names."
            );
        }
        $this->assertMaxLength($this->unitellerName, $value, $this->max);
        if ($isBackUrl) {
            return;
        }
        if (strpos($value, '%') !== false && !preg_match('/\A(?:[a-zA-Z0-9._~-]|%[a-fA-F0-9]{2})+\z/', $value)) {
            throw new NotValidParameterException("Invalid {$this->unitellerName}: invalid or partial URL encoding.");
        }
        if (!preg_match('~\Ahttps?://~i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new NotValidParameterException("Invalid {$this->unitellerName}: expected a full HTTP or HTTPS URL.");
        }
    }
}
