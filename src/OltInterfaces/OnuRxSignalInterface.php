<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OltInterfaces;

use LLENON\OltInformation\OLT\Dto\OnuIdentity;

/** For OLTs without a per-PON read: the ONU Rx with a single command, for a paced background collection. */
interface OnuRxSignalInterface
{
    /** ONU Rx in dBm, or null when the OLT has no reading (offline, LOS, 0.00 dBm, error). */
    public function onuRxDbm(OnuIdentity $onu): ?float;
}
