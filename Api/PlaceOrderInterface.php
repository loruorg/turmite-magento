<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Api;

/**
 * Places an order with Turmite as the payment method and returns the page where the customer pays.
 *
 * @api
 */
interface PlaceOrderInterface
{
    /**
     * Places the order of a guest cart.
     *
     * @param string $cartId
     * @return \Turmite\CryptoPayment\Api\Data\PlacedOrderInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function placeGuestOrder(string $cartId): Data\PlacedOrderInterface;

    /**
     * Places the order of the signed-in customer.
     *
     * @param int $cartId
     * @return \Turmite\CryptoPayment\Api\Data\PlacedOrderInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function placeCustomerOrder(int $cartId): Data\PlacedOrderInterface;
}
