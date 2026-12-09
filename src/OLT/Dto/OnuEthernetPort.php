<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Dto;

/**
 * One customer-facing Ethernet port of an ONU as reported by the OLT.
 * linkUp/speedMbps are null when the vendor does not expose them.
 */
final readonly class OnuEthernetPort
{
    public function __construct(
        public int $port,
        public ?bool $linkUp,
        public ?int $speedMbps = null,
        public ?string $label = null,
        public ?string $speedRaw = null,
    ) {
        if ($port < 1) {
            throw new \InvalidArgumentException('ONU Ethernet port number must be positive.');
        }

        if ($speedMbps !== null && $speedMbps <= 0) {
            throw new \InvalidArgumentException('ONU Ethernet speed must be positive.');
        }
    }

    /** @return array{port:int,label:?string,linkUp:?bool,speedMbps:?int,speedRaw:?string} */
    public function toArray(): array
    {
        return [
            'port' => $this->port,
            'label' => $this->label,
            'linkUp' => $this->linkUp,
            'speedMbps' => $this->speedMbps,
            'speedRaw' => $this->speedRaw,
        ];
    }
}
