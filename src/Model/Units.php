<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

/** Common Slovak unit names and their UN/ECE codes. */
final class Units
{
    private const CODES = [
        'ks' => 'H87', 'kus' => 'H87', 'sada' => 'SET', 'pár' => 'PR', 'paušál' => 'LS',
        'min' => 'MIN', 'h' => 'HUR', 'hod' => 'HUR', 'deň' => 'DAY', 'týždeň' => 'WEE', 'mes' => 'MON', 'mesiac' => 'MON', 'rok' => 'ANN',
        'g' => 'GRM', 'kg' => 'KGM', 't' => 'TNE',
        'mm' => 'MMT', 'cm' => 'CMT', 'm' => 'MTR', 'bm' => 'MTR', 'km' => 'KMT', 'm2' => 'MTK', 'm²' => 'MTK', 'm3' => 'MTQ', 'm³' => 'MTQ',
        'ml' => 'MLT', 'l' => 'LTR', 'kwh' => 'KWH', 'mwh' => 'MWH',
    ];

    /** Returns the code for a Slovak name; anything else is returned unchanged. */
    public static function code(string $unit): string
    {
        $name = strtolower(rtrim(trim($unit), '.'));

        return self::CODES[$name] ?? $unit;
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        return self::CODES;
    }
}
