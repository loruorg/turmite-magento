<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Controller\Checkout;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Turmite\CryptoPayment\Model\Config;

/**
 * Gives the customer the cart back after a payment that expired.
 */
class Cancel implements HttpGetActionInterface
{
    /**
     * @param Session $checkoutSession
     * @param RedirectFactory $redirectFactory
     * @param ManagerInterface $messageManager
     */
    public function __construct(
        private readonly Session $checkoutSession,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager
    ) {
    }

    /**
     * Restores the cart of an order that is not paid. The order itself changes only through an IPN.
     *
     * @return Redirect
     */
    public function execute()
    {
        $order = $this->checkoutSession->getLastRealOrder();
        if ($order->getId()
            && $order->getPayment()->getMethod() === Config::METHOD
            && (float) $order->getTotalPaid() === 0.0
            && $this->checkoutSession->restoreQuote()
        ) {
            $this->messageManager->addNoticeMessage(
                __('The crypto payment did not finish. You can place the order again.')
            );
        }

        return $this->redirectFactory->create()->setPath('checkout/cart');
    }
}
