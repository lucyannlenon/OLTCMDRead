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
use LLENON\OltInformation\OltInterfaces\OnuDeviceTypeInterface;
use LLENON\OltInformation\OLT\Dto\OnuDeviceType;
use LLENON\OltInformation\Versioning\OltCliProfileRegistry;
use LLENON\OltInformation\Enum\OltCliProfile;

require __DIR__ . '/../vendor/autoload.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function type(?string $type, ?string $model, ?string $declaredType, ?int $wifiPorts): array
{
    return ['type' => $type, 'model' => $model, 'declaredType' => $declaredType, 'wifiPorts' => $wifiPorts];
}

function vendorOlt(string $model): OLT
{
    return new OLT('user', 'secret', $model, '192.0.2.10', '22', 'ssh', 'OLT-TEST', null, null);
}

// Raw outputs captured on 2026-12-09 (anonymized: serials, MACs, VLANs, names and IPs replaced).

final class FakeZteConnection extends ZTEConnection
{
    public array $commands = [];

    public function __construct(private readonly string|array $reply)
    {
        parent::__construct(vendorOlt(OltModel::ZTE));
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        return is_array($this->reply) ? ($this->reply[$cmd] ?? false) : $this->reply;
    }
}

final class FakeDatacomConnection extends DATACOMConnection
{
    public array $commands = [];

    public function __construct(private readonly string|array $reply)
    {
        parent::__construct(vendorOlt(OltModel::DATACOM));
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        return is_array($this->reply) ? ($this->reply[$cmd] ?? false) : $this->reply;
    }
}

final class FakeCdataConnection extends CDATAConnection
{
    public array $commands = [];

    public function __construct(private readonly string|array $reply)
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
        return is_array($this->reply) ? ($this->reply[$cmd] ?? false) : $this->reply;
    }
}

final class FakeFiberhomeConnection extends FiberhomeConnection
{
    public array $commands = [];

    public function __construct(private readonly string|array $reply)
    {
    }

    public function getIpOlt(): string
    {
        return '192.0.2.10';
    }

    public function exec(string $cmd): string
    {
        $this->commands[] = $cmd;
        return is_array($this->reply) ? ($this->reply[$cmd] ?? false) : $this->reply;
    }

    public function close(): void
    {
    }
}

final class FakeVsolEponPortsConnection implements VSolEponConnectionInterface
{
    public array $commands = [];

    public function __construct(private readonly string|array $reply)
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
        return is_array($this->reply) ? ($this->reply[$cmd] ?? false) : $this->reply;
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

    public function __construct(private readonly string|array $reply)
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
        return is_array($this->reply) ? ($this->reply[$cmd] ?? false) : $this->reply;
    }

    public function setTimeout(int $timeout): void
    {
    }

    public function disconnect(): void
    {
    }
}


// Raw outputs captured on 2026-12-09 (anonymized: serials, names and IPs replaced).

$zteEquip = <<<'TEXT'
Vendor ID:                 ZTEG
Version:                   V9.0.11P1N49B
SN:                        TEST00000001
Equipment ID:              F670LV9.0
Model:                     F670LV9.0
TEXT;

$zteCapabilityRouterDeclaredSfu = <<<'TEXT'
Total UNI number:            12
  Ethernet UNI number:       4    (10GE:0   GE:4   FE:0)
  POTS UNI number:           0
  WIFI UNI number:           8
IP host number:              3
VEIP number:                 1
ONU type:                    SFU
TEXT;

$zteCapabilityHguWithoutWifi = <<<'TEXT'
  Ethernet UNI number:       2    (10GE:0   GE:2   FE:0)
  WIFI UNI number:           0
VEIP number:                 1
ONU type:                    HGU
TEXT;

$zteCapabilityBridge = <<<'TEXT'
  Ethernet UNI number:       1    (10GE:0   GE:1   FE:0)
  WIFI UNI number:           0
VEIP number:                 0
ONU type:                    SFU
TEXT;

$datacomOnu = <<<'TEXT'
 ID                      : 69
 Serial Number           : TEST00000001
 Vendor ID               : FHTT
 Equipment ID            : AN5506-01-A
 Operational state       : Up
TEXT;

$fiberhomeOnu = "\nFH_192.0.2.1 2026-12-09 17:11:25\nM  CTAG COMPLD\ntotal_blocks=1\nblock_number=1\nblock_records=1\n"
    . "--------------------------------------------------------------------------------\n"
    . "OLTID\tPONID\tONUNO\tNAME\tDESC\tONUTYPE\tIP\tAUTHTYPE\tMAC\tLOID\tPWD\tSWVER\n"
    . "192.0.2.10\t1-1-11-15\t49\tcliente\t--\tAN5506-04-B2\t--\tMAC\tTEST00000001\t--\t--\tV9.0.11P1N49B\n"
    . "--------------------------------------------------------------------------------\n";

$vsolGponCapability = "Ethernet UNI number:\t\t4\nWIFI UNI number:\t\t8\nVEIP number:\t\t\t1\nONU type:\t\t\tSFU\n";

$vsolEponCap2 = <<<'TEXT'
ONU Type            : HGU
MultiLLID           : unsupport
Interface Type1     : GE
Ports1 Number       : 1
TEXT;

$cdataCapability = <<<'TEXT'
-----------------------------------------------------------------------------
  Frame/Slot                     : 0/0
  Port                           : 3
  ONT-ID                         : 63
  Type                           : HGU
  Number of ETH ports            : 2(0FE+2GE)
  Number of wifi ports           : 1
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
    expect((new ReflectionClass($adapter))->implementsInterface(OnuDeviceTypeInterface::class), "{$adapter} must provide deviceType().");
}

// --- rule: a declared HGU or any Wi-Fi interface means the ONU is the router
expect((new OnuDeviceType('SFU', 8, null))->type() === OnuDeviceType::HGU, 'Wi-Fi makes the ONU a router even when it declares SFU.');
expect((new OnuDeviceType('HGU', 0, null))->type() === OnuDeviceType::HGU, 'A declared HGU stays HGU without Wi-Fi.');
expect((new OnuDeviceType('SFU', 0, null))->type() === OnuDeviceType::SFU, 'SFU without Wi-Fi is a bridge.');
expect((new OnuDeviceType('SFU', null, null))->type() === OnuDeviceType::SFU, 'Without the Wi-Fi count the declared type wins.');
expect((new OnuDeviceType(null, null, 'AN5506-01-A'))->type() === null, 'Only a model is not a type.');
expect((new OnuDeviceType(null, 2, null))->type() === OnuDeviceType::HGU, 'Wi-Fi alone already means router.');

// --- ZTE
$connection = new FakeZteConnection([
    'show gpon remote-onu equip gpon_onu-1/3/6:7' => $zteEquip,
    'show gpon remote-onu capability gpon_onu-1/3/6:7' => $zteCapabilityRouterDeclaredSfu,
]);
$result = (new ZteFeatureAdapter($connection))->deviceType($onu('ZTE', '1/3/6', '7'));
expect($result->toArray() === type('HGU', 'F670LV9.0', 'SFU', 8), 'ZTE F670L declares SFU but has Wi-Fi: it is a router.');

$result = (new ZteFeatureAdapter(new FakeZteConnection([
    'show gpon remote-onu capability gpon_onu-1/3/6:7' => $zteCapabilityHguWithoutWifi,
])))->deviceType($onu('ZTE', '1/3/6', '7'));
expect($result->toArray() === type('HGU', null, 'HGU', 0), 'ZTE keeps a declared HGU without Wi-Fi.');

$result = (new ZteFeatureAdapter(new FakeZteConnection([
    'show gpon remote-onu capability gpon_onu-1/3/6:7' => $zteCapabilityBridge,
])))->deviceType($onu('ZTE', '1/3/6', '7'));
expect($result->type() === OnuDeviceType::SFU, 'ZTE bridge is SFU.');

// --- DATACOM: only the model, the catalogue decides
$connection = new FakeDatacomConnection(['show interface gpon 1/1/3 onu 69' => $datacomOnu]);
$result = (new DatacomFeatureAdapter($connection))->deviceType($onu('DATACOM', '1/1/3', '69'));
expect($result->toArray() === type(null, 'AN5506-01-A', null, null), 'DATACOM reports the Equipment ID only.');

// --- Fiberhome: only the authorization profile, the catalogue decides
$connection = new FakeFiberhomeConnection($fiberhomeOnu);
$result = (new FiberhomeFeatureAdapter($connection))->deviceType($onu('FIBERHOME', 'NA-NA-11-15', '49'));
expect($connection->commands === ['LST-ONU::OLTID=192.0.2.10,PONID=NA-NA-11-15,ONUIDTYPE=MAC,ONUID=TEST00000001:CTAG::;'], 'Fiberhome must address the ONU by serial.');
expect($result->toArray() === type(null, 'AN5506-04-B2', null, null), 'Fiberhome reports the ONUTYPE only.');

// --- VSOL GPON
$connection = new FakeVsolGponPortsConnection(['show onu 11 capability' => $vsolGponCapability]);
$result = (new VSolGponFeatureAdapter($connection))->deviceType($onu('VSOLGPON', '0/5', '11'));
expect($connection->commands === ['pon 5: show onu 11 capability'], 'VSOL GPON reads the capability in the PON context.');
expect($result->toArray() === type('HGU', null, 'SFU', 8), 'VSOL GPON applies the Wi-Fi rule.');

// --- VSOL EPON
$connection = new FakeVsolEponPortsConnection(['show onu 19 ctc cap_2' => $vsolEponCap2]);
$result = (new VSolEponFeatureAdapter($connection))->deviceType($onu('VSOL', '0/2', '19'));
expect($connection->commands === ['pon 2: show onu 19 ctc cap_2'], 'VSOL EPON reads the CTC capability in the PON context.');
expect($result->toArray() === type('HGU', null, 'HGU', null), 'VSOL EPON only declares the type.');

// --- CDATA
$connection = new FakeCdataConnection(['show ont capability 3 63' => $cdataCapability]);
$result = (new CDataFeatureAdapter($connection))->deviceType($onu('CDATA', '0/0/3', '63'));
expect($connection->commands === ['epon 0/0: show ont capability 3 63'], 'CDATA reads the capability inside the EPON interface.');
expect($result->toArray() === type('HGU', null, 'HGU', 1), 'CDATA reports type and Wi-Fi ports.');

// --- nothing usable
$result = (new CDataFeatureAdapter(new FakeCdataConnection('')))->deviceType($onu('CDATA', '0/0/3', '63'));
expect($result->toArray() === type(null, null, null, null), 'An empty reply is an unknown type.');

echo "ONU device type tests passed.\n";
