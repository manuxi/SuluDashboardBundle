<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\System;

/**
 * Reads the JSON that Composer prints with "--format=json". Some hosts print a PHP warning before it on STDOUT (for
 * example "PHP Warning: Version warning: Imagick was compiled against ImageMagick version ..." at every start of the
 * PHP CLI), so the output is read again from the first line that starts with "{" if it is no JSON as a whole.
 */
final class ComposerJson
{
    /**
     * @return array<mixed>|null null if the output holds no JSON object
     */
    public static function decode(string $output): ?array
    {
        $data = json_decode($output, true);
        if (\is_array($data)) {
            return $data;
        }

        if (1 !== preg_match('/^\{/m', $output, $match, \PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $data = json_decode(substr($output, $match[0][1]), true);

        return \is_array($data) ? $data : null;
    }
}
