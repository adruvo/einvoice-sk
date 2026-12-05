<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Ubl;

use Adruvo\EInvoice\Model\DocumentType;

/** @internal */
final class Ns
{
    public const INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    public const CREDIT_NOTE = 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2';
    public const SBDH = 'http://www.unece.org/cefact/namespaces/StandardBusinessDocumentHeader';
    public const CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    public const CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    public static function customization(DocumentType $type): string
    {
        return 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:' . self::process($type) . ':3.0';
    }

    public static function profile(DocumentType $type): string
    {
        return 'urn:fdc:peppol.eu:2017:poacc:' . self::process($type) . ':01:1.0';
    }

    public static function documentTypeId(DocumentType $type): string
    {
        $root = $type->isCreditNote() ? self::CREDIT_NOTE . '::CreditNote' : self::INVOICE . '::Invoice';

        return $root . '##' . self::customization($type) . '::2.1';
    }

    private static function process(DocumentType $type): string
    {
        return $type->isSelfBilled() ? 'selfbilling' : 'billing';
    }
}
