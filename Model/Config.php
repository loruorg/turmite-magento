<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The settings of the payment method.
 */
class Config
{
    public const METHOD = 'turmite';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    /**
     * True when the method is on and has all that it needs.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isReady(?int $storeId): bool
    {
        return $this->value('active', $storeId) === '1'
            && $this->serverUrl($storeId) !== ''
            && $this->apiKey($storeId) !== ''
            && $this->ipnSecret($storeId) !== '';
    }

    /**
     * The site URL of the Turmite server.
     *
     * @param int|null $storeId
     * @return string
     */
    public function serverUrl(?int $storeId): string
    {
        return $this->value('api_url', $storeId);
    }

    /**
     * The project API key.
     *
     * @param int|null $storeId
     * @return string
     */
    public function apiKey(?int $storeId): string
    {
        return $this->value('api_key', $storeId);
    }

    /**
     * The IPN secret of the project.
     *
     * @param int|null $storeId
     * @return string
     */
    public function ipnSecret(?int $storeId): string
    {
        return $this->value('ipn_secret', $storeId);
    }

    /**
     * The text below the payment method at checkout.
     *
     * @param int|null $storeId
     * @return string
     */
    public function description(?int $storeId): string
    {
        return $this->value('description', $storeId);
    }

    /**
     * The status of an order when its payment is finished.
     *
     * @param int|null $storeId
     * @return string
     */
    public function paidStatus(?int $storeId): string
    {
        return $this->value('paid_status', $storeId);
    }

    /**
     * Reads a setting. Magento decrypts the ones that have an encrypted backend model in config.xml.
     *
     * @param string $field
     * @param int|null $storeId
     * @return string
     */
    private function value(string $field, ?int $storeId): string
    {
        $path = 'payment/' . self::METHOD . '/' . $field;

        return trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId));
    }
}
