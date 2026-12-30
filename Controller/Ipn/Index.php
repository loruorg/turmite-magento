<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Controller\Ipn;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Turmite\CryptoPayment\Model\Config;
use Turmite\CryptoPayment\Model\OrderUpdater;
use Turmite\Webhook;
use Turmite\WebhookException;

/**
 * Receives the payment updates of Turmite. The signature replaces the login and the form key.
 */
class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @param Http $request
     * @param JsonFactory $jsonFactory
     * @param Config $config
     * @param OrderUpdater $orderUpdater
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Http $request,
        private readonly JsonFactory $jsonFactory,
        private readonly Config $config,
        private readonly OrderUpdater $orderUpdater,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Checks the signature, then updates the order.
     *
     * @return Json
     */
    public function execute()
    {
        $storeId = (int) $this->request->getParam('store_id');
        try {
            $secret = $this->config->ipnSecret($storeId);
            if ($secret === '') {
                return $this->answer(401, 'The store has no IPN secret.');
            }
            $event = Webhook::verify((string) $this->request->getContent(), [
                Webhook::TIMESTAMP_HEADER => $this->request->getHeader(Webhook::TIMESTAMP_HEADER),
                Webhook::SIGNATURE_HEADER => $this->request->getHeader(Webhook::SIGNATURE_HEADER),
            ], $secret);
            // Test and payout events have no payment.
            if ($event->payment !== null && !$this->orderUpdater->update($event->payment, $storeId)) {
                $this->logger->warning('IPN for an unknown order.', ['payment' => $event->payment->paymentId]);

                return $this->answer(404, 'The order was not found.');
            }
        } catch (WebhookException $e) {
            $this->logger->warning('IPN refused.', ['reason' => $e->failure->value]);

            return $this->answer($e->httpStatus(), $e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical('IPN failed.', ['exception' => $e]);

            return $this->answer(500, 'The order was not updated.');
        }

        return $this->answer(200);
    }

    /**
     * @inheritdoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @inheritdoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    /**
     * Answers with JSON.
     *
     * @param int $status
     * @param string|null $error
     * @return Json
     */
    private function answer(int $status, ?string $error = null): Json
    {
        return $this->jsonFactory->create()
            ->setHttpResponseCode($status)
            ->setData($error === null ? ['ok' => true] : ['ok' => false, 'error' => $error]);
    }
}
