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
use Turmite\CryptoPayment\Model\OpenInvoice;

/**
 * Sends the customer from the checkout to the Turmite invoice of the new order.
 */
class Start implements HttpGetActionInterface
{
    /**
     * @param Session $checkoutSession
     * @param RedirectFactory $redirectFactory
     * @param OpenInvoice $openInvoice
     */
    public function __construct(
        private readonly Session $checkoutSession,
        private readonly RedirectFactory $redirectFactory,
        private readonly OpenInvoice $openInvoice
    ) {
    }

    /**
     * Redirects to the invoice, or to the cart when there is nothing to pay.
     *
     * @return Redirect
     */
    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $url = $this->openInvoice->url($this->checkoutSession->getLastRealOrder());

        return $url === null ? $redirect->setPath('checkout/cart') : $redirect->setUrl($url);
    }
}
