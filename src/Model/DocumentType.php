<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

enum DocumentType: string
{
    case Invoice = '380';
    case CreditNote = '381';
    /** Only between two Slovak parties. */
    case Corrected = '384';
    case Prepayment = '386';
}
