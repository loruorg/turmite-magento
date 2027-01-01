# turmite/magento2-payment

Magento 2 module `Turmite_CryptoPayment`: a hosted-redirect payment method for a Turmite server
(https://github.com/turmitehq/turmite). It uses the Composer package `turmite/sdk` for the API and the webhook signature.

- `Gateway/CreateInvoiceCommand.php` creates the invoice while Magento places the order.
- `Controller/Ipn/Index.php` receives the IPN, `Model/OrderUpdater.php` applies it under a row lock.
- `Model/Order/Reopen.php` opens a canceled order for a late payment.
- An order has one invoice: Magento places a new order for each attempt.
- `version` in `composer.json` is there because the Adobe Commerce Marketplace needs it. It must be equal to the tag.

## Test

- Coding standard (the Marketplace refuses severity 10): `phpcs --standard=Magento2 --extensions=php,phtml,graphqls,html --ignore=dev .`
- Unit tests, in a shop: `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist vendor/turmite/magento2-payment/Test/Unit`
- End to end: `dev/shop.sh up 4.2.0` starts a Mage-OS shop in Docker, then `node dev/e2e.mjs` places and pays orders against a
  Turmite server in demo mode. Run it for one Mage-OS version of each Magento line: 1.0.6 (2.4.7), 2.3.0 (2.4.8), 4.2.0 (2.4.9).

## Release

1. Set `version` in `composer.json`. Commit and push to `main`, and wait for CI.
2. `git tag v1.2.3 && git push origin v1.2.3`. CI attaches the zip for the Marketplace to the GitHub release, and Packagist
   reads the tag.
