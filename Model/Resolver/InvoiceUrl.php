<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Model\Order;
use Turmite\CryptoPayment\Model\OpenInvoice;

/**
 * Resolves `turmite_invoice_url` of the placeOrder mutation.
 */
class InvoiceUrl implements ResolverInterface
{
    /**
     * @param OpenInvoice $openInvoice
     */
    public function __construct(private readonly OpenInvoice $openInvoice)
    {
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $order = $value['orderV2']['model'] ?? null;

        return $order instanceof Order ? $this->openInvoice->url($order) : null;
    }
}
