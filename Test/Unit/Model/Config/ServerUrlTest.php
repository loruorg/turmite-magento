<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Test\Unit\Model\Config;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use Turmite\CryptoPayment\Model\Config\ServerUrl;

class ServerUrlTest extends TestCase
{
    public function testItCleansTheUrl(): void
    {
        self::assertSame('https://pay.example.com/shop', $this->save(' https://pay.example.com/shop/ '));
        self::assertSame('http://localhost:8080', $this->save('http://localhost:8080'));
        self::assertSame('', $this->save(' '));
    }

    public function testItRefusesOtherText(): void
    {
        foreach (['pay.example.com', 'ftp://pay.example.com', 'https://', 'https://pay.example.com/?a=1'] as $url) {
            try {
                $this->save($url);
                self::fail($url);
            } catch (LocalizedException $e) {
                self::assertStringContainsString('full URL', $e->getMessage());
            }
        }
    }

    /**
     * The value after the check.
     *
     * @param string $url
     * @return string
     */
    private function save(string $url): string
    {
        $value = (new ObjectManager($this))->getObject(ServerUrl::class);
        $value->setValue($url);
        $value->beforeSave();

        return $value->getValue();
    }
}
