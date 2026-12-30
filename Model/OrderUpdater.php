<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

use Magento\Framework\Phrase;
use Magento\Sales\Api\CreditmemoManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\CreditmemoFactory;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use Psr\Log\LoggerInterface;
use Turmite\CryptoPayment\Model\Order\Reopen;
use Turmite\Payment;
use Turmite\PaymentStatus;

/**
 * Applies a payment update to its order.
 */
class OrderUpdater
{
    private const MAX_EVENTS = 50;

    /**
     * @param OrderResource $orderResource
     * @param OrderRepositoryInterface $orderRepository
     * @param CreditmemoFactory $creditmemoFactory
     * @param CreditmemoManagementInterface $creditmemoManagement
     * @param OrderSender $orderSender
     * @param Reopen $reopen
     * @param Config $config
     * @param Amount $amount
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderResource $orderResource,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly CreditmemoFactory $creditmemoFactory,
        private readonly CreditmemoManagementInterface $creditmemoManagement,
        private readonly OrderSender $orderSender,
        private readonly Reopen $reopen,
        private readonly Config $config,
        private readonly Amount $amount,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Updates the order in one transaction that holds a lock on its row, so two updates cannot pay it twice.
     *
     * @param Payment $payment
     * @param int $storeId
     * @return bool False when the store has no such order.
     * @throws \Throwable
     */
    public function update(Payment $payment, int $storeId): bool
    {
        $connection = $this->orderResource->getConnection();
        $connection->beginTransaction();
        try {
            $select = $connection->select()
                ->from($this->orderResource->getMainTable(), 'entity_id')
                ->where('increment_id = ?', (string) $payment->orderId)
                ->where('store_id = ?', $storeId)
                ->forUpdate();
            $orderId = (int) $connection->fetchOne($select);
            $order = $orderId === 0 ? null : $this->orderRepository->get($orderId);
            $paid = $order !== null && $order->getPayment()->getMethod() === Config::METHOD
                && $this->apply($order, $payment);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
        if ($paid) {
            $this->orderSender->send($order);
        }

        return $order !== null;
    }

    /**
     * Applies the update one time.
     *
     * @param Order $order
     * @param Payment $payment
     * @return bool True when the update paid the order.
     */
    private function apply(Order $order, Payment $payment): bool
    {
        $info = $order->getPayment();
        $finished = $payment->isPaid();
        // Each deposit after `finished` comes again as `finished` with a larger amount.
        $event = $payment->paymentId . ':' . $payment->paymentStatus . ($finished ? ':' . $payment->actuallyPaid : '');
        $events = (array) $info->getAdditionalInformation(PaymentData::EVENTS);
        if (in_array($event, $events, true)) {
            return false;
        }
        $info->setAdditionalInformation(
            PaymentData::EVENTS,
            array_slice([...array_values(array_filter($events)), $event], -self::MAX_EVENTS)
        );

        $wasPaid = $this->isPaid($order);
        $mismatch = $this->mismatch($order, $payment);
        if ($mismatch !== []) {
            $this->note($order, __(
                'Turmite payment %1 (%2) does not agree with the order: %3. Examine it in the Turmite dashboard.',
                $payment->paymentId,
                $payment->paymentStatus,
                implode(', ', $mismatch)
            ), !$wasPaid);
        } elseif ($this->remember($order, $payment) || $finished) {
            $this->change($order, $payment, $wasPaid);
        }
        $this->orderRepository->save($order);
        $this->logger->info('IPN applied.', ['order' => $order->getIncrementId(), 'event' => $event]);

        return !$wasPaid && $this->isPaid($order);
    }

    /**
     * Changes the order for the payment status.
     *
     * @param Order $order
     * @param Payment $payment
     * @param bool $wasPaid
     * @return void
     */
    private function change(Order $order, Payment $payment, bool $wasPaid): void
    {
        $id = $payment->paymentId;
        $coin = strtoupper($payment->payCurrency);
        switch ($payment->paymentStatus) {
            case PaymentStatus::FINISHED:
                if (!$wasPaid) {
                    $this->pay($order, $payment);
                } elseif ($id === $order->getPayment()->getLastTransId()) {
                    $this->note($order, __(
                        'Turmite payment %1 received more funds: %2 %3 in total.',
                        $id,
                        $payment->actuallyPaid,
                        $coin
                    ));
                } else {
                    $this->note($order, __(
                        'The order is already paid. Turmite payment %1 also finished with %2 %3. '
                        . 'Examine it for a double payment.',
                        $id,
                        $payment->actuallyPaid,
                        $coin
                    ));
                }
                break;
            case PaymentStatus::PARTIALLY_PAID:
                $this->note($order, __(
                    'Turmite payment %1 is partially paid: %2 of %3 %4 received.',
                    $id,
                    $payment->actuallyPaid,
                    $payment->payAmount,
                    $coin
                ), !$wasPaid);
                break;
            case PaymentStatus::EXPIRED:
            case PaymentStatus::FAILED:
                if ($order->getState() === Order::STATE_PENDING_PAYMENT) {
                    $order->cancel();
                }
                $this->note($order, __('Turmite payment %1: %2.', $id, $payment->paymentStatus));
                break;
            case PaymentStatus::REFUNDED:
                $this->refund($order, $wasPaid);
                $this->note($order, __('Turmite payment %1 is refunded.', $id));
                break;
            default:
                $this->note($order, __('Turmite payment %1: %2.', $id, $payment->paymentStatus));
        }
    }

    /**
     * Creates the Magento invoice and sets the status for a paid order.
     *
     * @param Order $order
     * @param Payment $payment
     * @return void
     */
    private function pay(Order $order, Payment $payment): void
    {
        if ($order->canUnhold()) {
            $order->unhold();
        }
        if ($order->isCanceled()) {
            $this->reopen->execute($order);
            $this->note($order, __('The payment came after the cancellation, so the order is open again.'));
        }
        $this->note($order, __(
            'Turmite payment %1 finished: %2 %3 received on %4.',
            $payment->paymentId,
            $payment->actuallyPaid,
            strtoupper($payment->payCurrency),
            strtoupper($payment->network)
        ));
        $order->getPayment()
            ->setTransactionId($payment->paymentId)
            ->setIsTransactionClosed(true)
            ->registerCaptureNotification($order->getBaseTotalDue(), true);

        $status = $this->config->paidStatus((int) $order->getStoreId());
        if (isset($order->getConfig()->getStateStatuses(Order::STATE_PROCESSING)[$status])) {
            $order->setStatus($status);
        }
    }

    /**
     * Records the refund that the merchant sent. Magento sends no funds.
     *
     * @param Order $order
     * @param bool $wasPaid
     * @return void
     */
    private function refund(Order $order, bool $wasPaid): void
    {
        if ($wasPaid) {
            if ($order->canCreditmemo()) {
                $this->creditmemoManagement->refund($this->creditmemoFactory->createByOrder($order), true);
            }
            return;
        }
        if ($order->canUnhold()) {
            $order->unhold();
        }
        $order->cancel();
    }

    /**
     * Saves the details of the newest payment of the order.
     *
     * @param Order $order
     * @param Payment $payment
     * @return bool False for an older payment, or an older update of the same payment.
     */
    private function remember(Order $order, Payment $payment): bool
    {
        $info = $order->getPayment();
        $latest = (string) $info->getAdditionalInformation(PaymentData::PAYMENT_ID);
        $isPaying = $payment->paymentId === $info->getLastTransId();
        if (!$isPaying && ($this->compareIds($payment->paymentId, $latest) < 0 || $this->isPaid($order))) {
            return false;
        }
        $updated = $payment->updatedAt->format('Y-m-d H:i:s.v');
        if ($payment->paymentId === $latest && $updated < $info->getAdditionalInformation(PaymentData::UPDATED)) {
            return false;
        }
        $details = [
            PaymentData::PAYMENT_ID => $payment->paymentId,
            PaymentData::UPDATED => $updated,
            PaymentData::STATUS => $payment->paymentStatus,
            PaymentData::RECEIVED => $payment->actuallyPaid,
            PaymentData::DUE => $payment->payAmount,
            PaymentData::COIN => strtoupper($payment->payCurrency),
            PaymentData::NETWORK => strtoupper($payment->network),
            PaymentData::TRANSACTION => $payment->payinHash,
        ];
        foreach ($details as $key => $value) {
            $info->setAdditionalInformation($key, $value);
        }

        return true;
    }

    /**
     * Names the fields of the payment that do not agree with the order.
     *
     * @param Order $order
     * @param Payment $payment
     * @return string[]
     */
    private function mismatch(Order $order, Payment $payment): array
    {
        $invoiceId = (string) $order->getPayment()->getAdditionalInformation(PaymentData::INVOICE_ID);

        return array_keys(array_filter([
            'invoice_id' => $payment->invoiceId !== $invoiceId,
            'price_currency' => strcasecmp($payment->priceCurrency, (string) $order->getOrderCurrencyCode()) !== 0,
            'price_amount' => $payment->priceAmount !== $this->amount->text($order->getGrandTotal()),
        ]));
    }

    /**
     * True when the order has a payment or is refunded.
     *
     * @param Order $order
     * @return bool
     */
    private function isPaid(Order $order): bool
    {
        $paidStates = [Order::STATE_PROCESSING, Order::STATE_COMPLETE, Order::STATE_CLOSED];

        return (float) $order->getTotalPaid() > 0 || in_array($order->getState(), $paidStates, true);
    }

    /**
     * Adds a note to the order, and holds the order when that is possible and asked for.
     *
     * @param Order $order
     * @param Phrase $text
     * @param bool $hold
     * @return void
     */
    private function note(Order $order, Phrase $text, bool $hold = false): void
    {
        if ($hold && $order->canHold()) {
            $order->hold();
        }
        $order->addCommentToStatusHistory((string) $text);
    }

    /**
     * Compares two decimal IDs of any length.
     *
     * @param string $a
     * @param string $b
     * @return int
     */
    private function compareIds(string $a, string $b): int
    {
        return [strlen($a), $a] <=> [strlen($b), $b];
    }
}
