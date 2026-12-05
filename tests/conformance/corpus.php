<?php

declare(strict_types=1);

// Writes valid and deliberately broken invoices, and the errors this library finds in them.
require __DIR__ . '/../../vendor/autoload.php';

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Model\Address;
use Adruvo\EInvoice\Model\AllowanceCharge as AC;
use Adruvo\EInvoice\Model\DocumentType as T;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Payment;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Model\VatCategory;
use Adruvo\EInvoice\Ubl\UblWriter;
use Adruvo\EInvoice\Validation\SlovakValidator;

function p(array $o = [])
{
    return new Party(...$o + ['name' => 'Firma', 'address' => new Address('Hlavná 1', 'Košice', '04001'), 'dic' => '2020000004', 'ico' => '12345678', 'icDph' => 'SK2020000004']);
}
function b()
{
    return EInvoice::make()->number('1')->issueDate('2027-01-15')->dueDate('2027-01-30')->supplier(p())->customer(p())->buyerReference('R')->bankTransfer('SK3112000000198742637541', '1')->defaultVat(Vat::rate(23))->addItem('Práca', 1, 500);
}
$at = new Address('Ring 1', 'Wien', '1010', 'AT');
$c = [
    'ok' => b(),
    'ok-discounts' => b()->addItem('Kniha', 3, '9.99', Vat::rate(5), allowances: [AC::discount('1.50')])->addAllowance(AC::discount(10, 'Z', Vat::rate(23)))->addAllowance(AC::surcharge(5, 'D', Vat::rate(23)))->prepaid(100)->rounding('0.02'),
    'ok-credit' => b()->type(T::CreditNote)->corrects('9'),
    'ok-reverse' => b()->addItem('S', 1, 1000, Vat::reverseCharge()),
    'ok-czk' => b()->currency('CZK', '4.60'),
    'ok-eu' => b()->customer(p(['address' => $at, 'icDph' => 'ATU12345678', 'ico' => null]))->addItem('S', 1, 10, Vat::intraCommunity())->delivery('2027-01-10', 'AT'),
    'ok-export' => b()->addItem('S', 1, 10, Vat::export()),
    'ok-exempt' => b()->addItem('S', 1, 10, Vat::exempt('§ 28')),
    'ok-zero' => b()->addItem('S', 1, 10, new Vat(VatCategory::Zero)),
    'ok-corrected' => b()->type(T::Corrected)->corrects('9'),
    'ok-prepayment' => b()->type(T::Prepayment),
    'ok-contact' => b()->supplier(p(['legalForm' => 's.r.o.', 'email' => 'a@b.sk', 'phone' => '123', 'contactName' => 'X'])),
    'ok-outside' => EInvoice::make()->number('1')->issueDate('2027-01-15')->dueDate('2027-01-30')->buyerReference('x')->supplier(p(['icDph' => null]))->customer(p(['icDph' => null]))->addItem('P', 1, 10, Vat::outsideScope()),
    'ok-return' => b()->addItem('Vratka', -1, 20),
    'ok-terms' => b()->paymentTerms('14 dní'),
    'ok-decimals' => b()->addItem('X', '1.333', '0.12345'),
    'ok-fields' => b()->field('ContractDocumentReference/ID', 'Z-12')->field('InvoicePeriod/StartDate', '2027-01-01')->field('InvoicePeriod/EndDate', '2027-01-31')
        ->field('ProjectReference/ID', 'P1')->field('DespatchDocumentReference/ID', 'DL1')->field('AccountingSupplierParty/Party/PartyName/Name', 'Značka')
        ->field('AdditionalDocumentReference/ID', 'web')->field('AdditionalDocumentReference/Attachment/ExternalReference/URI', 'https://example.com/a.pdf')
        ->addItem('Tričko', 2, 9, fields: ['Item/SellersItemIdentification/ID' => 'SKU-1', 'Item/StandardItemIdentification/ID' => '8590000000008',
            'Item/StandardItemIdentification/ID/@schemeID' => '0160', 'Item/AdditionalItemProperty/Name' => 'Farba', 'Item/AdditionalItemProperty/Value' => 'modrá',
            'Item/AdditionalItemProperty[2]/Name' => 'Veľkosť', 'Item/AdditionalItemProperty[2]/Value' => 'L',
            'Price/AllowanceCharge/ChargeIndicator' => 'false', 'Price/AllowanceCharge/Amount' => '1', 'Price/AllowanceCharge/BaseAmount' => '10']),
    'ok-debit' => b()->payment(new Payment(code: '59'))->field('PaymentMeans/PaymentMandate/ID', 'M1'),
    'ok-representative' => b()->supplier(p(['icDph' => null, 'address' => $at, 'icoScheme' => null]))->field('TaxRepresentativeParty/PartyName/Name', 'Zástupca')
        ->field('TaxRepresentativeParty/PostalAddress/Country/IdentificationCode', 'SK')->field('TaxRepresentativeParty/PartyTaxScheme/CompanyID', 'SK2020000004')
        ->field('TaxRepresentativeParty/PartyTaxScheme/TaxScheme/ID', 'VAT'),
    'ok-eu-period' => b()->customer(p(['address' => $at, 'icDph' => 'ATU12345678', 'ico' => null]))->addItem('S', 1, 10, Vat::intraCommunity())
        ->field('InvoicePeriod/StartDate', '2027-01-01')->field('Delivery/DeliveryLocation/Address/Country/IdentificationCode', 'AT'),
    'ok-debit-note' => b()->type(T::DebitNote),
    'ok-reason-codes' => b()->addItem('S', 1, 10, new Vat(VatCategory::ReverseCharge, 0, null, 'VATEX-EU-AE'))->addAllowance(new AC(false, 1, '', Vat::rate(23), '95')),
    'credit-nopay' => EInvoice::make()->type(T::CreditNote)->number('1')->issueDate('2027-01-15')->dueDate('2027-01-30')->supplier(p())->customer(p())->buyerReference('R')->addItem('P', 1, 5, Vat::rate(23)),
    'no-ref' => b()->buyerReference(''),
    'no-due' => EInvoice::make()->number('1')->issueDate('2027-01-15')->supplier(p())->customer(p())->buyerReference('R')->addItem('P', 1, 5, Vat::rate(23)),
    'no-supplier-vat' => b()->supplier(p(['icDph' => null])),
    'outside-with-vat' => EInvoice::make()->number('1')->issueDate('2027-01-15')->dueDate('2027-01-30')->buyerReference('x')->supplier(p())->customer(p())->addItem('P', 1, 10, Vat::outsideScope()),
    'outside-mixed' => b()->addItem('P', 1, 1, Vat::outsideScope()),
    'no-iban' => b()->payment(new Payment()),
    'reverse-no-customer' => b()->customer(p(['icDph' => null, 'ico' => null]))->addItem('S', 1, 1, Vat::reverseCharge()),
    'eu-missing' => b()->customer(p(['icDph' => null]))->addItem('S', 1, 1, Vat::intraCommunity()),
    'no-address' => b()->customer(p(['address' => new Address()])),
    'corrected-noref' => b()->type(T::Corrected),
    'corrected-foreign' => b()->type(T::Corrected)->corrects('9')->customer(p(['address' => $at, 'icDph' => 'ATU12345678', 'ico' => null])),
    'negative-price' => b()->addItem('X', 1, -5),
    'no-lines' => EInvoice::make()->number('1')->issueDate('2027-01-15')->dueDate('2027-01-30')->supplier(p())->customer(p())->buyerReference('R'),
    'exempt-noreason' => b()->addItem('X', 1, 1, Vat::exempt('')),
    's-zero' => b()->addItem('X', 1, 1, Vat::rate(0)),
    'e-five' => b()->addItem('X', 1, 1, new Vat(VatCategory::Exempt, 5, 'r')),
    'discount-noreason' => b()->addAllowance(AC::discount(1, '', Vat::rate(23))),
    'discount-novat' => b()->addAllowance(AC::discount(1, 'Z')),
    'line-discount-noreason' => b()->addItem('X', 1, 5, allowances: [AC::discount(1, '')]),
    'no-endpoint' => b()->customer(p(['dic' => null])),
    'supplier-noid' => b()->supplier(p(['ico' => null, 'icDph' => null])),
    'no-customer-name' => b()->customer(p(['name' => ''])),
    'bad-currency' => b()->currency('EUX', '1'),
    'eur-vat' => b()->currency('EUR', '115'),
    'bad-unit' => b()->addItem('X', 1, 1, unit: 'ks'),
    'bad-country' => b()->customer(p(['address' => new Address('a', 'b', 'c', 'XX')])),
    'bad-vat-prefix' => b()->supplier(p(['icDph' => '2020000004'])),
    'bad-payment-code' => b()->payment(new Payment('SK3112000000198742637541', code: '999')),
    'debit' => b()->payment(new Payment(code: '59')),
    'bad-scheme' => b()->customer(p(['dic' => null, 'endpoint' => 'x', 'endpointScheme' => '1234'])),
    'czk-novat' => b()->currency('CZK'),
    'zero-qty' => b()->addItem('X', 0, 5),
    'bad-ico-scheme' => b()->supplier(p(['icoScheme' => '9999'])),
    'czk-sign' => b()->currency('CZK', '-4'),
    'no-item-name' => b()->addItem('', 1, 1),
    'discount-negative' => b()->addAllowance(AC::discount(-1, 'Z', Vat::rate(23))),
];
chdir($argv[1]);
@mkdir('in');
$o = [];
foreach ($c as $k => $x) {
    $i = $x->build();
    $o[$k] = array_values(array_unique(array_map(fn($v) => $v->rule, (new SlovakValidator())->validate($i)->errors())));
    file_put_contents("in/$k.xml", (new UblWriter())->write($i));
}
file_put_contents('ours.json', json_encode($o));
echo count($o)," documents\n";
