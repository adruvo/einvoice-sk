<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

/** What the customer says about an invoice, as defined by Peppol BIS Invoice Response 3. */
enum InvoiceStatus: string
{
    case Acknowledged = 'AB';
    case InProcess = 'IP';
    case UnderQuery = 'UQ';
    case ConditionallyAccepted = 'CA';
    case Rejected = 'RE';
    case Accepted = 'AP';
    case Paid = 'PD';
}
