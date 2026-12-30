<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

/**
 * Writes order totals like the Turmite SDK writes amounts: `49.9000` is `49.9`.
 */
class Amount
{
    /**
     * The decimal text of a total, with the 4 decimals that Magento stores.
     *
     * @param mixed $total
     * @return string
     */
    public function text(mixed $total): string
    {
        return rtrim(rtrim(number_format((float) $total, 4, '.', ''), '0'), '.');
    }
}
