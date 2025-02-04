# Uniteller PHP SDK

[English](README.md)

Неофициальный PHP SDK для интернет-эквайринга Uniteller. Александр Зверев (`i3bepb`) развивает форк [tmconsulting/uniteller-php-sdk](https://github.com/tmconsulting/uniteller-php-sdk) под именем `i3bepb/uniteller-php-sdk`.

## Что умеет SDK

| Операция | Методы |
| --- | --- |
| Оплата, в том числе с фискализацией | `payment()`, `fiscalPayment()` |
| Двухстадийная оплата | `preAuthPayment()`, `preAuthPaymentRegistration()`, `fiscalPreAuthPayment()`, `confirm()`, `fiscalConfirm()` |
| Регистрация заказа для получения платёжной ссылки | `paymentRegistration()` и её варианты |
| Рекуррентные платежи | `recurrentStartPayment()`, `recurrentStartPaymentRegistration()`, `recurrentContinuePayment()` |
| Оплата через СБП | `sbpPayment()`, `sbpFiscalPayment()`, B2B-варианты |
| Отмена, возврат и получение результатов | `cancel()`, `fiscalCancel()`, `results()`, `fiscalResults()` |
| Уведомления об изменении статуса заказа | `callback()` |

## Установка

Пакет требует PHP `^7.2.5 || ^8.0`, расширения JSON, DOM, SimpleXML и libxml, а также интерфейсы PSR-18 и PSR-17. Реализации HTTP-транспорта необязательны: для локального формирования платёжной ссылки и обработки callback они не нужны. Функции mbstring доступны через расширение PHP или полифил, устанавливаемый Composer. В примерах используются HTTP-клиент Guzzle и фабрика из `guzzlehttp/psr7`.

После публикации релиза на Packagist установите пакет через Composer.

```sh
composer require i3bepb/uniteller-php-sdk
```

Для установки из ветки `dev` подключите репозиторий форка и укажите версию `dev-dev`.

```sh
composer config repositories.uniteller vcs https://github.com/i3bepb/uniteller-php-sdk.git
composer require 'i3bepb/uniteller-php-sdk:dev-dev'
```

## Первая оплата

Подключите автозагрузчик Composer (`vendor/autoload.php`), если приложение ещё этого не сделало. Возьмите `$shopId` и `$password` из конфигурации магазина, а в `$orderId` передайте уникальный идентификатор заказа в вашей системе.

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

Для операций с API установите реализацию клиента PSR-18 и фабрик запросов/потоков PSR-17, если их ещё нет в вашем приложении. Например:

```sh
composer require guzzlehttp/guzzle
```

Настройте HTTP-транспорт на экземпляре `$uniteller` из предыдущего примера до регистрации заказа, подтверждения оплаты, возврата или запроса результатов. Если транспорт не настроен, сетевая операция выбросит `ConfigurationException` до отправки запроса.

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;

$factory = new HttpFactory();
$uniteller->withHttpTransport(new Client(), $factory, $factory);
```

### Результат регистрации заказа

Все билдеры регистрации возвращают `PaymentRegistrationResult`, наследующий `PaymentLink`. Методы `getUrl()` и `go()` работают как прежде. Если собственный идентификатор заказа не был задан, сохраните идентификатор из `getOrderId()`. Дополнительно доступны `getCode()`, `getNote()` и `isAlreadyRegistered()` (код `04`); код `00` означает успешную регистрацию нового заказа.

HTTP 200 означает, что сервер ответил. Если регистрация отклонена, SDK выбрасывает `Tmconsulting\Uniteller\Exception\PaymentRegistrationException`. Метод `getRegistrationCode()` сохраняет две цифры кода, `getNote()` возвращает пояснение. При `01` проверьте настройки точки продажи. Для точки с фискализацией используйте `fiscalPaymentRegistration()` с чеком даже в тестовом режиме. При `02` проверьте формат запроса, при `03` — данные. Если ответ содержит чужой `OrderID` или некорректную ссылку, SDK выбросит `InvalidResponseException`.

### Параметры оплаты без фискализации

| Метод | Точка продажи | Номер заказа |
| --- | --- | --- |
| `payment()` | `Shop_IDP` принимает от 1 до 64 латинских букв и цифр или две группы из 1–15 и 1–11 таких символов через дефис | `Order_IDP` обязателен, до 127 символов |
| `paymentRegistration()` | `UPID` принимает до 16 символов UTF-8 | `OrderID` необязателен, до 64 символов |

Укажите один адрес через `setUrlReturn()` или два через `setUrlReturnOk()` и `setUrlReturnNo()`. SDK принимает полные HTTP(S)-адреса до 255 символов без кириллицы. Передавайте адрес целиком в исходном виде или целиком в URL-кодировке. Для кириллического домена используйте Punycode и POST-регистрацию.

- Для сохранённой карты передайте `setCardId()` вместе с `setCustomerId()`. Значение `Nobody` зарезервировано Uniteller.
- Для оплаты по привязанному счёту через `setTokenId()` укажите только СБП (код 13) в `PaymentTypeLimits`. Для этого можно вызвать `sbpPayment()` или `sbpPaymentRegistration()`.
- В платёжной форме `setPhoneVerified()` задаёт также значение `Phone` в запросе. Для терминалов СберБанка без 3DS телефон обязателен. Для точек продажи с валютой, отличной от рубля, укажите `setCurrency()`. SDK не знает настроек точки продажи и не проверяет эти два условия.

### Способы оплаты

Вызов `setPaymentType(PaymentType::T_PAY)` рассчитывает `PaymentTypeLimits` по сумме платежа. Лимиты, заданные вручную через `setPaymentTypeLimits()`, имеют приоритет. Передайте `null`, чтобы сбросить их и вернуться к автоматическому расчёту, если выбран способ оплаты.

Передавайте денежные суммы строками с точкой и максимум двумя знаками после неё, например `'100.50'`, либо целыми числами. Оба значения для каждого способа оплаты должны равняться полной сумме заказа. Например, для оплаты 100,50 через СБП допустимо `setPaymentTypeLimits([13 => ['100.50', '100.50']])`. При изменении суммы обновите и ручные лимиты.

| Запрос | Допустимые коды в `PaymentTypeLimits` |
| --- | --- |
| Платёжная форма, в том числе с фискализацией, и POST-регистрация без фискализации | 1 (карта), 13 (СБП C2B), 14 (SberPay), 15 (T-Pay), 16 (СБП B2B), 18 (Яндекс Сплит) |
| POST-регистрация с фискализацией и чеком | 1, 13, 14, 16 |
| POST-регистрация с фискализацией и преавторизацией | 13, 14, 16 |

Для запросов используйте `Tmconsulting\Uniteller\Parameter\Enum\PaymentType`, а для сравнения с `getPaymentType()` в заказах и уведомлениях — `ResponsePaymentType` из того же пространства имён. **Код 16 в запросе означает СБП B2B, а в ответе — Яндекс Сплит.** Код 3 (электронная валюта) допустим только в ответах.

### Преавторизация и подтверждение без фискализации

`preAuthPayment()` формирует ссылку локально, а `preAuthPaymentRegistration()` регистрирует заказ через POST. Оба метода передают `Preauth=1`. Статус `authorized` означает блокировку средств. Для подтверждения нужен RRN конкретного платежа. Получите его через `getBillNumber()` из проверенного уведомления (заранее запросите `CallbackFields::BILL_NUMBER`) или из `results()`. Поле `SFields::NEED_CONFIRM` со значением `1` означает, что подтверждение ещё требуется.

Передайте RRN строкой из 12 цифр, сохранив ведущие нули. Для `confirm()` нужны `Shop_ID` и `Login` до 64 символов каждый и `Password` из 80 символов. Настройте HTTP-транспорт и отправьте подтверждение в течение пяти календарных дней после успешной преавторизации.

```php
$orders = $uniteller->confirm()
    ->setShopId($shopId)
    ->setLogin($login)
    ->setPassword($password)
    ->setBillNumber($rrn)
    ->process();
```

Без `setSubtotal()` подтверждается вся оставшаяся сумма. Для меньшего списания Uniteller рекомендует сначала отменить разницу, затем подтвердить остаток. Если задаёте сумму или валюту явно, проверьте, что сумма не превышает авторизованную, а валюта совпадает с исходной. SDK не запрашивает исходный платёж автоматически.

`confirm()` разбирает CSV и возвращает массив `Order`. Успешный ответ означает, что Uniteller принял подтверждение. Дождитесь статуса `paid` по уведомлению или через `results()`. После тайм-аута проверьте статус и `need_confirm` перед повторной отправкой.

### Рекуррентные платежи

Подключите услугу в Uniteller и получите явное согласие держателя карты на условия списаний. Расписание ведёт магазин. Для первого платежа используйте `recurrentStartPayment()` (GET) или `recurrentStartPaymentRegistration()` (POST). Сохраните номер успешно оплаченного заказа. При POST его можно получить из результата регистрации через `getOrderId()`.

Коды родительского платежа и повторного списания различаются.

| Код | `setIsRecurrentStart()` у родительского платежа | `setRecurrentType()` у повторного списания |
| --- | --- | --- |
| 1 | Режим по умолчанию, также `true` | По инициативе магазина без графика (MIT) |
| 2 | MIT без графика или по инициативе покупателя (CIT) | MIT по графику |
| 3 | MIT по графику | CIT |

`false` или `null` снимает признак родительского платежа. Для фискального родительского платежа допустим только код 1. По умолчанию SDK не отправляет `RecurrentType`. В таблице 13 на стр. 48 документа Uniteller v1.43 rev. 48 не указана позиция этого поля в подписи. SDK ставит его перед паролем. До использования явного типа в рабочем магазине проверьте этот порядок на тестовой точке.

Следующий вызов отправляет запрос на списание. Задайте новый номер заказа и настройте HTTP-транспорт.

```php
$orders = $uniteller->recurrentContinuePayment()
    ->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($newOrderId)
    ->setSubtotal('20.00')
    ->setParentOrderId($parentOrderId)
    ->process();
```

- Если родительский платёж прошёл через другую точку той же компании, добавьте `setParentShopId()`. Для родительского платежа в сфере самообслуживания выберите `setEndpoint(\Tmconsulting\Uniteller\Request\ApiEndpoints::RECURRENT_SELF_SERVICE)`.
- Для списания по сохранённой карте замените `setParentOrderId()` и `setParentShopId()` парой `setCustomerId()` и `setCardId()`. Внешний номер заказа можно передать через `setMerchantOrderId()` (до 256 символов).
- SDK сверяет `OrderNumber` с запросом и проверяет подпись каждой строки CSV по `OrderNumber`, `Total` и паролю. При ошибке проверки возникает `InvalidResponseException`. Статус платежа проверяйте отдельно.
- При ошибке Uniteller `28` проверьте статус через `results()` перед повторной попыткой. При `getResponseCode() === 'F01'` прекратите списания и проведите новый родительский платёж. Uniteller допускает не более двух неудачных попыток в сутки по родительскому платежу.

### Фискализация и чеки

Для локальной ссылки используйте `fiscalPayment()->setSubtotal($amount)->setReceipt($receipt)`, для регистрации на стороне Uniteller — `fiscalPaymentRegistration()->setReceipt($receipt)`. В последнем случае сумму определяет чек. Если вызван `setSubtotal()`, SDK сверяет сумму с итогом чека и исключает её из POST. Пример создания `Receipt` есть в [fiscal_payment_post.php](example/fiscal_payment_post.php).

- Перед отправкой SDK сверяет сумму позиций `lines[].sum` и сумму оплат `payments[].amount` с `total` без округления. Оба массива должны содержать хотя бы один элемент. Проверьте также соответствие цен, количества и налогов исходному заказу.
- Для `kind` от 1 до 3 укажите `type=0`. Для дополнительных средств (`kind=4`) укажите тип от 1 до 16. В платёжной форме, подтверждении и возврате с чеком передаваемая сумма равна электронной части оплаты. При оплате только дополнительными средствами в `fiscalPayment()` передайте `setSubtotal(0)`.
- Название позиции ограничено 128 символами, чек в Base64 — 29 999 символами. Для онлайн-продажи по ФФД 1.2 укажите `internet=1` и телефон или почту в `customer`. Для маркированного товара проверьте реквизиты маркировки и укажите `timezone` от 1 до 11. SDK не определяет настройки кассы и применимые налоговые правила.
- Для преавторизации доступны `fiscalPreAuthPayment()` и `fiscalPreAuthPaymentWithAdvanceReceipt()`. При POST используйте `fiscalPreAuthPaymentRegistration()` с положительной суммой в рублях без `Receipt`. При подтверждении через `fiscalConfirm()` нужны номер заказа, сумма и чек. Проверьте `isSuccess()`, `getResult()` и `getErrorMessage()` у результата.

### Отмена платежа и возврат

Пример частичного возврата по номеру заказа без фискализации. Вызов `process()` отправляет запрос в Uniteller.

```php
$orders = $uniteller->cancel()
    ->setShopId($shopId)
    ->setPassword($password)
    ->setOrderId($orderId)
    ->setSubtotal('20.00')
    ->process();
```

**Без `setSubtotal()` запрашивается полная отмена.** До списания отмена освобождает заблокированные средства, после списания оформляет возврат. Для частичной отмены укажите от 0,01 до доступного остатка в валюте исходной операции. SDK не запрашивает остаток автоматически.

Для отмены по RRN замените `setOrderId()` на `setBillNumber($rrn)` и добавьте `setLogin($login)`. Передавайте RRN строкой с ведущими нулями. По `OrderID` SDK подписывает запрос, по `Billnumber` передаёт логин и пароль. Для SberPay доступна только отмена по `OrderID`. Причину можно указать через `setRVRReason()` с константой `RVRReason::SHOP`, `CARDHOLDER` или `FRAUD`.

В `fiscalCancel()` для полного возврата с чеком передайте `Receipt` без суммы. Для частичного возврата с чеком укажите электронную часть, для возврата только дополнительных средств — `setSubtotal(0)`. Без чека Uniteller требует полную сумму исходной оплаты. При полном возврате через СБП первый ответ может содержать `Paid`. Дождитесь `Canceled` в уведомлении или результате запроса.

При отмене преавторизации без чека аванса передавайте `fiscalCancel()` полную сумму без `Receipt`. Пример `fiscal_cancel.php` предназначен для уже оплаченного заказа с чеком.

### Запрос результатов

Методы `results()` и `fiscalResults()` требуют `setShopId()`, `setLogin()` и `setPassword()`. Без номера заказа и периода Uniteller возвращает операции за последние 24 часа. С `setOrderId()` без периода запрашивается история этого заказа. При указании обоих фильтров применяются оба. Результат — массив `Order`, при отсутствии записей — `[]`. Чеки доступны через `getReceipts()`.

Задайте период создания через `setStart($from)` и `setEnd($to)` либо период изменения через `setStartOfChange($from)` и `setEndOfChange($to)`. Передавайте `DateTime`, для точности до минут укажите `true` вторым аргументом обоих вызовов. По умолчанию учитываются полные календарные дни, включая обе даты. Максимальный интервал — семь суток. Период изменения применим только к картам, фильтр `Success` для него не используется.

Ограничьте частоту запросов до одного в пять секунд. Для одной точки и IP Uniteller допускает один одновременный запрос по периоду или до пяти по конкретному заказу. При тайм-ауте финансовой операции проверьте статус перед повторной отправкой. При ошибке Uniteller в CSV используйте `ErrorException::getErrorCode()` из пространства имён `Tmconsulting\Uniteller\Exception`. Пустой ответ на отмену и несовпадение возвращённого номера заказа вызывают `InvalidResponseException`.

### Поля результата оплаты

Чтобы выбрать поля ответа, передайте в `results()->setSFields()` массив констант из `Tmconsulting\Uniteller\Parameter\Enum\SFields`. Например, для платежа через СБП можно запросить `[SFields::ORDER_NUMBER, SFields::STATUS, SFields::QRC_ID, SFields::TOKEN_IDP]`.

В заказе `Order` метод `getTokenIdp()` возвращает `null`, если поле отсутствует, и `''`, если Uniteller прислал пустой токен. Методы `getSum()` и `getTotal()` сохраняют суммы в виде строк. Вызов `toArray()` пропускает поля со значением `null`.

Методы `getDate()` и `getPacketDate()` возвращают `DateTime` в UTC или `null`, если поле пустое или отсутствует. SDK читает дату в часовом поясе PHP по умолчанию. Если непустая дата некорректна, разбор ответа прерывается с исключением `InvalidResponseException`. В строке возврата при `setPaymentsResults(3)` оба поля содержат время возврата.

`getEOrderData()` возвращает данные заказа в электронной платёжной системе в виде массива или `null`, если поле пустое или отсутствует. Например, `ref=001, count=0` преобразуется в `['ref' => '001', 'count' => '0']`. Если в паре нет имени или знака `=`, SDK выбрасывает `InvalidResponseException` при разборе ответа.

### Статусы авторизации и возврата

Сравнивайте значение `$order->getStatus()` с константами класса `Tmconsulting\Uniteller\Order\Status`.

- `Status::PENDING` означает, что покупатель ещё не завершил проверку 3-D Secure. Оплата пока не подтверждена.
- `Status::REFUND` обозначает успешный возврат. При `setPaymentsResults(3)` Uniteller возвращает последнюю оплату и отдельную строку для каждого успешного возврата с тем же номером заказа. Для платежей через СБП этот режим недоступен.

`fiscalCancel()->process()` возвращает `FiscalCancelResult`. Используйте `getCode()`, `getNote()`, `getStatus()`, `getBalance()` и `getReceipts()`; `getRawStatus()` сохраняет исходное значение статуса. Успешный код запроса не означает завершение возврата, особенно при асинхронном возврате СБП. Прежнее представление ответа доступно через `toArray()`.

Для результатов запросов `getStatus()` возвращает известный SDK статус или `null`; исходное значение доступно через `getRawStatus()`. Неизвестный статус сохраняется в `toArray()` и не означает успешную оплату. Обработчик callback отклоняет неизвестные статусы вместо обновления платежа.

## Уведомления Uniteller

Укажите URL обработчика в настройках магазина и выберите POST с полями формы. SDK читает `$_POST`, проверяет подпись уведомления и отдельную подпись чека, если он передан. Уведомления в формате JSON пока не поддерживаются.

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

// Функция приложения проверяет заказ и сохраняет новый статус.
$applyPaymentUpdate($notification);

http_response_code(200);
echo 'OK';
```

Проверяйте, что уведомление относится к вашему заказу и, когда сумма передана, что она совпадает с ожидаемой. Uniteller может прислать одно уведомление повторно, поэтому повторная обработка не должна дублировать действия по заказу. Возвращайте HTTP 200 только после успешной обработки.

При создании платежа укажите нужные поля уведомления в `setCallbackFields()`. После удаления повторов список должен занимать не более 29 символов вместе с пробелами. Например, для СБП передайте `[CallbackFields::QRC_ID, CallbackFields::TOKEN_IDP]`. Класс `CallbackFields` находится в пространстве имён `Tmconsulting\Uniteller\Parameter\Enum`.

| Поле Uniteller | Константа | Метод уведомления | Значение |
|---|---|---|---|
| `IssuerName` | `CallbackFields::ISSUER_NAME` | `getIssuerName()` | Название банка, выпустившего карту |
| `Token_IDP` | `CallbackFields::TOKEN_IDP` | `getTokenId()` | Токен привязанного счёта СБП |
| `QrcId` | `CallbackFields::QRC_ID` | `getQrcId()` | Идентификатор QR-кода в НСПК |
| `OpkcID` | `CallbackFields::OPKC_ID` | `getOpkcID()` | Идентификатор запроса на возврат через СБП, присвоенный НСПК |

Возврат через СБП выполняется асинхронно. По `OpkcID` можно сопоставить уведомление с запросом на возврат. Чтобы убедиться, что полный возврат завершён, проверьте статус заказа. В SDK ему соответствует `Status::CANCELLED`.

Если поле отсутствует, метод возвращает `null`. Если Uniteller передал пустой `Token_IDP`, метод вернёт `''`. В массиве и JSON уведомления сохраняются исходные имена и значения полей, включая токен. Не записывайте их целиком в лог.

## Логирование и отладка

Передайте PSR-3-логгер через `withLogger($logger)`. По умолчанию отладка выключена. В обычных логах SDK распознаёт имена полей без учёта регистра, в том числе в XML, CSV, JSON, формах и строках запроса URL.

SDK скрывает `Password`, `Token_IDP` и `bookingcom_pincode` даже при `LoggingPolicy::maskPersonalData(false)`. По умолчанию скрыты также персональные данные, включая `Card_IDP` и `EWallet`, и чеки целиком. При отключении маскирования SDK передаёт чеки в лог без проверки их содержимого. Не помещайте секреты в свободный текст или путь URL.

Для локальной проверки расчёта подписи передайте PSR-3-логгер `$logger` отдельному экземпляру SDK и включите отладку.

```php
use Tmconsulting\Uniteller\Uniteller;

$debugUniteller = (new Uniteller())
    ->withLogger($logger)
    ->withDebug();
```

**Только для тестовых данных. Не включайте debug в продакшене.** Событие `uniteller.signature.calculated` записывает исходные параметры, включая пароль магазина и, если переданы, чек и данные покупателя, а также промежуточные хеши и итоговую подпись. Для этого события маскирование не применяется. Не отправляйте такие записи в общие логи или поддержку. После отладки не используйте тот же экземпляр SDK.

## Переход с исходного пакета

Замените `tmconsulting/uniteller-php-sdk` на `i3bepb/uniteller-php-sdk` и перейдите с `Client` на фасад `Uniteller` и билдеры операций. Оба пакета используют пространство имён `Tmconsulting\Uniteller`, поэтому устанавливайте только один из них. Дополнительные изменения API описаны в [UPGRADING.md](UPGRADING.md).

## Примеры

**Используйте только тестовый магазин и вымышленные данные.** Примеры регистрации, подтверждения оплаты, возврата и повторного списания отправляют запрос в Uniteller только после нажатия кнопки подтверждения. Сначала проверьте суммы, идентификаторы заказов и номера операций в выбранном файле.

Склонируйте ветку `dev` и установите зависимости для разработки. Если репозиторий уже есть, начните с `composer install` в его корне. Команда `cp -n` сохраняет существующий файл настроек.

```sh
git clone --branch dev https://github.com/i3bepb/uniteller-php-sdk.git
cd uniteller-php-sdk
composer install
cp -n example/credentials.example.php example/credentials.php
```

В `example/credentials.php` укажите `$shopId`, `$login` и `$password` тестового магазина, а также тестовые `$email` и `$phone`. Файл исключён из Git. [bootstrap.php](example/bootstrap.php) загружает настройки и создаёт экземпляр SDK. Оставьте `$debug = false`, иначе в браузере могут появиться пароль и данные покупателя.

Из корня репозитория запустите локальный сервер.

```sh
php -S localhost:8080 -t example
```

Откройте [http://localhost:8080/](http://localhost:8080/). Примеры GET создают ссылки локально, POST регистрируют заказ в Uniteller после подтверждения. Скрипты генерируют и показывают уникальный номер заказа. Замените демонстрационные `$returnOk` и `$returnNo` адресами своего тестового магазина. Если файл настроек уже существовал, добавьте недостающие переменные из [шаблона](example/credentials.example.php).

| Операция | Исходный код |
| --- | --- |
| Оплата | [GET](example/payment_get.php) · [POST](example/payment_post.php) |
| Преавторизация | [GET](example/preauth_payment_get.php) · [POST](example/preauth_payment_post.php) |
| Оплата с фискализацией | [GET](example/fiscal_payment_get.php) · [POST](example/fiscal_payment_post.php) |
| Преавторизация с фискализацией без чека аванса | [GET](example/fiscal_preauth_payment_get.php) · [POST](example/fiscal_preauth_payment_post.php) |
| Преавторизация с чеком аванса (только GET) | [GET](example/fiscal_preauth_payment_with_receipt_get.php) · [Общая регистрация POST](example/fiscal_preauth_payment_with_receipt_post.php) |
| Первый рекуррентный платёж | [GET](example/recurrent_start_payment_get.php) · [POST](example/recurrent_start_payment_post.php) |
| Оплата через СБП | [GET](example/sbp_payment_get.php) · [POST](example/sbp_payment_post.php) |
| Оплата через СБП с фискализацией | [GET](example/sbp_fiscal_payment_get.php) · [POST](example/sbp_fiscal_payment_post.php) |
| Повторный рекуррентный платёж | [recurrent_payment_continue.php](example/recurrent_payment_continue.php) |
| Подтверждение оплаты | [confirm.php](example/confirm.php) · [С фискализацией](example/fiscal_confirm.php) |
| Отмена или возврат | [cancel.php](example/cancel.php) · [С фискализацией](example/fiscal_cancel.php) |
| Получение результатов | [results.php](example/results.php) · [С фискализацией](example/fiscal_results.php) |

Настройки следующих операций задаются в `example/credentials.php`.

- Для `confirm.php` укажите RRN тестовой преавторизации строкой в `$preAuthBillNumber`. Подтверждается вся оставшаяся сумма.
- Для `cancel.php` укажите `$cancelOrderId` и `$cancelSubtotal`. Значение `'full'` означает полную отмену, строка `'20.00'` — возврат 20,00.
- Для `fiscal_confirm.php` укажите `$fiscalConfirmOrderId` преавторизации на 50,00. Для `fiscal_cancel.php` укажите в `$fiscalCancelOrderId` номер оплаченного заказа из `fiscal_payment_post.php` на 50,00. Сверьте позиции чека перед возвратом.
- Оба примера запроса результатов обращаются к Uniteller при открытии страницы. Укажите `$resultsOrderId` для одного заказа или оставьте пустую строку для отчёта за 24 часа.

Для повторного списания укажите в `example/credentials.php` номер оплаченного родительского заказа в `$recurrentParentOrderId` и новый номер в `$recurrentOrderId`. Пример запрашивает списание `20.00`. Для получения результатов проверьте диапазон дат или идентификатор заказа в скрипте.

[callback.php](example/callback.php) принимает POST-уведомления Uniteller и проверяет подпись. На стартовой странице ссылки на него нет. Для доставки уведомлений укажите в настройках магазина доступный Uniteller URL обработчика. Адрес `localhost` доступен только на вашей машине.

## Тесты

Выполните команды из корня репозитория.

```sh
composer install
vendor/bin/phpunit
```

Один тест проверяет HTTP-заголовок через Xdebug. Если расширение не установлено, остальные тесты можно запустить так:

```sh
vendor/bin/phpunit --filter '^(?!.*testGoSendsHeader)'
```

## История изменений

Изменения к следующему релизу перечислены в [changelog](CHANGELOG.md).

## Авторство и лицензия

Автор исходного SDK — `roquie`. Форк распространяется по [лицензии MIT](LICENSE) с сохранением исходного уведомления об авторских правах `Copyright (c) 2022 SpaceTab.io`.
