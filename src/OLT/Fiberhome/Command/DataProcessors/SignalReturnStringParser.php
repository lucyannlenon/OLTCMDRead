<?php

declare(strict_types=1);

namespace LLENON\OltInformation\OLT\Fiberhome\Command\DataProcessors;

use LLENON\OltInformation\Exceptions\OltCommandException;

class SignalReturnStringParser extends AbstractStringParser
{
    public function parse(string $input): array
    {
        if (preg_match('/\b(?:DENY|FAILED)\b/i', $input)
            || preg_match('/\bEN\s*=\s*(?!0\b)\d+\b/i', $input)) {
            $description = 'TL1 optical signal command failed.';
            if (preg_match('/\bENDESC\s*=\s*([^\r\n;]+)/i', $input, $matches)) {
                $description = trim($matches[1]);
            }

            throw new OltCommandException($description, $input);
        }

        if (!preg_match('/\bM\s+\S+\s+COMPLD\b/i', $input)) {
            throw new OltCommandException('Incomplete TL1 optical signal response.', $input);
        }

        return $this->localParse($input);
    }

    protected function localParse(string $input): array
    {
        $inTable = false;
        $values = [];
        foreach (preg_split('/\R/', $input) as $line) {
            $line = trim($line);
            if (preg_match('/^ONUID\s+RxPower\b/i', $line)) {
                $inTable = true;
                continue;
            }

            if (!$inTable || !preg_match('/^\d+\s/', $line)) {
                continue;
            }

            $columns = preg_split('/\s+/', $line);
            $power = str_replace(',', '.', $columns[1]);
            if (!preg_match('/^[+-]?\d+(?:\.\d+)?$/', $power)) {
                throw new OltCommandException('ONU RxPower is unavailable or invalid.', $input);
            }

            $values[] = (float) $power;
        }

        if (count($values) !== 1) {
            throw new OltCommandException('Expected one ONU RxPower reading in TL1 response.', $input);
        }

        return $values;
    }
}
