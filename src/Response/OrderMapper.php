<?php

namespace Tmconsulting\Uniteller\Response;

use Tmconsulting\Uniteller\Order\Order;
use Tmconsulting\Uniteller\Parameter\Enum\ResponsePaymentType;
use Tmconsulting\Uniteller\Parameter\Enum\SFields;
use Tmconsulting\Uniteller\Request\ParserReceiptFromBase64;

/**
 * Заполняет заказ по именам полей S_FIELDS независимо от формата ответа.
 *
 * @internal
 */
final class OrderMapper
{
    /** @var ParserReceiptFromBase64 */
    private $parserReceipt;

    public function __construct(ParserReceiptFromBase64 $parserReceipt)
    {
        $this->parserReceipt = $parserReceipt;
    }

    public function map(array $item): Order
    {
        $receipts = null;
        if (!empty($item[SFields::RECEIPT])) {
            $receipts = $this->parserReceipt->parse($item[SFields::RECEIPT]);
        }
        $order = (new Order())
            ->setOrderNumber($item[SFields::ORDER_NUMBER] ?? null)
            ->setResponseCode($item[SFields::RESPONSE_CODE] ?? null)
            ->setRecommendation($item[SFields::RECOMMENDATION] ?? null)
            ->setMessage($item[SFields::MESSAGE] ?? null)
            ->setComment($item[SFields::COMMENT] ?? null)
            ->setDate($item[SFields::DATE] ?? null)
            ->setTotal($item[SFields::TOTAL] ?? null)
            ->setCurrency($item[SFields::CURRENCY] ?? null)
            ->setCardType($item[SFields::CARD_TYPE] ?? null)
            ->setCardNumber($item[SFields::CARD_NUMBER] ?? null)
            ->setLastName($item[SFields::LAST_NAME] ?? null)
            ->setFirstName($item[SFields::FIRST_NAME] ?? null)
            ->setMiddleName($item[SFields::MIDDLE_NAME] ?? null)
            ->setAddress($item[SFields::ADDRESS] ?? null)
            ->setEmail($item[SFields::EMAIL] ?? null)
            ->setCountry($item[SFields::COUNTRY] ?? null)
            ->setRate($item[SFields::RATE] ?? null)
            ->setApprovalCode($item[SFields::APPROVAL_CODE] ?? null)
            ->setCardSubType($item[SFields::CARD_SUB_TYPE] ?? null)
            ->setCardHolder($item[SFields::CARD_HOLDER] ?? null)
            ->setIp($item[SFields::IP_ADDRESS] ?? null)
            ->setProtocolTypeName($item[SFields::PROTOCOL_TYPE_NAME] ?? null)
            ->setBillNumber($item[SFields::BILL_NUMBER] ?? null)
            ->setBankName($item[SFields::BANK_NAME] ?? null)
            ->setStatus($item[SFields::STATUS] ?? null)
            ->setErrorComment($item[SFields::ERROR_COMMENT] ?? null)
            ->setProcessingName($item[SFields::PROCESSING_NAME] ?? null)
            ->setPacketDate($item[SFields::PACKET_DATE] ?? null)
            ->setPaymentType(ResponsePaymentType::fromResult($item[SFields::PAYMENT_TYPE] ?? null))
            ->setPhone($item[SFields::PHONE] ?? null)
            ->setIData($item[SFields::I_DATA] ?? null)
            ->setPtCode($item[SFields::PT_CODE] ?? null)
            ->setEMoneyType($item[SFields::E_MONEY_TYPE] ?? null)
            ->setEOrderData($item[SFields::E_ORDER_DATA] ?? null)
            ->setCardIdp($item[SFields::CARD_IDP] ?? null)
            ->setAcquirerID($item[SFields::ACQUIRER_ID] ?? null)
            ->setParentOrderNumber($item[SFields::PARENT_ORDER_NUMBER] ?? null)
            ->setBookingcomId($item[SFields::BOOKINGCOM_ID] ?? null)
            ->setBookingcomPincode($item[SFields::BOOKINGCOM_PINCODE] ?? null)
            ->setLoanId($item[SFields::LOAN_ID] ?? null)
            ->setQrcId($item[SFields::QRC_ID] ?? null)
            ->setReceipts($receipts)
            ->setSberOrderId($item[SFields::SBER_ORDER_ID] ?? null)
            ->setSum($item[SFields::SUM] ?? null)
            ->setTokenIdp($item[SFields::TOKEN_IDP] ?? null)
            ->setGiftCert($item[SFields::GIFT_CERT] ?? null)
            ->setOpkcID($item[SFields::OPKC_ID] ?? null)
            ->setTpayRequestId($item[SFields::TPAY_REQUEST_ID] ?? null)
            ->setLkOrderUrl($item[SFields::LK_ORDER_URL] ?? null)
            ->setBnplRequestId($item[SFields::BNPL_REQUEST_ID] ?? null);
        if (isset($item[SFields::CVC2])) {
            $order->setCvc2((int)$item[SFields::CVC2]);
        }
        if (isset($item[SFields::ERROR_CODE])) {
            $order->setErrorCode((int)$item[SFields::ERROR_CODE]);
        }
        if (isset($item[SFields::IS_OTHER_CARD])) {
            $order->setIsOtherCard((bool)$item[SFields::IS_OTHER_CARD]);
        }
        if (isset($item[SFields::NEED_CONFIRM])) {
            $order->setNeedConfirm((int)$item[SFields::NEED_CONFIRM]);
        }
        if (isset($item[SFields::GDS_PAYMENT_PURPOSE_ID])) {
            $order->setGdsPaymentPurposeId((int)$item[SFields::GDS_PAYMENT_PURPOSE_ID]);
        }

        return $order;
    }
}
