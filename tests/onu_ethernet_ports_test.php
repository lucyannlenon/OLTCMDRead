<?php

declare(strict_types=1);

use LLENON\OltInformation\Capabilities\OltFeature;
use LLENON\OltInformation\Capabilities\OltFeatureState;
use LLENON\OltInformation\Connections\ConnectionInterface;
use LLENON\OltInformation\DTO\OLT;
use LLENON\OltInformation\Enum\OltModel;
use LLENON\OltInformation\OLT\CDATA\CDATAConnection;
use LLENON\OltInformation\OLT\CDATA\CDataFeatureAdapter;
use LLENON\OltInformation\OLT\DATACOM\DATACOMConnection;
use LLENON\OltInformation\OLT\DATACOM\DatacomFeatureAdapter;
use LLENON\OltInformation\OLT\Dto\OnuEthernetPort;
use LLENON\OltInformation\OLT\Dto\OnuIdentity;
use LLENON\OltInformation\OLT\Fiberhome\FiberhomeConnection;
use LLENON\OltInformation\OLT\Fiberhome\FiberhomeFeatureAdapter;
use LLENON\OltInformation\OLT\VSOL\EPON\Connection\VSolEponConnectionInterface;
use LLENON\OltInformation\OLT\VSOL\EPON\VSolEponFeatureAdapter;
use LLENON\OltInformation\OLT\VSOL\GPON\Connection\VSolGponConnectionInterface;
use LLENON\OltInformation\OLT\VSOL\GPON\VSolGponFeatureAdapter;
use LLENON\OltInformation\OLT\ZTE\ZTEConnection;
use LLENON\OltInformation\OLT\ZTE\ZteFeatureAdapter;
use LLENON\OltInformation\OltInterfaces\OnuEthernetPortsInterface;
use LLENON\OltInformation\Versioning\OltCliProfileRegistry;
use LLENON\OltInformation\Enum\OltCliProfile;

require __DIR__ . '/../vendor/autoload.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param list<OnuEthernetPort> $ports @return list<array<string, mixed>> */
function portsArray(array $ports): array
{
    return array_map(static fn (OnuEthernetPort $port): array => $port->toArray(), $ports);
}

function port(int $port, ?bool $linkUp, ?int $speedMbps, ?string $label, ?string $speedRaw, ?string $duplex = null): array
{
    return ['port' => $port, 'label' => $label, 'linkUp' => $linkUp, 'speedMbps' => $speedMbps, 'speedRaw' => $speedRaw, 'duplex' => $duplex];
}

function vendorOlt(string $model): OLT
{
    return new OLT('user', 'secret', $model, '192.0.2.10', '22', 'ssh', 'OLT-TEST', null, null);
}

// Raw outputs captured on 2026-12-09 (anonymized: serials, MACs, VLANs, names and IPs replaced).

final class FakeZteConnection extends ZTEConnection
{
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
        parent::__construct(vendorOlt(OltModel::ZTE));
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        return $this->reply;
    }
}

final class FakeDatacomConnection extends DATACOMConnection
{
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
        parent::__construct(vendorOlt(OltModel::DATACOM));
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        return $this->reply;
    }
}

final class FakeCdataConnection extends CDATAConnection
{
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
        parent::__construct(vendorOlt(OltModel::CDATA));
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = "config: {$cmd}";
        return false;
    }

    public function execInEponInterface(string $frameSlot, string $cmd): string|bool
    {
        $this->commands[] = "epon {$frameSlot}: {$cmd}";
        return $this->reply;
    }
}

final class FakeFiberhomeConnection extends FiberhomeConnection
{
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
    }

    public function getIpOlt(): string
    {
        return '192.0.2.10';
    }

    public function exec(string $cmd): string
    {
        $this->commands[] = $cmd;
        return $this->reply;
    }

    public function close(): void
    {
    }
}

final class FakeVsolEponPortsConnection implements VSolEponConnectionInterface
{
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        return false;
    }

    public function execInPon(int $pon, string $cmd): string|bool
    {
        $this->commands[] = "pon {$pon}: {$cmd}";
        return $this->reply;
    }

    public function setTimeout(int $timeout): void
    {
    }

    public function disconnect(): void
    {
    }
}

final class FakeVsolGponPortsConnection implements VSolGponConnectionInterface
{
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        return false;
    }

    public function execInPon(int $pon, string $cmd): string|bool
    {
        $this->commands[] = "pon {$pon}: {$cmd}";
        return $this->reply;
    }

    public function setTimeout(int $timeout): void
    {
    }

    public function disconnect(): void
    {
    }
}

$zteReply = <<<'TEXT'
Interface      : eth_0/1
Speed status   : full-1000
Operate status : enable
Admin status   : unlock
Speed config   : auto
Status changes : 3
Interface      : eth_0/2
Speed status   : unknown
Operate status : disable
Admin status   : unlock
Speed config   : auto
Status changes : 0
TEXT;

$datacomReply = <<<'TEXT'
Physical interface  : ethernet 1, Enabled, Physical link is up
  GPON Information  : gpon-1/1/3, ONU 69
  Link-level type   : Ethernet
  Speed/Duplex      : Auto
  Status Negotiation: 1 Gbit/s Full-Duplex
  Native VLAN/CoS   : 100/0
  MAC limit         : Unlimited
Physical interface  : ethernet 2, Enabled, Physical link is down
  GPON Information  : gpon-1/1/3, ONU 69
  Link-level type   : Ethernet
  Speed/Duplex      : Auto
  Status Negotiation:
  Native VLAN/CoS   : 100/0
  MAC limit         : Unlimited
TEXT;

$fiberhomeReply = "\nFH_192.0.2.1 2026-12-09 15:58:03\nM  CTAG COMPLD\ntotal_blocks=1\nblock_number=1\nblock_records=3\n\n"
    . "list of lan port info\n"
    . "--------------------------------------------------------------------------------\n"
    . "AdminStatus\tOperStatus\tDUPLEX\tPVID\tVLANPRIORITY\tSPEED\n"
    . "UP\tUP\tAuto-Full\t100\t--\tAuto-1000M\n"
    . "UP\tDOWN\tAuto\t4088\t0\tAuto-negotiation\n"
    . "DOWN\tDOWN\tAuto\t4088\t0\tAuto-negotiation\n"
    . "--------------------------------------------------------------------------------\n";

$vsolEponReply = <<<'TEXT'
PortId    Link State
1         UP
2         DOWN
TEXT;

$vsolEponNoResource = <<<'TEXT'
PortId    Link State
Msg:VarNoResource!
Msg:VarNoResource!
TEXT;

$vsolGponReply = <<<'TEXT'
Interface:          eth_0/1
Speed status:       full-1000
Operate status:     enable
Admin status:       unlock
Speed config:       auto
Status changes:     0
Interface:          eth_0/2
Speed status:       auto
Operate status:     disable
Admin status:       unlock
Speed config:       auto
Status changes:     0
TEXT;

$vsolGponLegacyReply = <<<'TEXT'
Interface:          eth_0/1
Speed status:       full-100
Link status:        up
Speed config:       auto


Interface:          eth_0/2
Speed status:       unknown
Link status:        down
Speed config:       auto

show onu 4 eth
TEXT;

$cdataReply = <<<'TEXT'
-----------------------------------------------------------------------------
  Port Type Port-switch Link     Flow-control Auto-neg Max-MAC Speed-Duplex
 ----------------------------------------------------------------------------
  1    eth  on          on            off     enable   unlimit --
  2    eth  on          off           off     enable   unlimit 100M/Full
-----------------------------------------------------------------------------
TEXT;

$cdataLegacyReply = <<<'TEXT'
-----------------------------------------------------------------------------
  Port Type Port-switch Link     Flow-control Auto-neg Max-MAC
 ----------------------------------------------------------------------------
  1    eth  on          on            off     enable   unlimit
-----------------------------------------------------------------------------
TEXT;

$onu = static fn (string $model, string $pon, string $id): OnuIdentity => new OnuIdentity($model, $pon, $id, 'TEST00000001', 'online');

// --- contract
foreach ([
    CDataFeatureAdapter::class,
    DatacomFeatureAdapter::class,
    ZteFeatureAdapter::class,
    FiberhomeFeatureAdapter::class,
    VSolEponFeatureAdapter::class,
    VSolGponFeatureAdapter::class,
] as $adapter) {
    expect((new ReflectionClass($adapter))->implementsInterface(OnuEthernetPortsInterface::class), "{$adapter} must provide ethernetPorts().");
}

// --- ZTE
$connection = new FakeZteConnection($zteReply);
$result = (new ZteFeatureAdapter($connection))->ethernetPorts($onu('ZTE', '1/3/11', '9'));
expect($connection->commands === ['show gpon remote-onu interface eth gpon_onu-1/3/11:9'], 'ZTE must read every port of the ONU.');
expect($result->feature === OltFeature::ETHERNET_STATE && $result->state === OltFeatureState::SUPPORTED, 'ZTE ports must be supported.');
expect(portsArray($result->value) === [
    port(1, true, 1000, 'eth_0/1', 'full-1000', 'full'),
    port(2, false, null, 'eth_0/2', 'unknown'),
], 'ZTE link comes from Operate status and speed from Speed status.');

// --- DATACOM
$connection = new FakeDatacomConnection($datacomReply);
$result = (new DatacomFeatureAdapter($connection))->ethernetPorts($onu('DATACOM', '1/1/3', '69'));
expect($connection->commands === ['show interface gpon 1/1/3 onu 69 ethernet'], 'DATACOM must read every port of the ONU.');
expect(portsArray($result->value) === [
    port(1, true, 1000, 'ethernet 1', '1 Gbit/s Full-Duplex', 'full'),
    port(2, false, null, 'ethernet 2', null),
], 'DATACOM must keep ports without link.');

// --- Fiberhome
$connection = new FakeFiberhomeConnection($fiberhomeReply);
$result = (new FiberhomeFeatureAdapter($connection))->ethernetPorts($onu('FIBERHOME', 'NA-NA-15-6', '99'));
expect($connection->commands === ['LST-ONULANINFO::OLTID=192.0.2.10,PONID=NA-NA-15-6,ONUIDTYPE=MAC,ONUID=TEST00000001:CTAG::;'], 'Fiberhome must address the ONU by serial.');
expect(portsArray($result->value) === [
    port(1, true, 1000, null, 'Auto-1000M', 'full'),
    port(2, false, null, null, 'Auto-negotiation'),
    port(3, false, null, null, 'Auto-negotiation'),
], 'Fiberhome link comes from OperStatus (not AdminStatus) and the port number from the row order.');

// --- VSOL EPON
$connection = new FakeVsolEponPortsConnection($vsolEponReply);
$result = (new VSolEponFeatureAdapter($connection))->ethernetPorts($onu('VSOL', '0/3', '46'));
expect($connection->commands === ['pon 3: show onu 46 ctc eth all linkstate'], 'VSOL EPON must read every port in the PON context.');
expect(portsArray($result->value) === [
    port(1, true, null, null, null),
    port(2, false, null, null, null),
], 'VSOL EPON exposes link only.');

$result = (new VSolEponFeatureAdapter(new FakeVsolEponPortsConnection($vsolEponNoResource)))->ethernetPorts($onu('VSOL', '3', '15'));
expect($result->state === OltFeatureState::UNAVAILABLE && $result->reasonCode === 'ETHERNET_PORTS_UNAVAILABLE', 'An ONU without CTC answer has no ports to report.');

// --- VSOL GPON
$connection = new FakeVsolGponPortsConnection($vsolGponReply);
$result = (new VSolGponFeatureAdapter($connection))->ethernetPorts($onu('VSOLGPON', '0/6', '10'));
expect($connection->commands === ['pon 6: show onu 10 eth'], 'VSOL GPON must read every port in the PON context.');
expect(portsArray($result->value) === [
    port(1, true, 1000, 'eth_0/1', 'full-1000', 'full'),
    port(2, false, null, 'eth_0/2', 'auto'),
], 'VSOL GPON link comes from Operate status.');

$result = (new VSolGponFeatureAdapter(new FakeVsolGponPortsConnection($vsolGponLegacyReply)))->ethernetPorts($onu('VSOLGPON', '1', '4'));
expect(portsArray($result->value) === [
    port(1, true, 100, 'eth_0/1', 'full-100', 'full'),
    port(2, false, null, 'eth_0/2', 'unknown'),
], 'VSOL GPON V1.4.8R reports the link as "Link status".');

// --- CDATA
$connection = new FakeCdataConnection($cdataReply);
$result = (new CDataFeatureAdapter($connection))->ethernetPorts($onu('CDATA', '0/0/6', '7'));
expect($connection->commands === ['epon 0/0: show ont port state 6 7 eth all'], 'CDATA must read every port inside the EPON interface.');
expect(portsArray($result->value) === [
    port(1, true, null, null, null),
    port(2, false, 100, null, '100M/Full'),
], 'CDATA link comes from the Link column.');

$result = (new CDataFeatureAdapter(new FakeCdataConnection($cdataLegacyReply)))->ethernetPorts($onu('CDATA', '0/0/1', '22'));
expect(portsArray($result->value) === [port(1, true, null, null, null)], 'CDATA V1.6.0_210601 has no Speed-Duplex column.');
expect((new CDataFeatureAdapter(new FakeCdataConnection('')))->supports(OltFeature::ETHERNET_STATE), 'CDATA must declare Ethernet state.');

$result = (new CDataFeatureAdapter(new FakeCdataConnection('')))->ethernetPorts($onu('CDATA', '0/0/1', '22'));
expect($result->state === OltFeatureState::UNAVAILABLE && $result->reasonCode === 'ETHERNET_PORTS_UNAVAILABLE', 'An empty reply is unavailable.');

$status = (new CDataFeatureAdapter(new FakeCdataConnection($cdataReply)))->ethernetStatus($onu('CDATA', '0/0/6', '7'), 2);
expect($status->state === OltFeatureState::SUPPORTED && $status->value->toArray()['state'] === 'down' && $status->value->speedMbps === 100, 'CDATA single-port status must come from the port list.');
$status = (new CDataFeatureAdapter(new FakeCdataConnection($cdataReply)))->ethernetStatus($onu('CDATA', '0/0/6', '7'), 5);
expect($status->state === OltFeatureState::UNAVAILABLE && $status->reasonCode === 'ETHERNET_PORT_UNAVAILABLE', 'A missing CDATA port is unavailable.');

// --- duplex
expect(\LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed::duplex('half-100') === 'half', 'ZTE half-100 is half-duplex.');
expect(\LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed::duplex('100 Mbit/s Half-Duplex') === 'half', 'DATACOM Half-Duplex is half.');
expect(\LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed::duplex('10M/Half') === 'half', 'CDATA 10M/Half is half.');
expect(\LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed::duplex('Auto-Half') === 'half', 'Fiberhome Auto-Half is half.');
expect(\LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed::duplex('auto') === null, 'Configuration text has no duplex.');
expect(\LLENON\OltInformation\OLT\Utils\Ethernet\EthernetSpeed::duplex(null) === null, 'No text has no duplex.');

$halfCdata = str_replace('100M/Full', '100M/Half', $cdataReply);
$result = (new CDataFeatureAdapter(new FakeCdataConnection(str_replace('  2    eth  on          off ', '  2    eth  on          on  ', $halfCdata))))->ethernetPorts($onu('CDATA', '0/0/6', '7'));
expect($result->value[1]->duplex === 'half', 'CDATA reports a half-duplex port with link.');

// --- profile catalogue
$profile = array_values(array_filter(
    (new OltCliProfileRegistry())->all(),
    static fn ($definition): bool => $definition->id === OltCliProfile::CDATA_EPON_CLI_V1
))[0];
expect(in_array(OltFeature::ETHERNET_STATE, $profile->features, true), 'CDATA profile must declare Ethernet state.');

echo "ONU Ethernet ports tests passed.\n";
