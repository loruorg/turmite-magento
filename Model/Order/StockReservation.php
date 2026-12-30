<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model\Order;

use Magento\Framework\Api\ExtensionAttributesFactory;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface;
use Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface;
use Magento\InventorySalesApi\Api\Data\ItemToSellInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\Data\SalesEventInterface;
use Magento\InventorySalesApi\Api\PlaceReservationsForSalesEventInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Reserves the stock of an order again after its cancellation gave it back.
 *
 * Uses the object manager, because a store can run without the Inventory modules.
 */
class StockReservation
{
    /**
     * @param Manager $moduleManager
     * @param ObjectManagerInterface $objectManager
     * @param ExtensionAttributesFactory $extensionFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Manager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly ExtensionAttributesFactory $extensionFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Reserves the items.
     *
     * @param Order $order
     * @return bool False when the stock is not reserved.
     */
    public function reserve(Order $order): bool
    {
        if (!$this->moduleManager->isEnabled('Magento_InventorySales')) {
            return false;
        }
        try {
            $items = $this->items($order);
            if ($items !== []) {
                $this->objectManager->get(PlaceReservationsForSalesEventInterface::class)
                    ->execute($items, $this->channel($order), $this->event($order));
            }

            return true;
        } catch (\Throwable $e) {
            $this->logger->error(
                'The stock of a reopened order is not reserved.',
                ['order' => $order->getIncrementId(), 'message' => $e->getMessage()]
            );

            return false;
        }
    }

    /**
     * The items with a negative quantity, as in a new order.
     *
     * @param Order $order
     * @return ItemToSellInterface[]
     */
    private function items(Order $order): array
    {
        $isAllowed = $this->objectManager->get(IsSourceItemManagementAllowedForProductTypeInterface::class);
        $quantities = [];
        foreach ($order->getAllItems() as $item) {
            if ($isAllowed->execute((string) $item->getProductType())) {
                $productId = (int) $item->getProductId();
                $quantities[$productId] = ($quantities[$productId] ?? 0) - (float) $item->getQtyOrdered();
            }
        }
        if ($quantities === []) {
            return [];
        }
        $skus = $this->objectManager->get(GetSkusByProductIdsInterface::class)->execute(array_keys($quantities));

        return array_map(
            fn (int $id): ItemToSellInterface => $this->objectManager->create(
                ItemToSellInterface::class,
                ['sku' => $skus[$id], 'qty' => $quantities[$id]]
            ),
            array_keys($quantities)
        );
    }

    /**
     * The website of the order.
     *
     * @param Order $order
     * @return SalesChannelInterface
     */
    private function channel(Order $order): SalesChannelInterface
    {
        return $this->objectManager->create(SalesChannelInterface::class, ['data' => [
            SalesChannelInterface::TYPE => SalesChannelInterface::TYPE_WEBSITE,
            SalesChannelInterface::CODE => $order->getStore()->getWebsite()->getCode(),
        ]]);
    }

    /**
     * The reason of the reservation.
     *
     * @param Order $order
     * @return SalesEventInterface
     */
    private function event(Order $order): SalesEventInterface
    {
        $event = $this->objectManager->create(SalesEventInterface::class, [
            'type' => SalesEventInterface::EVENT_ORDER_PLACED,
            'objectType' => SalesEventInterface::OBJECT_TYPE_ORDER,
            'objectId' => (string) $order->getEntityId(),
        ]);
        $event->setExtensionAttributes($this->extensionFactory->create(SalesEventInterface::class, [
            'data' => ['objectIncrementId' => (string) $order->getIncrementId()],
        ]));

        return $event;
    }
}
