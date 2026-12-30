<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Turmite\CryptoPayment\Model\Amount;

class AmountTest extends TestCase
{
    public function testText(): void
    {
        $amount = new Amount();
        self::assertSame('49.9', $amount->text('49.9000'));
        self::assertSame('1200', $amount->text('1200.0000'));
        self::assertSame('0.05', $amount->text(0.05));
        self::assertSame('1.234', $amount->text(1.234));
        self::assertSame('0.3', $amount->text(0.1 + 0.2));
    }
}
