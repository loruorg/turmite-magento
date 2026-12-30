<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

use Turmite\CryptoPayment\Api\Data\PlacedOrderInterface;

/**
 * @inheritdoc
 */
class PlacedOrder implements PlacedOrderInterface
{
    /**
     * @param int $orderId
     * @param string $orderNumber
     * @param string $invoiceUrl
     */
    public function __construct(
        private readonly int $orderId,
        private readonly string $orderNumber,
        private readonly string $invoiceUrl
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getOrderId(): int
    {
        return $this->orderId;
    }

    /**
     * @inheritdoc
     */
    public function getOrderNumber(): string
    {
        return $this->orderNumber;
    }

    /**
     * @inheritdoc
     */
    public function getInvoiceUrl(): string
    {
        return $this->invoiceUrl;
    }
}
