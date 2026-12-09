<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Dto;

/**
 * What the OLT reports about the role of an ONU: the type it declares, how many Wi-Fi
 * interfaces it has and its model. Any of them may be unknown.
 */
final readonly class OnuDeviceType
{
    public const SFU = 'SFU';
    public const HGU = 'HGU';

    public ?string $declaredType;

    public function __construct(?string $declaredType, public ?int $wifiPorts, public ?string $model)
    {
        $declared = $declaredType === null ? null : strtoupper(trim($declaredType));
        $this->declaredType = in_array($declared, [self::SFU, self::HGU], true) ? $declared : null;
    }

    public static function unknown(): self
    {
        return new self(null, null, null);
    }

    /**
     * HGU when the ONU declares itself HGU or has any Wi-Fi interface: routers such as the
     * ZTE F670L declare SFU while exposing Wi-Fi. Null when the OLT reports neither.
     */
    public function type(): ?string
    {
        if ($this->declaredType === self::HGU || ($this->wifiPorts ?? 0) > 0) {
            return self::HGU;
        }

        return $this->declaredType;
    }

    /** @return array{type:?string,model:?string,declaredType:?string,wifiPorts:?int} */
    public function toArray(): array
    {
        return [
            'type' => $this->type(),
            'model' => $this->model,
            'declaredType' => $this->declaredType,
            'wifiPorts' => $this->wifiPorts,
        ];
    }
}
