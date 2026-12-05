<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Model\{Address, Party, Vat};

$supplier = new Party('Dodávateľ s.r.o.', new Address('Hlavná 1', 'Košice', '04001'), dic: '2020000004', ico: '12345678', icDph: 'SK2020000004');
$customer = new Party('Odberateľ a.s.', new Address('Dlhá 5', 'Žilina', '01001'), dic: '2020000015', ico: '87654321', icDph: 'SK2020000015');

echo EInvoice::make()
    ->number('20270001')
    ->issueDate('2027-01-15')
    ->dueDate('2027-01-30')
    ->supplier($supplier)
    ->customer($customer)
    ->orderReference('OBJ-42')
    ->bankTransfer('SK3112000000198742637541', '20270001')
    ->addItem('Web development', 1, 500, Vat::rate(23))
    ->toXml();
