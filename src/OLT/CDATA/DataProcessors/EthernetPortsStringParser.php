<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\CDATA\DataProcessors;

use LLENON\OltInformation\OLT\Dto\OnuEthernetPort;
use LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed;
use LLENON\OltInformation\OLT\Utils\Parse\StringParserInterface;

/**
 * Parses "show ont port state <port> <onu> eth all". The Link column is on/off;
 * the Speed-Duplex column is missing on V1.6.0_210601 and "--" when unknown.
 */
final class EthernetPortsStringParser implements StringParserInterface
{
    /** @return list<OnuEthernetPort> */
    public function parse(string $input): array
    {
        $ports = [];
        foreach (preg_split('/\R/', $input) as $line) {
            $cells = preg_split('/\s+/', trim($line));
            if (count($cells) < 4 || !ctype_digit($cells[0]) || strtolower($cells[1]) !== 'eth') {
                continue;
            }

            $link = strtolower($cells[3]);
            $speed = EthernetSpeed::raw($cells[7] ?? null);
            $speed = $speed === '--' ? null : $speed;
            $ports[] = new OnuEthernetPort(
                (int) $cells[0],
                $link === 'on' ? true : ($link === 'off' ? false : null),
                EthernetSpeed::toMbps($speed),
                null,
                $speed,
                EthernetSpeed::duplex($speed)
            );
        }

        return $ports;
    }
}
