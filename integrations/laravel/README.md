# EInvoiceSK for Laravel

Slovak e-invoices (eFaktúra 2027, Peppol) in Laravel. The main documentation is in [adruvo/einvoice-sk](https://github.com/adruvo/einvoice-sk).

```sh
composer require adruvo/einvoice-sk-laravel
```

The package is discovered automatically. To send invoices, set the access of your provider (digitálny poštár):

```env
EINVOICE_SAPI_URL=https://your-provider.example/sapi
EINVOICE_SAPI_CLIENT_ID=
EINVOICE_SAPI_CLIENT_SECRET=
```

```php
public function send(SapiClient $sapi): void
{
    $sapi->send($invoice->build());
}
```

Check a file: `php artisan einvoice:validate invoice.xml`

This repository is a read-only copy. Report issues and send pull requests in [adruvo/einvoice-sk](https://github.com/adruvo/einvoice-sk).
