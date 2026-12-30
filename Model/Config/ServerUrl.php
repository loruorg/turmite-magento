<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model\Config;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * Checks the Turmite URL before it is saved.
 */
class ServerUrl extends Value
{
    /**
     * Refuses text that is not an http or https URL.
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $url = rtrim(trim((string) $this->getValue()), '/');
        if ($url !== '' && preg_match('~^https?://[^/\s?#]+[^\s?#]*$~i', $url) !== 1) {
            throw new LocalizedException(
                __('The Turmite URL must be a full URL that starts with https:// or http://, without a "?" or "#".')
            );
        }
        $this->setValue($url);

        return parent::beforeSave();
    }
}
