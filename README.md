# Turmite for Magento 2

Crypto payments for Magento Open Source, Adobe Commerce and Mage-OS through your own [Turmite](https://turmite.com) server.
Turmite is a free, self-hosted payment gateway for Bitcoin, Monero, Ethereum, USDT, USDC and other coins. The customer pays
on the invoice page of your server, and a signed message updates the order. This module holds no keys and no funds.

Docs: [Magento module](https://turmite.com/docs/magento/). The server: [turmitehq/turmite](https://github.com/turmitehq/turmite).

## Requirements

- Magento Open Source or Adobe Commerce 2.4.7 or later, or Mage-OS 1.0.2 or later, with the PHP version that it needs.
- A Turmite server, with an API key and the IPN secret of a project. The server must be able to reach your store over `https`.

## Install

```sh
composer require turmite/magento2-payment
bin/magento module:enable Turmite_CryptoPayment
bin/magento setup:upgrade
```

In production mode, also run `bin/magento setup:di:compile` and `bin/magento setup:static-content:deploy`.

## Settings

Open **Stores > Configuration > Sales > Payment Methods > Turmite (Crypto)**.

| Setting | Value |
|---|---|
| Enabled | Yes |
| Turmite URL | The site URL of your server, for example `https://pay.example.com`. It can have a path |
| API Key | The project API key (`tm_...`) |
| IPN Secret | The IPN secret of the same project |
| Title, Description | The texts at checkout |
| Status of a Paid Order | Processing by default |

Customers see the payment method when the URL, the key and the secret are set. Each store view can have its own values.
Magento encrypts the key and the secret.

## Order status

| Turmite status | Magento order |
|---|---|
| New order | Pending Payment |
| `waiting`, `confirming`, `confirmed` | A comment |
| `partially_paid` | On Hold |
| `finished` | An invoice is created, and the order gets the status from the settings. The customer gets the order email |
| `expired` | Canceled, if the order still waits for a payment |
| `refunded` | Closed with an offline credit memo. An order that was not fully paid is canceled |

A payment can come after the order was canceled. The module then opens the order again, reserves the stock and marks it paid.
When the price, the currency or the invoice of a payment does not agree with the order, the order goes on hold with a comment.

## Headless stores

- GraphQL: `placeOrder` returns `turmite_invoice_url`.
- REST: `POST /V1/guest-carts/:cartId/turmite-order` and `POST /V1/carts/mine/turmite-order` place the order and return
  `order_id`, `order_number` and `invoice_url`.

Send the customer to that URL.

## Test

Connect the store to a Turmite server in [demo mode](https://turmite.com/docs/quick-start/) and pay a test order there. The log
of the module is `var/log/turmite.log`.

## License

MIT
