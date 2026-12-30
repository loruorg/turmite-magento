<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Gateway;

use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use Psr\Log\LoggerInterface;
use Turmite\CryptoPayment\Model\Amount;
use Turmite\CryptoPayment\Model\ClientFactory;
use Turmite\CryptoPayment\Model\PaymentData;
use Turmite\CryptoPayment\Model\StoreUrls;
use Turmite\TurmiteException;

/**
 * Creates the Turmite invoice while Magento places the order.
 */
class CreateInvoiceCommand implements CommandInterface
{
    /**
     * @param ClientFactory $clientFactory
     * @param StoreUrls $urls
     * @param Amount $amount
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly StoreUrls $urls,
        private readonly Amount $amount,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Saves the invoice in the payment and sets the first state of the order.
     *
     * @param array $commandSubject
     * @return null
     * @throws CommandException
     */
    public function execute(array $commandSubject)
    {
        /** @var Payment $payment */
        $payment = SubjectReader::readPayment($commandSubject)->getPayment();
        $order = $payment->getOrder();
        $storeId = (int) $order->getStoreId();
        $number = (string) $order->getIncrementId();

        try {
            $invoice = $this->clientFactory->create($storeId)->createInvoice(
                priceAmount: $this->amount->text($order->getGrandTotal()),
                priceCurrency: strtolower((string) $order->getOrderCurrencyCode()),
                orderId: $number,
                orderDescription: (string) __('Order #%1', $number),
                ipnCallbackUrl: $this->urls->ipn($storeId),
                successUrl: $this->urls->success($storeId),
                cancelUrl: $this->urls->cancel($storeId)
            );
        } catch (TurmiteException $e) {
            $context = ['status' => $e->status, 'code' => $e->errorCode, 'message' => $e->getMessage()];
        } catch (\InvalidArgumentException $e) {
            $context = ['message' => $e->getMessage()];
        }
        if (!isset($invoice)) {
            $this->logger->error('The invoice request failed.', ['order' => $number] + $context);
            throw new CommandException(
                __('The crypto payment could not start. Try again, or select a different payment method.')
            );
        }

        $payment->setAdditionalInformation(PaymentData::INVOICE_ID, $invoice->id);
        $payment->setAdditionalInformation(PaymentData::INVOICE_URL, $invoice->invoiceUrl);
        // The customer gets the order email when the payment is finished.
        $order->setCanSendNewEmailFlag(false);

        $state = SubjectReader::readStateObject($commandSubject);
        $state->setData('state', Order::STATE_PENDING_PAYMENT);
        $state->setData('status', $order->getConfig()->getStateDefaultStatus(Order::STATE_PENDING_PAYMENT));
        $state->setData('is_notified', false);

        return null;
    }
}
