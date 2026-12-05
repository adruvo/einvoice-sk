<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

final class Party
{
    public const SCHEME_DIC = '0245';
    public const SCHEME_ICO = '0158';

    /**
     * @param string|null $dic            tax number, 10 digits; it is also the Peppol address
     * @param string|null $ico            company registration number
     * @param string|null $icDph          VAT number including the country prefix
     * @param string|null $legalForm      legal form and register entry (BT-33), supplier only
     * @param string|null $endpoint       Peppol address of a party without a Slovak DIČ
     * @param string|null $endpointScheme scheme of $endpoint, for example 0088
     * @param string|null $icoScheme      ISO 6523 scheme of $ico
     */
    public function __construct(
        public readonly string $name,
        public readonly Address $address = new Address(),
        public readonly ?string $dic = null,
        public readonly ?string $ico = null,
        public readonly ?string $icDph = null,
        public readonly ?string $legalForm = null,
        public readonly ?string $contactName = null,
        public readonly ?string $phone = null,
        public readonly ?string $email = null,
        public readonly ?string $endpoint = null,
        public readonly ?string $endpointScheme = null,
        public readonly ?string $icoScheme = null,
    ) {
    }

    public function endpointId(): ?string
    {
        return $this->endpoint ?? $this->dic;
    }

    public function endpointScheme(): ?string
    {
        return $this->endpoint !== null ? $this->endpointScheme : ($this->dic !== null ? self::SCHEME_DIC : null);
    }

    /** Participant identifier as used by Peppol, for example 0245:2020123456. */
    public function participantId(): ?string
    {
        return $this->endpointId() === null ? null : $this->endpointScheme() . ':' . $this->endpointId();
    }
}
