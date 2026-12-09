<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Utils\DeviceType;

use LLENON\OltInformation\OLT\Dto\OnuDeviceType;

/** Reads the "key : value" capability outputs of ZTE, VSOL and CDATA. */
final class DeviceTypeParser
{
    public static function capability(string|bool $response, ?string $model = null): OnuDeviceType
    {
        if (!is_string($response)) {
            return new OnuDeviceType(null, null, $model);
        }

        $declared = preg_match('/^\s*(?:ONU\s+)?Type\s*:\s*([A-Za-z]+)/mi', $response, $m) === 1 ? $m[1] : null;
        $wifi = preg_match('/^\s*(?:WIFI UNI number|Number of wifi ports)\s*:\s*(\d+)/mi', $response, $m) === 1 ? (int) $m[1] : null;

        return new OnuDeviceType($declared, $wifi, $model);
    }

    public static function value(string|bool $response, string $key): ?string
    {
        if (!is_string($response) || preg_match('/^\s*' . preg_quote($key, '/') . '\s*:\s*(\S[^\r\n]*?)\s*$/mi', $response, $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    /** Column of the first data row of a TL1 tab-separated listing. */
    public static function tl1Column(string|bool $response, string $column): ?string
    {
        if (!is_string($response)) {
            return null;
        }

        $header = null;
        foreach (preg_split('/\R/', $response) as $line) {
            $cells = explode("\t", trim($line));
            if ($header === null) {
                $header = in_array($column, $cells, true) ? $cells : null;
                continue;
            }

            $value = $cells[array_search($column, $header, true)] ?? null;
            return $value === null || $value === '' || $value === '--' ? null : $value;
        }

        return null;
    }
}
