<?php
/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
declare(strict_types=1);

namespace Turmite\CryptoPayment\Model;

use Turmite\Http\CurlTransport;
use Turmite\TurmiteClient;

/**
 * Makes the API client of a store.
 */
class ClientFactory
{
    private const TIMEOUT = 20;

    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Makes the client with the settings of the store.
     *
     * @param int $storeId
     * @return TurmiteClient
     */
    public function create(int $storeId): TurmiteClient
    {
        return new TurmiteClient(
            $this->config->serverUrl($storeId),
            $this->config->apiKey($storeId),
            new CurlTransport(self::TIMEOUT)
        );
    }
}
