<?php

declare(strict_types=1);

use LLENON\OltInformation\DTO\OLT;
use LLENON\OltInformation\Enum\OltModel;
use LLENON\OltInformation\OLT\DATACOM\DATACOMConnection;
use LLENON\OltInformation\OLT\DATACOM\DatacomFeatureAdapter;
use LLENON\OltInformation\OLT\Dto\OnuIdentity;
use LLENON\OltInformation\OLT\Fiberhome\FiberhomeConnection;
use LLENON\OltInformation\OLT\Fiberhome\FiberhomeFeatureAdapter;
use LLENON\OltInformation\OltInterfaces\OnuRxSignalInterface;

require __DIR__ . '/../vendor/autoload.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class RxFiberhomeConnection extends FiberhomeConnection
{
    /** @var list<string> */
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

final class RxDatacomConnection extends DATACOMConnection
{
    /** @var list<string> */
    public array $commands = [];

    public function __construct(private readonly string $reply)
    {
        parent::__construct(new OLT('user', 'secret', OltModel::DATACOM, '192.0.2.10', '22', 'ssh', 'OLT-TEST', null, null));
    }

    public function exec(string $cmd): string|bool
    {
        $this->commands[] = $cmd;
        return $this->reply;
    }
}

function fiberhomeRow(string $row): string
{
    return "FH_192.0.2.1 2026-12-10 08:48:00\nM  CTAG COMPLD\ntotal_blocks=1\nblock_number=1\nblock_records=1\n\nList of Optical Power Info\n"
        . "--------------------------------------------------------------------------------\n"
        . "ONUID\tRxPower\tRxPowerR\tTxPower\tTxPowerR\tCurrTxBias\tCurrTxBiasR\tTemperature\tTemperatureR\tVoltage\tVoltageR\tPTxPower\tPRxPower\n"
        . $row . "\n--------------------------------------------------------------------------------\n";
}

$fiberhomeOnu = new OnuIdentity(OltModel::FIBERHOME, 'NA-NA-16-7', '15', 'ZTEG00000015', 'UP');

// Fiberhome (TL1 LST-OMDDM, captured 2026-12-10): one command per ONU, no temperature read.
$fiberhome = new RxFiberhomeConnection(fiberhomeRow("15\t-21,48\tNormal\t2,24\tNormal\t12,95\tNormal\t45,52\tNormal\t3,26\tNormal\t--\t--"));
$adapter = new FiberhomeFeatureAdapter($fiberhome);
expect($adapter instanceof OnuRxSignalInterface, 'Fiberhome must read the ONU Rx');
expect($adapter->onuRxDbm($fiberhomeOnu) === -21.48, 'Fiberhome Rx');
expect(count($fiberhome->commands) === 1 && str_starts_with($fiberhome->commands[0], 'LST-OMDDM::'), 'Fiberhome: one LST-OMDDM: ' . json_encode($fiberhome->commands));

// 0.00 dBm is the Fiberhome answer for an ONU without light; "--" when the OLT has no reading.
expect((new FiberhomeFeatureAdapter(new RxFiberhomeConnection(fiberhomeRow("15\t0,00\tNormal\t0,00\tNormal"))))->onuRxDbm($fiberhomeOnu) === null, 'Fiberhome 0.00 is no reading');
expect((new FiberhomeFeatureAdapter(new RxFiberhomeConnection(fiberhomeRow("15\t--\t--\t--\t--"))))->onuRxDbm($fiberhomeOnu) === null, 'Fiberhome -- is no reading');
expect((new FiberhomeFeatureAdapter(new RxFiberhomeConnection("M  CTAG DENY\nEN=IIPF   ENDESC=invalid parameter format\n")))->onuRxDbm($fiberhomeOnu) === null, 'Fiberhome error is no reading');

// DATACOM 8.0 (show interface gpon <pon> onu <id>, captured 2026-12-10, anonymised).
$datacomDetail = <<<'TEXT'
 ID                      : 53
 Serial Number           : MONU00000053
 Operational state       : Up
 Primary status          : Active
 Distance                : 1 [km]
 Rx Optical Power [dBm]  : -19.17
 Tx Optical Power [dBm]  : 1.93
TEXT;
$datacomOnu = new OnuIdentity(OltModel::DATACOM, '1/1/5', '53', 'MONU00000053', 'Up');
$datacom = new RxDatacomConnection($datacomDetail);
expect((new DatacomFeatureAdapter($datacom))->onuRxDbm($datacomOnu) === -19.17, 'DATACOM Rx');
expect($datacom->commands === ['show interface gpon 1/1/5 onu 53 '], 'DATACOM command: ' . json_encode($datacom->commands));
expect((new DatacomFeatureAdapter(new RxDatacomConnection(str_replace('-19.17', '0.00', $datacomDetail))))->onuRxDbm($datacomOnu) === null, 'DATACOM 0.00 is no reading');
expect((new DatacomFeatureAdapter(new RxDatacomConnection(str_replace('-19.17', 'N/A', $datacomDetail))))->onuRxDbm($datacomOnu) === null, 'DATACOM N/A is no reading');

echo "onu rx signal tests passed\n";
