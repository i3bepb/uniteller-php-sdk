<?php
/**
 * Created by Roquie.
 * E-mail: roquie0@gmail.com
 * GitHub: Roquie
 */

require __DIR__ . '/../vendor/autoload.php';

// Включайте только локально с тестовыми данными. При расчёте подписи
// в браузере будут видны пароль магазина и данные покупателя.
$debug = false;

$shopId = 'yourShopId';
$login = '12345';
$password = 'your_password';
$email = 'buyer@example.com';
$phone = '+78004005001';
$returnOk = 'https://shop.example/payment/success';
$returnNo = 'https://shop.example/payment/failure';

// RRN тестовой преавторизации из BillNumber. Укажите 12 цифр строкой перед запуском confirm.php.
$preAuthBillNumber = '';

// Для cancel.php укажите номер и сумму частичного возврата, например '29.00'.
// Для полной отмены явно укажите 'full'.
$cancelOrderId = '';
$cancelSubtotal = '';

// Примеры фискального подтверждения и возврата рассчитаны на тестовый заказ на 50.00.
$fiscalConfirmOrderId = '';
$fiscalCancelOrderId = '';

// Фильтр для results.php и fiscal_results.php. Пустая строка означает последние 24 часа.
$resultsOrderId = '';

// Для recurrent_payment_continue.php укажите оплаченный родительский заказ и новый номер списания.
$recurrentParentOrderId = '';
$recurrentOrderId = '';

/**
 * Класс для вывода лога прямо в браузер
 */
class ShowInBrowserLogger extends \Psr\Log\AbstractLogger implements \Psr\Log\LoggerInterface
{
    /**
     * @param mixed $level
     * @param string $message
     * @param array $context
     */
    public function log($level, $message, array $context = []): void
    {
        $entry = "{$level}: {$message}" . PHP_EOL . print_r($context, true);
        echo '<pre>', htmlspecialchars($entry, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), '</pre>';
    }
}
