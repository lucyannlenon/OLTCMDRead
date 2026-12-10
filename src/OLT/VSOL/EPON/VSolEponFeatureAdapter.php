<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\VSOL\EPON;

use LLENON\OltInformation\OLT\Utils\DeviceType\DeviceTypeParser;
use LLENON\OltInformation\OLT\Dto\OnuDeviceType;
use LLENON\OltInformation\OltInterfaces\OnuDeviceTypeInterface;
use LLENON\OltInformation\OltInterfaces\PonSignalInterface;
use LLENON\OltInformation\OLT\Utils\Signal\PonSignalParser;
use LLENON\OltInformation\Capabilities\OltFeature;
use LLENON\OltInformation\Capabilities\OltFeatureResult;
use LLENON\OltInformation\OLT\Dto\MacLocation;
use LLENON\OltInformation\OLT\Dto\Onu;
use LLENON\OltInformation\OLT\Dto\OnuEthernetStatus;
use LLENON\OltInformation\OLT\Dto\OnuIdentity;
use LLENON\OltInformation\OLT\Dto\OnuOperationalStatus;
use LLENON\OltInformation\OLT\Dto\OnuOpticalMetrics;
use LLENON\OltInformation\OLT\Utils\Discovery\OnuRouterMacDiscovery;
use LLENON\OltInformation\OLT\Utils\Feature\AbstractOltFeatureProvider;
use LLENON\OltInformation\OLT\VSOL\EPON\Command\EthernetStatusCommand;
use LLENON\OltInformation\OLT\VSOL\EPON\Command\ListOnuCommand;
use LLENON\OltInformation\OLT\VSOL\EPON\Command\ListOnuMacAddressCommand;
use LLENON\OltInformation\OLT\VSOL\EPON\Command\LocateMacAddressCommand;
use LLENON\OltInformation\OLT\VSOL\EPON\Command\OnuStatusCommand;
use LLENON\OltInformation\OLT\VSOL\EPON\Command\OpticalInfoCommand;
use LLENON\OltInformation\OLT\VSOL\EPON\Connection\VSolEponConnectionInterface;
use LLENON\OltInformation\OltInterfaces\OnuDiagnosticsInterface;
use LLENON\OltInformation\OltInterfaces\OnuInventoryInterface;
use LLENON\OltInformation\OltInterfaces\OnuMacDiscoveryInterface;
use LLENON\OltInformation\OltInterfaces\OnuEthernetPortsInterface;
use LLENON\OltInformation\OLT\Utils\Ethernet\EthernetPortsResult;
use LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed;
use LLENON\OltInformation\OLT\VSOL\EPON\DataProcessors\EthernetPortsStringParser;

final readonly class VSolEponFeatureAdapter extends AbstractOltFeatureProvider implements
    OnuInventoryInterface,
    OnuDiagnosticsInterface,
    OnuMacDiscoveryInterface,
    OnuEthernetPortsInterface,
    OnuDeviceTypeInterface,
    PonSignalInterface
{
    public function __construct(
        private VSolEponConnectionInterface $connection
    ) {
        parent::__construct([
            OltFeature::ONU_LIST,
            OltFeature::ONU_LOOKUP,
            OltFeature::ONU_STATUS,
            OltFeature::OPTICAL_SIGNAL,
            OltFeature::TEMPERATURE,
            OltFeature::DISTANCE,
            OltFeature::UPTIME,
            OltFeature::ETHERNET_STATE,
            OltFeature::LEARNED_MACS,
            OltFeature::REVERSE_MAC_LOOKUP,
            OltFeature::ROUTER_MAC_DISCOVERY,
        ]);
    }

    public function listOnus(): OltFeatureResult
    {
        return OltFeatureResult::supported(
            OltFeature::ONU_LIST,
            array_map($this->mapOnu(...), (new ListOnuCommand($this->connection))->execute())
        );
    }

    public function findOnu(string $registrationId): OltFeatureResult
    {
        $status = (new OnuStatusCommand($this->connection))->execute($registrationId);
        return $status === null
            ? OltFeatureResult::unavailable(OltFeature::ONU_LOOKUP, 'ONU_NOT_FOUND')
            : OltFeatureResult::supported(
                OltFeature::ONU_LOOKUP,
                new OnuIdentity(
                    'VSOL',
                    $status->pon,
                    (string) $status->onuId,
                    $status->macAddress,
                    $status->status
                )
            );
    }

    public function listUnauthorizedOnus(): OltFeatureResult
    {
        return $this->unsupported(OltFeature::UNAUTHORIZED_ONUS);
    }

    public function status(OnuIdentity $onu): OltFeatureResult
    {
        $status = (new OnuStatusCommand($this->connection))->execute($onu->registrationId);
        return $status === null
            ? OltFeatureResult::unavailable(OltFeature::ONU_STATUS, 'STATUS_UNAVAILABLE')
            : OltFeatureResult::supported(
                OltFeature::ONU_STATUS,
                new OnuOperationalStatus(
                    $status->status,
                    $this->integer($status->distance),
                    $this->duration($status->aliveTime)
                )
            );
    }

    public function opticalMetrics(OnuIdentity $onu): OltFeatureResult
    {
        $info = (new OpticalInfoCommand($this->connection))->execute((int) $onu->pon, (int) $onu->onuId);
        return $info === null
            ? OltFeatureResult::unavailable(OltFeature::OPTICAL_SIGNAL, 'OPTICAL_UNAVAILABLE')
            : OltFeatureResult::supported(
                OltFeature::OPTICAL_SIGNAL,
                new OnuOpticalMetrics(
                    $this->number($info->rxOpticalLevel),
                    $this->number($info->txOpticalLevel),
                    $this->number($info->temperature),
                    $this->number($info->voltage),
                    $this->number($info->laserBiasCurrent)
                )
            );
    }

    public function ethernetStatus(OnuIdentity $onu, int $port = 1): OltFeatureResult
    {
        $status = (new EthernetStatusCommand($this->connection))
            ->execute((int) $onu->pon, (int) $onu->onuId, $port);
        return $status === null
            ? OltFeatureResult::unavailable(OltFeature::ETHERNET_STATE, 'ETHERNET_UNAVAILABLE')
            : OltFeatureResult::supported(
                OltFeature::ETHERNET_STATE,
                new OnuEthernetStatus(
                    $status->status,
                    $this->integer($status->speed),
                    $status->speedConfig,
                    $status->loopStatus
                )
            );
    }

    public function ponSignals(string $pon): OltFeatureResult
    {
        return PonSignalParser::result(PonSignalParser::vsolEpon(
            $this->connection->exec('show onu opm-diag pon ' . EthernetSpeed::ponNumber($pon))
        ));
    }

    public function deviceType(OnuIdentity $onu): OnuDeviceType
    {
        return DeviceTypeParser::capability(
            $this->connection->execInPon(EthernetSpeed::ponNumber($onu->pon), "show onu {$onu->onuId} ctc cap_2")
        );
    }

    public function ethernetPorts(OnuIdentity $onu): OltFeatureResult
    {
        $response = $this->connection->execInPon(
            EthernetSpeed::ponNumber($onu->pon),
            "show onu {$onu->onuId} ctc eth all linkstate"
        );

        return EthernetPortsResult::from(EthernetPortsResult::parse($response, new EthernetPortsStringParser()));
    }

    public function vlan(OnuIdentity $onu): OltFeatureResult
    {
        return $this->unsupported(OltFeature::VLAN);
    }

    public function learnedMacs(OnuIdentity $onu): OltFeatureResult
    {
        return OltFeatureResult::supported(
            OltFeature::LEARNED_MACS,
            (new ListOnuMacAddressCommand($this->connection))
                ->execute((int) $onu->pon, (int) $onu->onuId)
        );
    }

    public function locateMac(string $macAddress): OltFeatureResult
    {
        $entry = (new LocateMacAddressCommand($this->connection))->execute($macAddress);
        return $entry === null
            ? OltFeatureResult::unavailable(OltFeature::REVERSE_MAC_LOOKUP, 'MAC_NOT_FOUND')
            : OltFeatureResult::supported(
                OltFeature::REVERSE_MAC_LOOKUP,
                new MacLocation(
                    $entry->macAddress,
                    $entry->pon,
                    (string) $entry->onuId,
                    $entry->vlan,
                    $entry->type
                )
            );
    }

    public function discoverRouterMacs(bool $onlineOnly = true): OltFeatureResult
    {
        return (new OnuRouterMacDiscovery($this, $this))->discover($onlineOnly);
    }

    private function mapOnu(Onu $onu): OnuIdentity
    {
        return new OnuIdentity(
            'VSOL',
            $onu->getPon(),
            $onu->getId(),
            $onu->getGponId(),
            $onu->getState()
        );
    }

    private function number(string $value): ?float
    {
        return preg_match('/-?\d+(?:\.\d+)?/', $value, $matches) === 1
            ? (float) $matches[0]
            : null;
    }

    private function integer(string $value): ?int
    {
        return preg_match('/\d+/', $value, $matches) === 1 ? (int) $matches[0] : null;
    }

    private function duration(string $value): ?int
    {
        if (preg_match('/(?:(\d+)\s*d)?\s*(\d+):(\d+):(\d+)/i', $value, $matches) !== 1) {
            return null;
        }

        return ((int) ($matches[1] ?? 0) * 86400)
            + ((int) $matches[2] * 3600)
            + ((int) $matches[3] * 60)
            + (int) $matches[4];
    }
}
