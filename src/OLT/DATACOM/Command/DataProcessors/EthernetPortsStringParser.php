<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\DATACOM\Command\DataProcessors;

use LLENON\OltInformation\OLT\Dto\OnuEthernetPort;
use LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed;
use LLENON\OltInformation\OLT\Utils\Parse\StringParserInterface;

/**
 * Parses "show interface gpon <pon> onu <id> ethernet", keeping ports without link
 * ("Physical link is down", empty "Status Negotiation").
 */
final class EthernetPortsStringParser implements StringParserInterface
{
    /** @return list<OnuEthernetPort> */
    public function parse(string $input): array
    {
        $ports = [];
        $current = null;

        foreach (preg_split('/\R/', $input) as $line) {
            if (preg_match('/Physical interface\s*:\s*(ethernet\s+(\d+))\s*,[^,]*,\s*Physical link is (up|down)/i', $line, $matches) === 1) {
                if ($current !== null) {
                    $ports[] = $current;
                }
                $current = ['label' => trim($matches[1]), 'port' => (int) $matches[2], 'linkUp' => strtolower($matches[3]) === 'up', 'speed' => null];
                continue;
            }

            if ($current !== null && preg_match('/Status Negotiation\s*:\s*(.*)$/i', $line, $matches) === 1) {
                $current['speed'] = EthernetSpeed::raw($matches[1]);
            }
        }

        if ($current !== null) {
            $ports[] = $current;
        }

        return array_map(
            static fn (array $port): OnuEthernetPort => new OnuEthernetPort(
                $port['port'],
                $port['linkUp'],
                EthernetSpeed::toMbps($port['speed']),
                $port['label'],
                $port['speed'],
                EthernetSpeed::duplex($port['speed'])
            ),
            $ports
        );
    }
}
