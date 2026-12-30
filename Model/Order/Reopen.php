<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model\Order;

use Magento\Sales\Model\Order;

/**
 * Opens a cancelled order again, because a payment can arrive after the payment window.
 */
class Reopen
{
    /**
     * @param StockReservation $stockReservation
     */
    public function __construct(private readonly StockReservation $stockReservation)
    {
    }

    /**
     * Removes the cancellation from the order and reserves its items again.
     *
     * @param Order $order
     * @return void
     */
    public function execute(Order $order): void
    {
        foreach ($order->getAllItems() as $item) {
            $item->setQtyCanceled(0)->setTaxCanceled(0)->setDiscountTaxCompensationCanceled(0);
        }
        foreach (['subtotal', 'tax', 'shipping', 'discount', 'total'] as $total) {
            $order->setData($total . '_canceled', 0)->setData('base_' . $total . '_canceled', 0);
        }
        $order->setState(Order::STATE_PENDING_PAYMENT)
            ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_PENDING_PAYMENT));
        if (!$this->stockReservation->reserve($order)) {
            $order->addCommentToStatusHistory(
                (string) __('The cancellation gave the items back to the stock. Check that they are still available.')
            );
        }
    }
}
