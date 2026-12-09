<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Utils\Ethernet;

use LLENON\OltInformation\Capabilities\OltFeature;
use LLENON\OltInformation\Capabilities\OltFeatureResult;
use LLENON\OltInformation\OLT\Dto\OnuEthernetPort;

final class EthernetPortsResult
{
    public const UNAVAILABLE = 'ETHERNET_PORTS_UNAVAILABLE';

    /** @param list<OnuEthernetPort> $ports */
    public static function from(array $ports): OltFeatureResult
    {
        return $ports === []
            ? OltFeatureResult::unavailable(OltFeature::ETHERNET_STATE, self::UNAVAILABLE)
            : OltFeatureResult::supported(OltFeature::ETHERNET_STATE, $ports);
    }

    /** @return list<OnuEthernetPort> */
    public static function parse(string|bool $response, \LLENON\OltInformation\OLT\Utils\Parse\StringParserInterface $parser): array
    {
        return is_string($response) && trim($response) !== '' ? $parser->parse($response) : [];
    }
}
