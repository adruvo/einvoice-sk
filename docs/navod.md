# Návod: bežné situácie

Každá ukážka sa pri zmene balíčka automaticky spustí a skontroluje. Každá metóda vráti novú faktúru a pôvodnú nezmení, preto sa výsledok vždy ukladá do premennej. Všetky ukážky vychádzajú z tohto začiatku:

```php
use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Model\{Address, AllowanceCharge, Attachment, DocumentType, Party, Vat};

$dodavatel = new Party('Dodávateľ s.r.o.', new Address('Hlavná 1', 'Košice', '04001'),
    dic: '2020000004', ico: '12345678', icDph: 'SK2020000004');
$odberatel = new Party('Odberateľ a.s.', new Address('Dlhá 5', 'Žilina', '01001'),
    dic: '2020000015', ico: '87654321', icDph: 'SK2020000015');

$faktura = EInvoice::make()
    ->number('20270001')
    ->issueDate('2027-01-15')
    ->dueDate('2027-01-30')
    ->supplier($dodavatel)
    ->customer($odberatel)
    ->orderReference('OBJ-42')
    ->payment('SK31 1200 0000 1987 4263 7541', '20270001');
```

## Viac sadzieb DPH a zľava

```php
$faktura = $faktura
    ->addItem('Tvorba webu', 8, 50, Vat::rate(23), 'hod')
    ->addItem('Kniha', 2, '9.99', Vat::rate(5), 'ks')
    ->addAllowance(AllowanceCharge::discount(20, 'Vernostná zľava', Vat::rate(23)));
```

## Neplatiteľ DPH

Na faktúre nesmie byť žiadne IČ DPH, ani odberateľa.

```php
$faktura = $faktura
    ->supplier(new Party('Ján Novák', new Address('Hlavná 1', 'Košice', '04001'), dic: '2020000004', ico: '12345678'))
    ->customer(new Party('Odberateľ a.s.', new Address('Dlhá 5', 'Žilina', '01001'), dic: '2020000015', ico: '87654321'))
    ->addItem('Oprava bicykla', 1, 30, Vat::outsideScope());
```

## Prenesenie daňovej povinnosti

```php
$faktura = $faktura->addItem('Stavebné práce', 1, 1000, Vat::reverseCharge());
```

## Oslobodené od DPH

```php
$faktura = $faktura->addItem('Školenie', 1, 200, Vat::exempt('dodanie je oslobodené od dane'));
```

## Dodanie do iného štátu EÚ

Treba IČ DPH odberateľa, dátum a krajinu dodania. Zahraničná firma má namiesto DIČ vlastnú adresu v sieti Peppol.

```php
$faktura = $faktura
    ->customer(new Party('Kunde GmbH', new Address('Ring 1', 'Wien', '1010', 'AT'),
        icDph: 'ATU12345678', endpoint: 'ATU12345678', endpointScheme: '9914'))
    ->addItem('Stolička', 10, 45, Vat::intraCommunity(), 'ks')
    ->delivery('2027-01-10', 'AT');
```

## Faktúra v inej mene

Druhý údaj je celková DPH v eurách.

```php
$faktura = $faktura->currency('CZK', '4.60')->addItem('Servis', 1, 500, Vat::rate(23));
```

## Dobropis

Sumy sa píšu kladné.

```php
$faktura = $faktura
    ->type(DocumentType::CreditNote)
    ->corrects('20260099')
    ->addItem('Vrátený tovar', 1, 100, Vat::rate(23));
```

## Opravná faktúra

```php
$faktura = $faktura
    ->type(DocumentType::Corrected)
    ->corrects('20260099')
    ->addItem('Tvorba webu', -2, 50, Vat::rate(23), 'hod');
```

## Samofaktúra

Vystaví ju odberateľ za dodávateľa, napríklad mliekareň za farmára. `send()` ju pošle z účtu odberateľa dodávateľovi.

```php
$faktura = $faktura
    ->type(DocumentType::SelfBilled)
    ->note('vyhotovenie faktúry odberateľom') // vyžaduje zákon o DPH
    ->addItem('Mlieko', 1000, '0.45', Vat::rate(5), 'l');
```

## Odpočítaná záloha

```php
$faktura = $faktura->addItem('Tvorba webu', 1, 1000, Vat::rate(23))->prepaid(300);
```

## Príloha, zmluva a kód tovaru

Pole, ktoré nemá vlastnú metódu, zapíšete podľa [oficiálneho zoznamu](https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/tree/).

```php
$faktura = $faktura
    ->addItem('Tričko', 3, 12, Vat::rate(23), 'ks', fields: ['Item/SellersItemIdentification/ID' => 'SKU-1'])
    ->field('ContractDocumentReference/ID', 'Z-12')
    ->field('InvoicePeriod/StartDate', '2027-01-01')
    ->field('InvoicePeriod/EndDate', '2027-01-31')
    ->attach(Attachment::fromContent('vykaz.csv', "datum;hodiny\n2027-01-10;8\n", 'Výkaz práce'));
```

## Faktúra na tlač alebo PDF

`toHtml()` vytvorí čitateľnú stránku. Vytlačte ju z prehliadača alebo ju dajte knižnici na PDF, napríklad Dompdf. Prijatú faktúru zobrazí `(new HtmlWriter())->write($prijata->invoice)`.

```php
$faktura = $faktura->addItem('Tvorba webu', 1, 500, Vat::rate(23));
$html = $faktura->toHtml();
```

## Prijatá faktúra

```php
$faktura = $faktura->addItem('Tvorba webu', 1, 500, Vat::rate(23));
$xml = $faktura->toXml();

$prijata = EInvoice::fromXml($xml);
$prijata->invoice->supplier->name;       // Dodávateľ s.r.o.
$prijata->invoice->totals()->payable;    // 615.00
$prijata->differences;                   // prázdne, ak všetko sedí
```
