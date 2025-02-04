<?php

namespace Tmconsulting\Uniteller\Support;


/**
 * Устанавливает политику логирования SDK.
 *
 * Политика управляет маскированием известных SDK полей персональных данных
 * (телефона, email, ФИО, адреса и покупателя) перед передачей записей логгеру.
 * По умолчанию маскирование включено. Чтобы отключить его, передайте политику,
 * настроенную вызовом LoggingPolicy::maskPersonalData(false).
 *
 * При включённом маскировании чеки скрываются целиком, при выключенном сохраняются как есть.
 * В обычных логах Password, Token_IDP и bookingcom_pincode скрываются при любой настройке.
 * Событие отладки uniteller.signature.calculated передаётся без маскирования.
 */
final class LoggingPolicy
{
    /**
     * @var bool Маскировать ли персональные данные в логах.
     */
    private $maskPersonalData;

    /**
     * @param bool $maskPersonalData Маскировать ли персональные данные в логах.
     */
    public function __construct(bool $maskPersonalData = true)
    {
        $this->maskPersonalData = $maskPersonalData;
    }

    /**
     * @param bool $maskPersonalData Маскировать ли персональные данные в логах.
     *
     * @return $this
     */
    public function maskPersonalData(bool $maskPersonalData = true): self
    {
        $this->maskPersonalData = $maskPersonalData;

        return $this;
    }

    /**
     * @return bool Маскируются ли персональные данные в логах.
     */
    public function shouldMaskPersonalData(): bool
    {
        return $this->maskPersonalData;
    }
}
