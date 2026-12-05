<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

/** Codes allowed by Peppol BIS Billing 3.0 and Peppol BIS Self-Billing 3.0 (subsets of UNCL1001). */
enum DocumentType: string
{
    case Invoice = '380';
    case CreditNote = '381';
    /** Only between two Slovak parties. */
    case Corrected = '384';
    case Prepayment = '386';

    case PaymentRequest = '71';
    case DebitNoteGoods = '80';
    case MeteredServices = '82';
    case DebitNoteFinancial = '84';
    case TaxNotification = '102';
    case FinalPaymentRequest = '218';
    case CompletedUnitsPaymentRequest = '219';
    case Partial = '326';
    case WithPackingList = '331';
    case CommissionNote = '382';
    case DebitNote = '383';
    case TaxInvoice = '388';
    case Factored = '393';
    case Consignment = '395';
    case ForwarderDiscrepancyReport = '553';
    case Insurer = '575';
    case Forwarder = '623';
    case Freight = '780';
    case ClaimNotification = '817';
    case Consular = '870';
    case PartialConstruction = '875';
    case PartialFinalConstruction = '876';
    case FinalConstruction = '877';

    case CreditNoteGoods = '81';
    case CreditNoteFinancial = '83';
    case FactoredCreditNote = '396';
    case ForwarderCreditNote = '532';

    /** The customer issues the document and sends it to the supplier. */
    case SelfBilled = '389';
    case SelfBilledDebitNote = '527';
    case SelfBilledCreditNote = '261';

    public function isCreditNote(): bool
    {
        return in_array($this, [
            self::CreditNote,
            self::CreditNoteGoods,
            self::CreditNoteFinancial,
            self::FactoredCreditNote,
            self::ForwarderCreditNote,
            self::SelfBilledCreditNote,
        ], true);
    }

    public function isSelfBilled(): bool
    {
        return in_array($this, [self::SelfBilled, self::SelfBilledDebitNote, self::SelfBilledCreditNote], true);
    }
}
