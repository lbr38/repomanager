<?php

namespace Controllers\Utils;

class Convert
{
    /**
     *  Converts a string to a boolean
     *  Possible return values:
     *   Returns TRUE for "1", "true", "on" and "yes"
     *   Returns FALSE for "0", "false", "off" and "no"
     *   Returns NULL on failure if FILTER_NULL_ON_FAILURE is set
     */
    public static function toBool(string $string): bool|null
    {
        return filter_var($string, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    /**
     *  Converts a boolean to a string
     */
    public static function toString(bool $bool): string
    {
        return $bool ? 'true' : 'false';
    }

    /**
     *  Converts a relative file path (e.g. read from a repository metadata file) to its URL form, to be appended to a source URL
     *  Each segment is percent-encoded (RFC 3986) and the '/' separators are kept: some servers reject a URL containing
     *  a character that is not encoded (e.g. '^' in RPM packages versions, see https://github.com/lbr38/repomanager/issues/197)
     */
    public static function toUrlPath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     *  Converts a microtime to a time format
     */
    public static function microtimeToTime(string $microtime): string
    {
        return date('H:i:s', $microtime);
    }

    /**
     *  Converts a microtime duration to a human readable format HHhMMmSSs
     */
    public static function microtimeToHuman(string $duration): string
    {
        $time = '';
        $hours = (int)($duration/60/60);
        $minutes = (int)($duration/60)-$hours*60;
        $seconds = (int)$duration-$hours*60*60-$minutes*60;

        if (!empty($hours)) {
            $time = strval($hours) . 'h';
        }
        if (!empty($minutes)) {
            $time .= strval($minutes) . 'm';
        }
        if (!empty($seconds)) {
            $time .= $seconds . 's';
        }

        if (empty($time)) {
            $time = '0s';
        }

        return $time;
    }

    /**
     *  Convert bytes size to the most suitable human readable format (B, K, M, G...)
     *  Rounded to the nearest, with one decimal below 10 (e.g. 2.4G, 15G)
     */
    public static function sizeToHuman($bytes): string
    {
        $units = ['B', 'K', 'M', 'G', 'T', 'P'];
        $value = (float) $bytes;
        $unit = 0;

        // Switch to the next unit from 1000, to never print more than 3 digits (e.g. 1G instead of 1010M)
        while (round($value) >= 1000 and $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return round($value, $value < 10 ? 1 : 0) . $units[$unit];
    }
}
