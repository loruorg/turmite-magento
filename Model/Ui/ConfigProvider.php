<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model\Ui;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Turmite\CryptoPayment\Model\Config;

/**
 * Gives the settings of the payment method to the checkout page.
 */
class ConfigProvider implements ConfigProviderInterface
{
    /**
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getConfig()
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isReady($storeId)) {
            return [];
        }

        return ['payment' => [Config::METHOD => [
            'description' => $this->config->description($storeId),
            'startUrl' => $this->url->getUrl('turmite/checkout/start', ['_secure' => true]),
        ]]];
    }
}
