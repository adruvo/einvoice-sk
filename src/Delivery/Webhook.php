<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

/** Checks that a webhook really comes from eFaktúra.sk or ePošťák. Both sign the same content. */
final class Webhook
{
    /**
     * @param string $body      raw request body, before JSON decoding
     * @param string $signature header X-Webhook-Signature
     * @param string $timestamp header X-Webhook-Timestamp
     * @param int    $tolerance allowed age in seconds, protects against repeated old requests
     */
    public static function isValid(
        string $body,
        string $signature,
        string $timestamp,
        #[\SensitiveParameter]
        string $secret,
        int $tolerance = 300,
    ): bool {
        if ($secret === '' || preg_match('/^\d{1,12}$/D', $timestamp) !== 1 || abs(time() - (int) $timestamp) > $tolerance) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        preg_match_all('/(?:^|,)\s*(?:v1|sha256)=([0-9a-f]{64})(?=,|$)/D', $signature, $matches);
        foreach ($matches[1] as $received) { // More signatures come while a secret is being replaced.
            if (hash_equals($expected, $received)) {
                return true;
            }
        }

        return false;
    }
}
