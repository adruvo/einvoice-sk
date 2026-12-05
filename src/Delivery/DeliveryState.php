<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

enum DeliveryState
{
    case Pending;
    /** The provider of the recipient took the document. It does not mean that the buyer accepted the invoice. */
    case Delivered;
    case Failed;
}
