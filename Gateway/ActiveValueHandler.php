<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Gateway;

use Magento\Payment\Gateway\Config\ValueHandlerInterface;
use Turmite\CryptoPayment\Model\Config;

/**
 * Hides the payment method until its settings are complete.
 */
class ActiveValueHandler implements ValueHandlerInterface
{
    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @inheritdoc
     */
    public function handle(array $subject, $storeId = null)
    {
        return $this->config->isReady($storeId === null ? null : (int) $storeId);
    }
}
