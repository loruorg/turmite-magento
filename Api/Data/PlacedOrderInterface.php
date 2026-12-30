<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Api\Data;

/**
 * An order that waits for its crypto payment.
 *
 * @api
 */
interface PlacedOrderInterface
{
    /**
     * The entity ID of the order.
     *
     * @return int
     */
    public function getOrderId(): int;

    /**
     * The order number that the customer sees.
     *
     * @return string
     */
    public function getOrderNumber(): string;

    /**
     * The Turmite page where the customer pays.
     *
     * @return string
     */
    public function getInvoiceUrl(): string;
}
