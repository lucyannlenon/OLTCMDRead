<?php

declare(strict_types=1);

use LLENON\OltInformation\Capabilities\OltFeature;
use LLENON\OltInformation\Capabilities\OltFeatureState;
use LLENON\OltInformation\DTO\OLT;
use LLENON\OltInformation\Enum\OltModel;
use LLENON\OltInformation\OLT\CDATA\CDATAConnection;
use LLENON\OltInformation\OLT\CDATA\CDataFeatureAdapter;
use LLENON\OltInformation\OLT\Dto\PonOnuSignal;
use LLENON\OltInformation\OLT\VSOL\EPON\Connection\VSolEponConnectionInterface;
use LLENON\OltInformation\OLT\VSOL\EPON\VSolEponFeatureAdapter;
use LLENON\OltInformation\OLT\VSOL\GPON\Connection\VSolGponConnectionInterface;
use LLENON\OltInformation\OLT\VSOL\GPON\VSolGponFeatureAdapter;
use LLENON\OltInformation\OLT\ZTE\ZTEConnection;
use LLENON\OltInformation\OLT\ZTE\ZteFeatureAdapter;
use LLENON\OltInformation\OltInterfaces\PonSignalInterface;

require __DIR__ . '/../vendor/autoload.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function signalOlt(string $model): OLT
{
    return new OLT('user', 'secret', $model, '192.0.2.10', '22', 'ssh', 'OLT-TEST', null, null);
}

/** @return list<array{onuId:string,onuRxDbm:float,oltRxDbm:?float}> */
function signals(PonSignalInterface $adapter, string $pon): array
{
    $result = $adapter->ponSignals($pon);
    expect($result->state === OltFeatureState::SUPPORTED, "expected supported, got {$result->state} ({$result->reasonCode})");
    expect($result->feature === OltFeature::OPTICAL_SIGNAL, 'feature must be optical_signal');

    return array_map(static fn (PonOnuSignal $signal): array => $signal->toArray(), $result->value);
}

// Raw outputs captured on 2026-12-10 (read-only commands; MACs replaced, lists shortened).

final class ScriptedZteConnection extends ZTEConnection
{
    /** @var list<string> */
    public array $commands = [];

    /** @param array<string, string> $replies keyed by command prefix */
    public function __construct(private readonly array $replies)
    {
        parent::__construct(signalOlt(OltModel::ZTE));
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        foreach ($this->replies as $prefix => $reply) {
            if (str_starts_with($cmd, $prefix)) {
                return $reply;
            }
        }

        return false;
    }
}

final class ScriptedCdataConnection extends CDATAConnection
{
    /** @var list<string> */
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
        parent::__construct(signalOlt(OltModel::CDATA));
    }

    public function execInEponInterface(string $frameSlot, string $cmd): string|bool
    {
        $this->commands[] = "epon {$frameSlot}: {$cmd}";
        return $this->reply;
    }
}

final class ScriptedVsolEponConnection implements VSolEponConnectionInterface
{
    /** @var list<string> */
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        return $this->reply;
    }

    public function execInPon(int $pon, string $cmd): string|bool
    {
        $this->commands[] = "pon {$pon}: {$cmd}";
        return false;
    }

    public function setTimeout(int $timeout): void
    {
    }

    public function disconnect(): void
    {
    }
}

final class ScriptedVsolGponConnection implements VSolGponConnectionInterface
{
    /** @var list<string> */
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

// ZTE V1.2.2: ONU Rx for the whole PON, then the OLT Rx of each ONU.
$zteOnuRx = <<<'TEXT'
Onu                  Rx power
------------------------------------
gpon_onu-1/3/9:1     N/A
gpon_onu-1/3/9:4     -25.688(dbm)
gpon_onu-1/3/9:6     -22.840(dbm)
gpon_onu-1/3/9:60    -19.310(dbm)
TEXT;
$zteOltRx = <<<'TEXT'
Onu                  Rx power
------------------------------------
gpon_onu-1/3/9:1     no signal
gpon_onu-1/3/9:4     -31.027(dbm)
gpon_onu-1/3/9:60    -27.415(dbm)
TEXT;

$zte = new ScriptedZteConnection([
    'show pon power onu-rx' => $zteOnuRx,
    'show pon power olt-rx' => $zteOltRx,
]);
expect(signals(new ZteFeatureAdapter($zte), '1/3/9') === [
    ['onuId' => '4', 'onuRxDbm' => -25.688, 'oltRxDbm' => -31.027],
    ['onuId' => '6', 'onuRxDbm' => -22.84, 'oltRxDbm' => null],
    ['onuId' => '60', 'onuRxDbm' => -19.31, 'oltRxDbm' => -27.415],
], 'ZTE must pair ONU Rx with OLT Rx and skip ONUs without reading');
expect($zte->commands === ['show pon power onu-rx gpon_olt-1/3/9', 'show pon power olt-rx gpon_olt-1/3/9'], 'ZTE commands: ' . json_encode($zte->commands));

$zteWithoutOltRx = new ScriptedZteConnection(['show pon power onu-rx' => $zteOnuRx]);
expect(signals(new ZteFeatureAdapter($zteWithoutOltRx), '1/3/9')[0] === ['onuId' => '4', 'onuRxDbm' => -25.688, 'oltRxDbm' => null], 'ZTE keeps the ONU Rx when the OLT Rx read fails');

$zteUnknown = new ScriptedZteConnection(['show pon power onu-rx' => "%Error 20203: Invalid command.\n"]);
$result = (new ZteFeatureAdapter($zteUnknown))->ponSignals('1/3/9');
expect($result->state === OltFeatureState::UNAVAILABLE && $result->reasonCode === 'PON_SIGNAL_UNAVAILABLE', 'ZTE: unrecognised output is unavailable');

// CDATA V1.6.x: offline ONUs come as a row without values; some rows are wrapped with leading blanks.
$cdataReply = <<<TEXT
-------------------------------------------------------------------------------------------------
  F/S  P  ONT  ONT                 Voltage   Tx optical   Rx optical   Laser bias   Temperature
          ID   MAC                 (V)       power(dBm)   power(dBm)   current(mA)  (C)
 ------------------------------------------------------------------------------------------------
  0/0  7  1    02:00:00:00:00:01     3.31         2.32       -26.38        11.66         33.40
  0/0  7  2    02:00:00:00:00:02     3.41         2.92       -18.24        16.49         36.54
  0/0  7  3    02:00:00:00:00:03
                                       0/0  7  8    02:00:00:00:00:08     3.42         1.77       -22.01        11.95         28.50
   \0                                   0/0  7  12   02:00:00:00:00:12     3.23         2.57       -20.51        17.02         46.00
  0/0  7  19   02:00:00:00:00:19     3.38         2.05       -20.97        17.35                                              33.75
-------------------------------------------------------------------------------------------------
TEXT;
$cdata = new ScriptedCdataConnection($cdataReply);
expect(signals(new CDataFeatureAdapter($cdata), '0/0/7') === [
    ['onuId' => '1', 'onuRxDbm' => -26.38, 'oltRxDbm' => null],
    ['onuId' => '2', 'onuRxDbm' => -18.24, 'oltRxDbm' => null],
    ['onuId' => '8', 'onuRxDbm' => -22.01, 'oltRxDbm' => null],
    ['onuId' => '12', 'onuRxDbm' => -20.51, 'oltRxDbm' => null],
    ['onuId' => '19', 'onuRxDbm' => -20.97, 'oltRxDbm' => null],
], 'CDATA must read the Rx column, skip offline rows and survive the pager NUL bytes');
expect($cdata->commands === ['epon 0/0: show ont optical-info 7 all'], 'CDATA commands: ' . json_encode($cdata->commands));

// VSOL EPON V1.01.x / V2.03.x: missing ids are offline ONUs.
$vsolEponReply = <<<'TEXT'
ONU-ID      Temperature(C)    Supply Voltage(V)   TX Bias Current(mA)   TX Power(dBm)   RX Power(dBm)
------      --------------    -----------------   -------------------   -------------   -------------
EPON0/2:1   52.20             3.26                16.46                 1.55            -21.74
EPON0/2:2   31.30             3.33                15.86                 2.26            -15.53
EPON0/2:13  36.20             3.29                11.35                 2.01            -27.96
TEXT;
$vsolEpon = new ScriptedVsolEponConnection($vsolEponReply);
expect(signals(new VSolEponFeatureAdapter($vsolEpon), '0/2') === [
    ['onuId' => '1', 'onuRxDbm' => -21.74, 'oltRxDbm' => null],
    ['onuId' => '2', 'onuRxDbm' => -15.53, 'oltRxDbm' => null],
    ['onuId' => '13', 'onuRxDbm' => -27.96, 'oltRxDbm' => null],
], 'VSOL EPON must read the last column');
expect($vsolEpon->commands === ['show onu opm-diag pon 2'], 'VSOL EPON commands: ' . json_encode($vsolEpon->commands));

$vsolEponRange = new ScriptedVsolEponConnection("the Epon  interface's portno  number is out of range.\n");
expect((new VSolEponFeatureAdapter($vsolEponRange))->ponSignals('0/2')->state === OltFeatureState::UNAVAILABLE, 'VSOL EPON: error is unavailable');

// VSOL GPON V2.1.4R: one block per ONU, each one opened by its ONU ID.
$vsolGponReply = <<<'TEXT'
ONU ID: 1
ONU PON Interface:                              pon_0/1
Rx optical level:                              -22.442(dBm)
Tx optical level:                              1.758(dBm)
ONU ID: 2
ONU PON Interface:                              pon_0/1
Rx optical level:                              -21.024(dBm)
Tx optical level:                              2.360(dBm)
ONU ID: 5
ONU PON Interface:                              pon_0/1
Rx optical level:                              N/A
TEXT;
$vsolGpon = new ScriptedVsolGponConnection($vsolGponReply);
expect(signals(new VSolGponFeatureAdapter($vsolGpon), '0/1') === [
    ['onuId' => '1', 'onuRxDbm' => -22.442, 'oltRxDbm' => null],
    ['onuId' => '2', 'onuRxDbm' => -21.024, 'oltRxDbm' => null],
], 'VSOL GPON must key each block by its ONU ID');
expect($vsolGpon->commands === ['pon 1: show onu 1-128 optical_info'], 'VSOL GPON commands: ' . json_encode($vsolGpon->commands));

// VSOL GPON V1.4.8R: the same command prints the blocks without the ONU ID, so no reading can be attributed.
$vsolGponV1 = <<<'TEXT'
Alarm                      : enable
Rx optical level(ONU)      : -18.54
Tx optical level           : 2.32
Alarm                      : enable
Rx optical level(ONU)      : -21.19
TEXT;
$unidentified = (new VSolGponFeatureAdapter(new ScriptedVsolGponConnection($vsolGponV1)))->ponSignals('0/1');
expect($unidentified->state === OltFeatureState::UNAVAILABLE && $unidentified->reasonCode === 'PON_SIGNAL_UNIDENTIFIED', 'VSOL GPON V1: blocks without ONU ID are unavailable');

// Readings outside a plausible optical range are dropped, never stored.
$zteAbsurd = new ScriptedZteConnection(['show pon power onu-rx' => "Onu  Rx power\n----\ngpon_onu-1/1/1:1     -99.000(dbm)\ngpon_onu-1/1/1:2     -20.000(dbm)\n"]);
expect(signals(new ZteFeatureAdapter($zteAbsurd), '1/1/1') === [['onuId' => '2', 'onuRxDbm' => -20.0, 'oltRxDbm' => null]], 'implausible readings are dropped');

echo "pon signal tests passed\n";
