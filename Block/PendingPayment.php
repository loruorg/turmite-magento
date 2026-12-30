<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Block;

use Magento\Checkout\Model\Session;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Turmite\CryptoPayment\Model\OpenInvoice;

/**
 * Tells the customer on the success page that the payment is not confirmed yet.
 */
class PendingPayment extends Template
{
    /**
     * @param Context $context
     * @param Session $checkoutSession
     * @param OpenInvoice $openInvoice
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Session $checkoutSession,
        private readonly OpenInvoice $openInvoice,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The invoice page of the last order when the order waits for its payment.
     *
     * @return string|null
     */
    public function getOpenInvoiceUrl(): ?string
    {
        return $this->openInvoice->url($this->checkoutSession->getLastRealOrder());
    }
}
