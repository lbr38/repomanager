<?php

namespace Controllers\Cve\Scan;

/**
 *  Comparison of package versions, with the algorithms of dpkg (deb) and rpm (same results as `dpkg --compare-versions`
 *  and rpm's labelCompare), used to tell if a version available on a host fixes a vulnerability
 */
class Version
{
    /**
     *  Compare two versions of a format (deb or rpm): return < 0 if a is lower than b, 0 if they are equal, > 0 if a is greater
     */
    public static function compare(string $format, string $a, string $b) : int
    {
        return $format == 'deb' ? self::compareDeb($a, $b) : self::compareRpm($a, $b);
    }

    /**
     *  Compare two deb versions ([epoch:]upstream[-revision]), as dpkg does
     */
    public static function compareDeb(string $a, string $b) : int
    {
        [$epochA, $upstreamA, $revisionA] = self::splitDeb($a);
        [$epochB, $upstreamB, $revisionB] = self::splitDeb($b);

        if ($epochA != $epochB) {
            return $epochA <=> $epochB;
        }

        $result = self::verrevcmp($upstreamA, $upstreamB);

        return $result != 0 ? $result : self::verrevcmp($revisionA, $revisionB);
    }

    /**
     *  Compare two rpm versions ([epoch:]version[-release]), as rpm does (epoch, then version and release with rpmvercmp)
     */
    public static function compareRpm(string $a, string $b) : int
    {
        [$epochA, $versionA, $releaseA] = self::splitRpm($a);
        [$epochB, $versionB, $releaseB] = self::splitRpm($b);

        if ($epochA != $epochB) {
            return $epochA <=> $epochB;
        }

        $result = self::rpmvercmp($versionA, $versionB);

        // A missing release matches any release (e.g. a fixed version given without release)
        if ($result != 0 or $releaseA === '' or $releaseB === '') {
            return $result;
        }

        return self::rpmvercmp($releaseA, $releaseB);
    }

    /**
     *  Return the epoch (0 if none), the upstream version and the revision ('' if none) of a deb version
     */
    private static function splitDeb(string $version) : array
    {
        $epoch = 0;
        $colon = strpos($version, ':');

        if ($colon !== false) {
            $epoch = (int) substr($version, 0, $colon);
            $version = substr($version, $colon + 1);
        }

        $hyphen = strrpos($version, '-');

        if ($hyphen === false) {
            return [$epoch, $version, ''];
        }

        return [$epoch, substr($version, 0, $hyphen), substr($version, $hyphen + 1)];
    }

    /**
     *  Return the epoch (0 if none), the version and the release ('' if none) of a rpm version
     */
    private static function splitRpm(string $version) : array
    {
        $epoch = 0;
        $colon = strpos($version, ':');

        if ($colon !== false) {
            $epoch = (int) substr($version, 0, $colon);
            $version = substr($version, $colon + 1);
        }

        $hyphen = strrpos($version, '-');

        if ($hyphen === false) {
            return [$epoch, $version, ''];
        }

        return [$epoch, substr($version, 0, $hyphen), substr($version, $hyphen + 1)];
    }

    /**
     *  Order of a character in a deb version (dpkg): '~' before the end of the string, before letters, before the other characters
     */
    private static function order(string $char) : int
    {
        if ($char === '') {
            return 0;
        }

        if (ctype_digit($char)) {
            return 0;
        }

        if (ctype_alpha($char)) {
            return ord($char);
        }

        if ($char == '~') {
            return -1;
        }

        return ord($char) + 256;
    }

    /**
     *  Compare two parts of a deb version (dpkg's verrevcmp): non digit parts by character order, digit parts by value
     */
    private static function verrevcmp(string $a, string $b) : int
    {
        $i = 0;
        $j = 0;
        $lengthA = strlen($a);
        $lengthB = strlen($b);

        while ($i < $lengthA or $j < $lengthB) {
            $firstDiff = 0;

            while (($i < $lengthA and !ctype_digit($a[$i])) or ($j < $lengthB and !ctype_digit($b[$j]))) {
                $orderA = self::order($a[$i] ?? '');
                $orderB = self::order($b[$j] ?? '');

                if ($orderA != $orderB) {
                    return $orderA - $orderB;
                }

                $i++;
                $j++;
            }

            while ($i < $lengthA and $a[$i] == '0') {
                $i++;
            }

            while ($j < $lengthB and $b[$j] == '0') {
                $j++;
            }

            while ($i < $lengthA and $j < $lengthB and ctype_digit($a[$i]) and ctype_digit($b[$j])) {
                if ($firstDiff == 0) {
                    $firstDiff = ord($a[$i]) - ord($b[$j]);
                }

                $i++;
                $j++;
            }

            if ($i < $lengthA and ctype_digit($a[$i])) {
                return 1;
            }

            if ($j < $lengthB and ctype_digit($b[$j])) {
                return -1;
            }

            if ($firstDiff != 0) {
                return $firstDiff;
            }
        }

        return 0;
    }

    /**
     *  Compare two parts of a rpm version (rpm's rpmvercmp): alphabetic and numeric segments, '~' sorts before everything,
     *  '^' after the base version
     */
    private static function rpmvercmp(string $a, string $b) : int
    {
        if ($a === $b) {
            return 0;
        }

        $i = 0;
        $j = 0;
        $lengthA = strlen($a);
        $lengthB = strlen($b);

        while ($i < $lengthA or $j < $lengthB) {
            while ($i < $lengthA and !ctype_alnum($a[$i]) and $a[$i] != '~' and $a[$i] != '^') {
                $i++;
            }

            while ($j < $lengthB and !ctype_alnum($b[$j]) and $b[$j] != '~' and $b[$j] != '^') {
                $j++;
            }

            // Tilde: sorts before everything else
            if (($a[$i] ?? '') == '~' or ($b[$j] ?? '') == '~') {
                if (($a[$i] ?? '') != '~') {
                    return 1;
                }

                if (($b[$j] ?? '') != '~') {
                    return -1;
                }

                $i++;
                $j++;
                continue;
            }

            // Caret: like the tilde, except that the end of a string (base version) sorts before it
            if (($a[$i] ?? '') == '^' or ($b[$j] ?? '') == '^') {
                if ($i >= $lengthA) {
                    return -1;
                }

                if ($j >= $lengthB) {
                    return 1;
                }

                if ($a[$i] != '^') {
                    return 1;
                }

                if ($b[$j] != '^') {
                    return -1;
                }

                $i++;
                $j++;
                continue;
            }

            if ($i >= $lengthA or $j >= $lengthB) {
                break;
            }

            // First segment, completely numeric or completely alphabetic
            $startA = $i;
            $startB = $j;
            $numeric = ctype_digit($a[$i]);

            if ($numeric) {
                while ($i < $lengthA and ctype_digit($a[$i])) {
                    $i++;
                }

                while ($j < $lengthB and ctype_digit($b[$j])) {
                    $j++;
                }
            } else {
                while ($i < $lengthA and ctype_alpha($a[$i])) {
                    $i++;
                }

                while ($j < $lengthB and ctype_alpha($b[$j])) {
                    $j++;
                }
            }

            // Segments of different types: numeric segments are newer than alphabetic ones
            if ($startB == $j) {
                return $numeric ? 1 : -1;
            }

            $segmentA = substr($a, $startA, $i - $startA);
            $segmentB = substr($b, $startB, $j - $startB);

            if ($numeric) {
                $segmentA = ltrim($segmentA, '0');
                $segmentB = ltrim($segmentB, '0');

                // The number with more digits is greater
                if (strlen($segmentA) != strlen($segmentB)) {
                    return strlen($segmentA) <=> strlen($segmentB);
                }
            }

            $result = strcmp($segmentA, $segmentB);

            if ($result != 0) {
                return $result < 0 ? -1 : 1;
            }
        }

        if ($i >= $lengthA and $j >= $lengthB) {
            return 0;
        }

        // The version with characters left is greater
        return $i >= $lengthA ? -1 : 1;
    }
}
