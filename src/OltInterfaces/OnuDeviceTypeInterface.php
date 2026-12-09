<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OltInterfaces;

use LLENON\OltInformation\OLT\Dto\OnuDeviceType;
use LLENON\OltInformation\OLT\Dto\OnuIdentity;

interface OnuDeviceTypeInterface
{
    /** Role of the ONU as the OLT reports it; never fails on an unknown answer. */
    public function deviceType(OnuIdentity $onu): OnuDeviceType;
}
