<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Fiberhome\Command\DataProcessors;

use LLENON\OltInformation\OLT\Dto\OnuEthernetPort;
use LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed;
use LLENON\OltInformation\OLT\Utils\Parse\StringParserInterface;

/**
 * Parses the LST-ONULANINFO table. The link is the OperStatus column (AdminStatus
 * only says the port is enabled) and the port number is the 1-based row order,
 * since every LAN port of the ONU is listed.
 */
final class EthernetPortsStringParser implements StringParserInterface
{
    /** @return list<OnuEthernetPort> */
    public function parse(string $input): array
    {
        $columns = null;
        $ports = [];

        foreach (preg_split('/\R/', $input) as $line) {
            $cells = array_map('trim', explode("\t", $line));
            if ($columns === null) {
                if (in_array('OperStatus', $cells, true)) {
                    $columns = array_flip($cells);
                }
                continue;
            }

            $oper = strtoupper($cells[$columns['OperStatus']] ?? '');
            if ($oper !== 'UP' && $oper !== 'DOWN') {
                continue;
            }

            $speed = isset($columns['SPEED']) ? EthernetSpeed::raw($cells[$columns['SPEED']] ?? null) : null;
            $duplex = isset($columns['DUPLEX']) ? EthernetSpeed::duplex($cells[$columns['DUPLEX']] ?? null) : null;
            $ports[] = new OnuEthernetPort(count($ports) + 1, $oper === 'UP', EthernetSpeed::toMbps($speed), null, $speed, $duplex);
        }

        return $ports;
    }
}
