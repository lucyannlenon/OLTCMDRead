<?php

declare(strict_types=1);

use LLENON\OltInformation\Exceptions\OltCommandException;
use LLENON\OltInformation\OLT\Fiberhome\Command\DataProcessors\SignalReturnStringParser;
use LLENON\OltInformation\OLT\Fiberhome\Command\TL1\SignalOnuCommand;
use LLENON\OltInformation\OLT\Fiberhome\FiberhomeConnection;
use LLENON\OltInformation\OLT\Utils\Parse\StringParserInterface;

require __DIR__ . '/../vendor/autoload.php';

function signalResponse(string $row): string
{
    return "FH_192.0.2.1 2026-10-26 14:40:00\nM CTAG COMPLD\nEN=0 ENDESC=No error\n"
        . "total_blocks=1\nblock_number=1\nblock_records=1\nList of Optical Power Info\n"
        . "-----------------------------------------------------------\n"
        . "ONUID RxPower RxPowerR TxPower TxPowerR CurrTxBias CurrTxBiasR Temperature TemperatureR Voltage VoltageR\n"
        . $row . "\n-----------------------------------------------------------\n;";
}

function expectSignalFailure(callable $read): void
{
    try {
        $read();
    } catch (OltCommandException) {
        return;
    }

    throw new RuntimeException('Invalid or missing optical power must not become zero.');
}

$parser = new SignalReturnStringParser();
$cases = [
    ['5 -23.45 Normal 2.1 Normal 12.3 Normal', -23.45],
    ["5\t-23.45\tNormal\t2.1\tNormal\t12.3\tNormal", -23.45],
    ["5\t\t-24.75\tNormal\t2.1\tNormal\t12.3\tNormal", -24.75],
    ['  5   -21,34 Normal 2.1 Normal 12.3 Normal', -21.34],
    ['5 0 Normal 2.1 Normal 12.3 Normal', 0.0],
];
foreach ($cases as [$row, $expected]) {
    if ($parser->parse(signalResponse($row)) !== [$expected]) {
        throw new RuntimeException('Expected the ONU RxPower column in dBm.');
    }
}

$footerResponse = str_replace("EN=0 ENDESC=No error\n", '', signalResponse($cases[0][0]));
if ($parser->parse($footerResponse . "\nEN=0 ENDESC=No error") !== [-23.45]) {
    throw new RuntimeException('The status position must not affect parsing.');
}

foreach ([
    signalResponse(''),
    signalResponse('5 -- -- 2.1 Normal 12.3 Normal'),
    signalResponse("5\tunknown\tNormal\t2.1\tNormal\t12.3\tNormal"),
    signalResponse("5 -22.5 Normal\n6 -18.5 Normal"),
    "M CTAG COMPLD\nEN=0 ENDESC=No error",
    '5 -22.5 Normal 2.1 Normal 12.3 Normal',
    str_replace('EN=0', 'EN=161', signalResponse($cases[0][0])),
] as $invalidResponse) {
    expectSignalFailure(static fn () => $parser->parse($invalidResponse));
}

try {
    $parser->parse("M CTAG DENY\nEN=161 ENDESC=The resource does not exist EADD=ONU");
    throw new RuntimeException('A rejected command must fail.');
} catch (OltCommandException $exception) {
    if (!str_contains($exception->getMessage(), 'resource does not exist')) {
        throw new RuntimeException('Keep the error description available for ONU relocation.');
    }
}

$connection = new class extends FiberhomeConnection {
    public function __construct()
    {
    }

    public function getIpOlt(): string
    {
        return '192.0.2.1';
    }

    public function exec(string $cmd): string
    {
        if ($cmd !== 'LST-OMDDM::OLTID=192.0.2.1,PONID=NA-NA-16-1,ONUIDTYPE=MAC,ONUID=FHTT00000001:CTAG::;') {
            throw new RuntimeException('Unexpected signal query.');
        }

        return signalResponse('5 -23.45 Normal 2.1 Normal 12.3 Normal');
    }

    public function setTimeout(int $timeout): void
    {
    }
};
if ((new SignalOnuCommand($connection))->execute('NA-NA-16-1', 'FHTT00000001') !== -23.45) {
    throw new RuntimeException('Signal command must return the parsed RxPower.');
}

$emptyParser = new class implements StringParserInterface {
    public function parse(string $input): array
    {
        return [];
    }
};
expectSignalFailure(static fn () => (new SignalOnuCommand($connection, $emptyParser))->execute('NA-NA-16-1', 'FHTT00000001'));

echo "Fiberhome signal command tests passed.\n";
