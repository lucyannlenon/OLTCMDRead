<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OltInterfaces;

use LLENON\OltInformation\Capabilities\OltFeatureResult;
use LLENON\OltInformation\OLT\Dto\OnuIdentity;

interface OnuEthernetPortsInterface
{
    /**
     * Every Ethernet port of the ONU in one read. The value of a supported result
     * is a non-empty list<OnuEthernetPort>; no port reported means unavailable.
     */
    public function ethernetPorts(OnuIdentity $onu): OltFeatureResult;
}
