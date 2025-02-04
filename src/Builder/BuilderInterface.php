<?php

namespace Tmconsulting\Uniteller\Builder;

/**
 * Обертка над параметрами запроса API.
 */
interface BuilderInterface
{
    /**
     * Возвращает массив со значениями параметров.
     *
     * @return array
     *
     * @throws \Tmconsulting\Uniteller\Exception\Parameter\RequiredParameterException
     */
    public function toArray(): array;

    /**
     * Возвращает URL точки входа API
     *
     * @return string
     */
    public function getEndpoint(): string;

    /**
     * Возвращает формат ответа.
     *
     * @return string Формат ответа.
     */
    public function getResponseFormat(): string;

    /**
     * Выполнение.
     *
     * @return mixed
     */
    public function process();
}
