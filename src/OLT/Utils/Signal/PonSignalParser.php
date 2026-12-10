<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Utils\Signal;

use LLENON\OltInformation\Capabilities\OltFeature;
use LLENON\OltInformation\Capabilities\OltFeatureResult;
use LLENON\OltInformation\OLT\Dto\PonOnuSignal;

/**
 * Parses the per-PON optical commands. Each method returns the readings keyed by ONU id,
 * or null when the output is not the expected table (an error or an unknown command).
 */
final class PonSignalParser
{
    private const MIN_DBM = -60.0;
    private const MAX_DBM = 10.0;

    /** ZTE `show pon power onu-rx|olt-rx gpon_olt-<pon>`. @return array<string, float>|null */
    public static function zte(string|bool $text): ?array
    {
        $text = self::clean($text);
        if (!is_string($text) || !preg_match('/Rx power/i', $text)) {
            return null;
        }
        preg_match_all('/gpon_onu-[\d\/]+:(\d+)\s+(-?\d+(?:\.\d+)?)\s*\(dbm\)/i', $text, $rows, PREG_SET_ORDER);

        return self::keep($rows);
    }

    /** CDATA `show ont optical-info <port> all`: the Rx column is the 3rd value after the MAC. @return array<string, float>|null */
    public static function cdata(string|bool $text): ?array
    {
        $text = self::clean($text);
        if (!is_string($text) || !preg_match('/Rx optical/i', $text)) {
            return null;
        }
        preg_match_all('/^\s*\d+\/\d+\s+\d+\s+(\d+)\s+\S+\s+-?\d+(?:\.\d+)?\s+-?\d+(?:\.\d+)?\s+(-?\d+(?:\.\d+)?)/m', $text, $rows, PREG_SET_ORDER);

        return self::keep($rows);
    }

    /** VSOL EPON `show onu opm-diag pon <n>`: the Rx column is the last one. @return array<string, float>|null */
    public static function vsolEpon(string|bool $text): ?array
    {
        $text = self::clean($text);
        if (!is_string($text) || !preg_match('/RX Power/i', $text)) {
            return null;
        }
        preg_match_all('/^\s*EPON[\d\/]+:(\d+)(?:\s+-?\d+(?:\.\d+)?){4}\s+(-?\d+(?:\.\d+)?)\s*$/m', $text, $rows, PREG_SET_ORDER);

        return self::keep($rows);
    }

    /**
     * VSOL GPON `show onu 1-128 optical_info`: one block per ONU. Firmwares that print the
     * blocks without "ONU ID" make the readings unattributable: an empty array is returned
     * only when there are no blocks at all. @return array<string, float>|null
     */
    public static function vsolGpon(string|bool $text): ?array
    {
        $text = self::clean($text);
        if (!is_string($text) || !preg_match('/Rx optical level/i', $text)) {
            return null;
        }
        if (!preg_match('/^\s*ONU ID\s*:/mi', $text)) {
            return null;
        }
        $rows = [];
        foreach (preg_split('/^\s*(?=ONU ID\s*:)/mi', $text) ?: [] as $block) {
            if (preg_match('/ONU ID\s*:\s*(\d+)/i', $block, $id) && preg_match('/Rx optical level[^:]*:\s*(-?\d+(?:\.\d+)?)/i', $block, $rx)) {
                $rows[] = [0, $id[1], $rx[1]];
            }
        }

        return self::keep($rows);
    }

    /**
     * @param array<string, float>|null $onuRx
     * @param array<string, float>|null $oltRx
     */
    public static function result(?array $onuRx, ?array $oltRx = null, string $unavailable = 'PON_SIGNAL_UNAVAILABLE'): OltFeatureResult
    {
        if ($onuRx === null) {
            return OltFeatureResult::unavailable(OltFeature::OPTICAL_SIGNAL, $unavailable);
        }
        $signals = [];
        foreach ($onuRx as $onuId => $rx) {
            $signals[] = new PonOnuSignal((string) $onuId, $rx, $oltRx[$onuId] ?? null);
        }

        return OltFeatureResult::supported(OltFeature::OPTICAL_SIGNAL, $signals);
    }

    /** Pager artefacts (NUL bytes, carriage returns) break lines apart; they carry no data. */
    private static function clean(string|bool $text): string|bool
    {
        return is_string($text) ? str_replace(["\0", "\r"], '', $text) : $text;
    }

    /** @param array<array{0:mixed,1:string,2:string}> $rows @return array<string, float> */
    private static function keep(array $rows): array
    {
        $readings = [];
        foreach ($rows as $row) {
            $value = (float) $row[2];
            if ($value >= self::MIN_DBM && $value <= self::MAX_DBM) {
                $readings[(string) (int) $row[1]] = $value;
            }
        }

        return $readings;
    }
}
