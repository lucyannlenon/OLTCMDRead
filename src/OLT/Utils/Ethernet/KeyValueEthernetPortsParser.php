<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Utils\Ethernet;

use LLENON\OltInformation\OLT\Dto\OnuEthernetPort;
use LLENON\OltInformation\OLT\Utils\Parse\StringParserInterface;

/**
 * Parses "Key: value" blocks that start at "Interface: eth_0/N" (ZTE and VSOL GPON).
 * The link comes from "Operate status" (enable/disable) or, on older VSOL GPON
 * firmwares, "Link status" (up/down).
 */
final class KeyValueEthernetPortsParser implements StringParserInterface
{
    /** @return list<OnuEthernetPort> */
    public function parse(string $input): array
    {
        $blocks = [];
        $current = null;

        foreach (preg_split('/\R/', $input) as $line) {
            if (preg_match('/^\s*([A-Za-z][A-Za-z ]*?)\s*:\s*(.*?)\s*$/', $line, $matches) !== 1) {
                continue;
            }

            $key = strtolower($matches[1]);
            if ($key === 'interface') {
                if ($current !== null) {
                    $blocks[] = $current;
                }
                $current = ['interface' => $matches[2]];
                continue;
            }

            if ($current !== null) {
                $current[$key] = $matches[2];
            }
        }

        if ($current !== null) {
            $blocks[] = $current;
        }

        $ports = [];
        foreach ($blocks as $index => $block) {
            $label = $block['interface'];
            $number = preg_match('/(\d+)\s*$/', $label, $matches) === 1 ? (int) $matches[1] : $index + 1;
            $speedRaw = EthernetSpeed::raw($block['speed status'] ?? null);
            $ports[] = new OnuEthernetPort(
                $number,
                $this->linkUp($block),
                EthernetSpeed::toMbps($speedRaw),
                $label,
                $speedRaw,
                EthernetSpeed::duplex($speedRaw)
            );
        }

        return $ports;
    }

    /** @param array<string, string> $block */
    private function linkUp(array $block): ?bool
    {
        $state = strtolower($block['operate status'] ?? $block['link status'] ?? '');

        return match ($state) {
            'enable', 'up' => true,
            'disable', 'down' => false,
            default => null,
        };
    }
}
