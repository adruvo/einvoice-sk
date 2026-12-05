<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

/**
 * Any other field of Peppol BIS Billing 3.0, under its official path: ContractDocumentReference/ID,
 * PaymentMeans[2]/PaymentID, Delivery/DeliveryLocation/ID/@schemeID.
 *
 * @see https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/tree/
 */
final class Fields
{
    /**
     * @param array<string, string> $fields
     *
     * @return array<string, string>
     *
     * @internal
     */
    public static function normalize(array $fields): array
    {
        $result = [];
        foreach ($fields as $path => $value) {
            $result[ltrim(str_replace('[1]', '', $path), '/')] = $value;
        }

        return $result;
    }
}
