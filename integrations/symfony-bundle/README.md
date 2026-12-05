# EInvoiceSK for Symfony

Slovak e-invoices (eFaktúra 2027, Peppol) in Symfony. The main documentation is in [adruvo/einvoice-sk](https://github.com/adruvo/einvoice-sk).

```sh
composer require adruvo/einvoice-sk-bundle
```

If Symfony Flex did not do it, add the bundle to `config/bundles.php`:

```php
Adruvo\EInvoice\Bundle\AdruvoEInvoiceBundle::class => ['all' => true],
```

To send invoices, set the access of your provider (digitálny poštár) in `config/packages/einvoice.yaml`:

```yaml
einvoice:
    sapi: {url: '%env(SAPI_URL)%', client_id: '%env(SAPI_ID)%', client_secret: '%env(SAPI_SECRET)%'}
```

Then inject `SapiClient`. Check a file: `php bin/console einvoice:validate invoice.xml`

This repository is a read-only copy. Report issues and send pull requests in [adruvo/einvoice-sk](https://github.com/adruvo/einvoice-sk).
