<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Block;

use Magento\Framework\App\Area;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Model\Order;
use Turmite\CryptoPayment\Model\OpenInvoice;
use Turmite\CryptoPayment\Model\PaymentData;

/**
 * The payment details in an order. The merchant sees all of them, the customer sees the link to pay.
 */
class Info extends \Magento\Payment\Block\Info
{
    /**
     * @var string
     */
    protected $_template = 'Turmite_CryptoPayment::info.phtml';

    /**
     * @param Context $context
     * @param OpenInvoice $openInvoice
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly OpenInvoice $openInvoice,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The invoice page of an order that waits for its payment.
     *
     * @return string|null
     */
    public function getOpenInvoiceUrl(): ?string
    {
        $info = $this->getInfo();
        $order = $info instanceof Order\Payment ? $info->getOrder() : null;

        return $order === null ? null : $this->openInvoice->url($order);
    }

    /**
     * Adds the details for the merchant.
     *
     * @param DataObject|array|null $transport
     * @return DataObject
     */
    protected function _prepareSpecificInformation($transport = null)
    {
        $transport = parent::_prepareSpecificInformation($transport);
        if ($this->_appState->getAreaCode() !== Area::AREA_ADMINHTML) {
            return $transport;
        }
        $info = $this->getInfo();
        $value = static fn (string $key): string => (string) $info->getAdditionalInformation($key);
        $received = $value(PaymentData::RECEIVED);
        $rows = [
            (string) __('Turmite Invoice') => $value(PaymentData::INVOICE_ID),
            (string) __('Turmite Payment') => $value(PaymentData::PAYMENT_ID),
            (string) __('Payment Status') => $value(PaymentData::STATUS),
            (string) __('Amount Received') => $received === '' ? '' : (string) __(
                '%1 of %2 %3',
                $received,
                $value(PaymentData::DUE),
                $value(PaymentData::COIN)
            ),
            (string) __('Network') => $value(PaymentData::NETWORK),
            (string) __('Last Transaction') => $value(PaymentData::TRANSACTION),
        ];

        return $transport->addData(array_filter($rows, static fn (string $text): bool => $text !== ''));
    }
}
