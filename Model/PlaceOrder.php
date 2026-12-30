<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Api\GuestCartManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Turmite\CryptoPayment\Api\Data\PlacedOrderInterface;
use Turmite\CryptoPayment\Api\Data\PlacedOrderInterfaceFactory;
use Turmite\CryptoPayment\Api\PlaceOrderInterface;

/**
 * @inheritdoc
 */
class PlaceOrder implements PlaceOrderInterface
{
    /**
     * @param CartManagementInterface $carts
     * @param GuestCartManagementInterface $guestCarts
     * @param PaymentInterfaceFactory $paymentFactory
     * @param OrderRepositoryInterface $orderRepository
     * @param PlacedOrderInterfaceFactory $placedOrderFactory
     */
    public function __construct(
        private readonly CartManagementInterface $carts,
        private readonly GuestCartManagementInterface $guestCarts,
        private readonly PaymentInterfaceFactory $paymentFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly PlacedOrderInterfaceFactory $placedOrderFactory
    ) {
    }

    /**
     * @inheritdoc
     */
    public function placeGuestOrder(string $cartId): PlacedOrderInterface
    {
        return $this->placed((int) $this->guestCarts->placeOrder($cartId, $this->payment()));
    }

    /**
     * @inheritdoc
     */
    public function placeCustomerOrder(int $cartId): PlacedOrderInterface
    {
        return $this->placed((int) $this->carts->placeOrder($cartId, $this->payment()));
    }

    /**
     * Selects the payment method.
     *
     * @return PaymentInterface
     */
    private function payment(): PaymentInterface
    {
        return $this->paymentFactory->create()->setMethod(Config::METHOD);
    }

    /**
     * Reads the invoice of the new order.
     *
     * @param int $orderId
     * @return PlacedOrderInterface
     */
    private function placed(int $orderId): PlacedOrderInterface
    {
        $order = $this->orderRepository->get($orderId);

        return $this->placedOrderFactory->create([
            'orderId' => $orderId,
            'orderNumber' => (string) $order->getIncrementId(),
            'invoiceUrl' => (string) $order->getPayment()->getAdditionalInformation(PaymentData::INVOICE_URL),
        ]);
    }
}
