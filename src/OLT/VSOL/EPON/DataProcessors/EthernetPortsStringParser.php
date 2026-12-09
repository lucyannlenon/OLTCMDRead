<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\VSOL\EPON\DataProcessors;

use LLENON\OltInformation\OLT\Dto\OnuEthernetPort;
use LLENON\OltInformation\OLT\Utils\Parse\StringParserInterface;

/**
 * Parses "show onu <id> ctc eth all linkstate". CTC does not expose the negotiated
 * speed; ONUs that do not answer CTC OAM reply "Msg:VarNoResource!" (no rows).
 */
final class EthernetPortsStringParser implements StringParserInterface
{
    /** @return list<OnuEthernetPort> */
    public function parse(string $input): array
    {
        preg_match_all('/^\s*(\d+)\s+(UP|DOWN)\s*$/mi', $input, $matches, PREG_SET_ORDER);

        return array_map(
            static fn (array $row): OnuEthernetPort => new OnuEthernetPort((int) $row[1], strtoupper($row[2]) === 'UP'),
            $matches
        );
    }
}
