<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

/**
 * The keys of the additional information of an order payment.
 */
class PaymentData
{
    public const INVOICE_ID = 'turmite_invoice_id';
    public const INVOICE_URL = 'turmite_invoice_url';
    public const PAYMENT_ID = 'turmite_payment_id';
    public const STATUS = 'turmite_status';
    public const UPDATED = 'turmite_updated';
    public const RECEIVED = 'turmite_received';
    public const DUE = 'turmite_due';
    public const COIN = 'turmite_coin';
    public const NETWORK = 'turmite_network';
    public const TRANSACTION = 'turmite_transaction';
    public const EVENTS = 'turmite_events';
}
