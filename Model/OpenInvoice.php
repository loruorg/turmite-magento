<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

use Magento\Sales\Model\Order;

/**
 * Finds the page where the customer can pay an order.
 */
class OpenInvoice
{
    /**
     * The invoice page of an order that waits for its payment, or null.
     *
     * @param Order $order
     * @return string|null
     */
    public function url(Order $order): ?string
    {
        $payment = $order->getPayment();
        if (!$payment || $payment->getMethod() !== Config::METHOD || !$this->isWaiting($order)) {
            return null;
        }
        $url = (string) $payment->getAdditionalInformation(PaymentData::INVOICE_URL);

        return $url === '' ? null : $url;
    }

    /**
     * True for an order that has no payment yet and is not cancelled.
     *
     * @param Order $order
     * @return bool
     */
    private function isWaiting(Order $order): bool
    {
        return in_array($order->getState(), [Order::STATE_PENDING_PAYMENT, Order::STATE_HOLDED], true)
            && (float) $order->getTotalPaid() === 0.0;
    }
}
