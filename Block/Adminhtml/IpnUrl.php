<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Block\Adminhtml;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Turmite\CryptoPayment\Model\StoreUrls;

/**
 * Shows the IPN URL of the selected store in the settings.
 */
class IpnUrl extends Field
{
    /**
     * @param Context $context
     * @param StoreUrls $urls
     * @param array $data
     * @param SecureHtmlRenderer|null $secureRenderer
     */
    public function __construct(
        Context $context,
        private readonly StoreUrls $urls,
        array $data = [],
        ?SecureHtmlRenderer $secureRenderer = null
    ) {
        parent::__construct($context, $data, $secureRenderer);
    }

    /**
     * The URL as text. A website or the default settings show the URL of their default store.
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $website = $this->_request->getParam('website');
        $store = $this->_request->getParam('store')
            ?: $this->_storeManager->getWebsite($website ?: true)->getDefaultStore()?->getId();

        return '<code>' . $this->escapeHtml($this->urls->ipn((int) $store)) . '</code>';
    }

    /**
     * The field has no value to inherit.
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();

        return parent::render($element);
    }
}
