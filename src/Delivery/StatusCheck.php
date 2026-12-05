<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

use Adruvo\EInvoice\Sapi\SapiException;

/** SAPI-SK does not define the delivery status, so every provider needs its own implementation. */
interface StatusCheck
{
    /**
     * @param string $documentId the value returned by SapiClient::send()
     *
     * @throws SapiException
     */
    public function check(string $documentId): DeliveryStatus;
}
