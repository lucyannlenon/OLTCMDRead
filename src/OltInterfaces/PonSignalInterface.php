<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OltInterfaces;

use LLENON\OltInformation\Capabilities\OltFeatureResult;

interface PonSignalInterface
{
    /**
     * Optical level of every ONU of the PON in one read. The value of a supported result
     * is a list<PonOnuSignal>; ONUs without a reading (offline) are left out.
     */
    public function ponSignals(string $pon): OltFeatureResult;
}
