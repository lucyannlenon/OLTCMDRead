<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Dto;

/** Optical level of one ONU read together with the rest of its PON, in dBm. */
final readonly class PonOnuSignal
{
    public function __construct(
        public string $onuId,
        public float $onuRxDbm,
        public ?float $oltRxDbm = null,
    ) {
    }

    /** @return array{onuId:string,onuRxDbm:float,oltRxDbm:?float} */
    public function toArray(): array
    {
        return ['onuId' => $this->onuId, 'onuRxDbm' => $this->onuRxDbm, 'oltRxDbm' => $this->oltRxDbm];
    }
}
