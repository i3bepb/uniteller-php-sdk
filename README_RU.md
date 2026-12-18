# Uniteller PHP SDK

[English](README.md)

Неофициальный PHP SDK для интернет-эквайринга Uniteller. Это самостоятельная версия [исходного SDK](https://github.com/tmconsulting/uniteller-php-sdk), которая выпускается под именем `i3bepb/uniteller-php-sdk`.

## Что умеет SDK

| Операция | Методы |
| --- | --- |
| Оплата, в том числе с фискализацией | `payment()`, `fiscalPayment()` |
| Двухстадийная оплата | `preAuthPayment()`, `fiscalPreAuthPayment()`, `confirm()`, `fiscalConfirm()` |
| Регистрация заказа для получения платёжной ссылки | `paymentRegistration()` и её варианты |
| Рекуррентные платежи | `recurrentStartPayment()`, `recurrentContinuePayment()` |
| Оплата через СБП | `sbpPayment()`, `sbpFiscalPayment()`, B2B-варианты |
| Отмена, возврат и получение результатов | `cancel()`, `fiscalCancel()`, `results()`, `fiscalResults()` |
| Уведомления об изменении статуса заказа | `callback()` |

## Установка

В `composer.json` заявлены PHP 7.2.5+ в ветке 7.x и PHP 8.x, а также расширения JSON, DOM, SimpleXML и libxml. Нужны реализации PSR-18 и PSR-17. Ниже используется Guzzle, который предоставляет обе.

После публикации пакета на Packagist:

```sh
composer require i3bepb/uniteller-php-sdk guzzlehttp/guzzle
```

До публикации можно установить версию из ветки `dev`:

```sh
composer config repositories.uniteller vcs https://github.com/i3bepb/uniteller-php-sdk.git
composer require 'i3bepb/uniteller-php-sdk:dev-dev' guzzlehttp/guzzle
```

## Первая оплата

Передайте идентификатор и пароль магазина из конфигурации приложения. `$orderId` — уникальный идентификатор заказа в вашей системе.

```php
use Tmconsulting\Uniteller\Uniteller;

$uniteller = new Uniteller();

$payment = $uniteller->payment()
    ->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('100.50')
    ->setUrlReturnOk('https://shop.example/payment/success')
    ->setUrlReturnNo('https://shop.example/payment/failure')
    ->process();

$paymentUrl = $payment->getUrl();
```

Этот вызов формирует подписанную ссылку без запроса к Uniteller. Перенаправьте покупателя на `$paymentUrl` средствами своего приложения. Возврат покупателя на страницу успеха сам по себе не подтверждает оплату: статус заказа обновляйте по проверенному уведомлению или результату запроса к Uniteller.

## Запросы к API

Для операций, которые отправляют запросы в Uniteller (например, регистрация заказа, подтверждение, возврат и получение результатов), настройте HTTP-транспорт до вызова соответствующего метода:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;

$factory = new HttpFactory();
$uniteller->withHttpTransport(new Client(), $factory, $factory);
```

## Уведомления Uniteller

Укажите в настройках магазина URL обработчика. SDK сам читает поля POST из `$_POST`, проверяет подпись уведомления и, если передан чек, его отдельную подпись. JSON-уведомления пока не поддерживаются: используйте POST с полями формы.

```php
use Tmconsulting\Uniteller\Exception\UnitellerRuntimeException;
use Tmconsulting\Uniteller\Uniteller;

try {
    $notification = (new Uniteller())
        ->callback()
        ->setPassword($password)
        ->process();
} catch (UnitellerRuntimeException $e) {
    $status = $e->getCode();
    http_response_code(in_array($status, [400, 403, 405], true) ? $status : 500);
    exit;
}

// Функция вашего приложения: проверяет заказ и сохраняет новый статус.
$applyPaymentUpdate($notification);

http_response_code(200);
echo 'OK';
```

Проверяйте, что уведомление относится к вашему заказу и, когда сумма передана, что она совпадает с ожидаемой. Uniteller может прислать одно уведомление повторно, поэтому повторная обработка не должна дублировать действия по заказу. Возвращайте HTTP 200 только после успешной обработки.

## Логирование и отладка

Передайте PSR-3-логгер через `withLogger($logger)`. По умолчанию SDK маскирует известные ему чувствительные поля в обычных логах. Debug выключен.

Чтобы локально сверить расчёт подписи, создайте отдельный экземпляр SDK и включите debug до создания билдера:

```php
$debugUniteller = (new Uniteller())
    ->withLogger($logger)
    ->withDebug();
```

**Только для тестовых данных. Не включайте debug в продакшене.** Событие `uniteller.signature.calculated` записывает исходные параметры, включая пароль магазина и, если переданы, чек и данные покупателя, а также промежуточные хеши и итоговую подпись. Для этого события маскирование не применяется. Не отправляйте такие записи в общие логи или поддержку. После отладки не используйте тот же экземпляр SDK.

## Переход с исходного пакета

Простая замена имени зависимости недостаточна: вместо старого `Client` используйте фасад `Uniteller` и билдеры операций. Пространство имён `Tmconsulting\Uniteller` сохранено, поэтому не устанавливайте исходный пакет и этот форк одновременно.

## Тесты и примеры

Примеры интеграции находятся в [`example/`](example/). Запуск тестов из корня репозитория:

```sh
composer install
vendor/bin/phpunit
```

Один тест проверяет HTTP-заголовок через Xdebug. Если расширение не установлено, остальные тесты можно запустить так:

```sh
vendor/bin/phpunit --filter '^(?!.*testGoSendsHeader)'
```

## Лицензия

[MIT](LICENSE). Уведомление об авторских правах исходного проекта сохранено.
