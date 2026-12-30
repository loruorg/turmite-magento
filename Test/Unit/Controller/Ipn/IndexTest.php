<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Test\Unit\Controller\Ipn;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Turmite\CryptoPayment\Controller\Ipn\Index;
use Turmite\CryptoPayment\Model\Config;
use Turmite\CryptoPayment\Model\OrderUpdater;
use Turmite\Payment;

class IndexTest extends TestCase
{
    private const PAYMENT = '{"payment_id":5077125051,"purchase_id":"6084815412","invoice_id":4522625843,'
        . '"payment_status":"finished","pay_address":"bc1q","price_amount":49.9,"price_currency":"usd",'
        . '"pay_amount":0.00123,"actually_paid":0.00123,"pay_currency":"btc","order_id":"000000042",'
        . '"order_description":null,"outcome_amount":null,"outcome_currency":"btc","network":"btc",'
        . '"network_precision":8,"smart_contract":null,"payin_hash":null,"payout_hash":null,'
        . '"payment_url":"https://pay.example.com/pay/a","created_at":"2026-10-23T12:00:00.000Z",'
        . '"updated_at":"2026-10-23T12:14:03.512Z","expiration_estimate_date":"2026-10-23T13:00:00.000Z"}';

    /**
     * The vectors come from the signing code of the Turmite server. Their time is over, so each one is refused
     * with 401, and the same body with a new signature is not.
     */
    public function testSignatureVectors(): void
    {
        $vectors = json_decode((string) file_get_contents(__DIR__ . '/../../_files/signatures.json'), true);
        self::assertNotEmpty($vectors);
        foreach ($vectors as $vector) {
            $time = (string) $vector['timestamp'];
            $mac = 'v1=' . hash_hmac('sha256', $time . '.' . $vector['body'], $vector['secret']);
            self::assertSame($vector['signature_v1'], $mac, $vector['name']);
            self::assertSame(401, $this->answer($vector['body'], $vector['secret'], $time, $mac), $vector['name']);
            $status = $this->answer($vector['body'], $vector['secret']);
            self::assertContains($status, [200, 400], $vector['name']);
        }
    }

    public function testAPaymentUpdatesItsOrder(): void
    {
        self::assertSame(200, $this->answer(self::PAYMENT, 's', null, null, true));
    }

    public function testAnUnknownOrderGets404(): void
    {
        self::assertSame(404, $this->answer(self::PAYMENT, 's', null, null, false));
    }

    public function testAFailureGets500(): void
    {
        self::assertSame(500, $this->answer(self::PAYMENT, 's', null, null, new \RuntimeException('Deadlock')));
    }

    public function testAWrongOrMissingSignatureGets401(): void
    {
        self::assertSame(401, $this->answer(self::PAYMENT, 's', (string) time(), 'v1=' . str_repeat('0', 64)));
        self::assertSame(401, $this->answer(self::PAYMENT, 's', (string) time(), ''));
        self::assertSame(401, $this->answer(self::PAYMENT, ''));
    }

    public function testASignedBodyThatIsNotJsonGets400(): void
    {
        self::assertSame(400, $this->answer('payment_id=1', 's'));
    }

    /**
     * Sends a body to the controller and returns the status of the answer.
     *
     * @param string $body
     * @param string $secret
     * @param string|null $time
     * @param string|null $signature
     * @param bool|\Throwable $update
     * @return int
     */
    private function answer(
        string $body,
        string $secret,
        ?string $time = null,
        ?string $signature = null,
        bool|\Throwable $update = true
    ): int {
        $time ??= (string) time();
        $signature ??= 'v1=' . hash_hmac('sha256', $time . '.' . $body, $secret);
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturn('3');
        $request->method('getContent')->willReturn($body);
        $request->method('getHeader')->willReturnMap([
            ['x-turmite-timestamp', false, $time],
            ['x-turmite-signature', false, $signature],
        ]);
        $config = $this->createStub(Config::class);
        $config->method('ipnSecret')->willReturn($secret);
        $updater = $this->createStub(OrderUpdater::class);
        $updater->method('update')->willReturnCallback(static function (Payment $payment, int $storeId) use ($update) {
            self::assertSame(3, $storeId);
            self::assertSame('5077125051', $payment->paymentId);
            if ($update instanceof \Throwable) {
                throw $update;
            }
            return $update;
        });
        $status = 0;
        $json = $this->createStub(Json::class);
        $json->method('setHttpResponseCode')->willReturnCallback(static function (int $code) use (&$status, $json) {
            $status = $code;
            return $json;
        });
        $json->method('setData')->willReturnSelf();
        $factory = $this->createStub(JsonFactory::class);
        $factory->method('create')->willReturn($json);

        (new Index($request, $factory, $config, $updater, new NullLogger()))->execute();

        return $status;
    }
}
