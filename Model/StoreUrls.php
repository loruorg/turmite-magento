<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

use Magento\Framework\Url;

/**
 * The storefront URLs that the module gives to Turmite.
 */
class StoreUrls
{
    /**
     * @param Url $url
     */
    public function __construct(private readonly Url $url)
    {
    }

    /**
     * Receives the payment updates. The store ID in the path selects the IPN secret.
     *
     * @param int $storeId
     * @return string
     */
    public function ipn(int $storeId): string
    {
        return $this->build($storeId, 'turmite/ipn/index', ['store_id' => $storeId]);
    }

    /**
     * The order success page.
     *
     * @param int $storeId
     * @return string
     */
    public function success(int $storeId): string
    {
        return $this->build($storeId, 'checkout/onepage/success');
    }

    /**
     * Gives the customer the cart back.
     *
     * @param int $storeId
     * @return string
     */
    public function cancel(int $storeId): string
    {
        return $this->build($storeId, 'turmite/checkout/cancel');
    }

    /**
     * Makes a URL of one store.
     *
     * @param int $storeId
     * @param string $route
     * @param array $params
     * @return string
     */
    private function build(int $storeId, string $route, array $params = []): string
    {
        return $this->url->setScope($storeId)->getUrl($route, $params + ['_secure' => true, '_nosid' => true]);
    }
}
