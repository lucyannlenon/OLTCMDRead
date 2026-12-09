<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Utils\Ethernet;

/**
 * Normalizes vendor negotiated-speed texts ("full-1000", "1 Gbit/s Full-Duplex",
 * "Auto-1000M", "100M/Full") to Mbps. Configuration-only texts ("auto",
 * "Auto-negotiation", "unknown", "--") carry no negotiated speed.
 */
final class EthernetSpeed
{
    public static function toMbps(?string $text): ?int
    {
        if ($text === null || preg_match('/(\d+(?:\.\d+)?)\s*(G|M)?/i', $text, $matches) !== 1) {
            return null;
        }

        $value = (float) $matches[1];
        $mbps = (int) round(strtoupper($matches[2] ?? '') === 'G' ? $value * 1000 : $value);

        return $mbps > 0 ? $mbps : null;
    }

    /** "full"/"half" from a negotiated text ("full-1000", "Half-Duplex", "100M/Full", "Auto-Full"). */
    public static function duplex(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        if (preg_match('/half/i', $text) === 1) {
            return 'half';
        }

        return preg_match('/full/i', $text) === 1 ? 'full' : null;
    }

    public static function raw(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    /** Last numeric segment of a PON address ("0/3" → 3, "3" → 3). */
    public static function ponNumber(string $pon): int
    {
        return preg_match('/(\d+)\s*$/', trim($pon), $matches) === 1 ? (int) $matches[1] : 0;
    }
}
