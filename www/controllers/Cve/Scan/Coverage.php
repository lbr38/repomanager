<?php

namespace Controllers\Cve\Scan;

/**
 *  How completely the packages of a host can be scanned for vulnerabilities, from its OS and the format of its inventory
 *  End of life OS are only known from the scan results (Trivy)
 */
class Coverage
{
    // All the packages from the official repositories are scanned
    public const FULL = 'full';
    // Inventory sent by linupdate < 3.18.0 on a Red Hat based OS: the packages of a module (no modularity label) are not scanned,
    // and the packages excluded in dnf.conf are missing from the inventory
    public const PARTIAL = 'partial';
    // Inventory sent by linupdate < 3.18.0 on a Debian based OS: packages are scanned by their source package, unknown in this format
    public const AGENT_UPGRADE = 'agent-upgrade';
    // OS not supported by the vulnerability scanner (e.g. Fedora, CentOS Stream, unknown distribution or version)
    public const UNSUPPORTED_OS = 'unsupported-os';
    // No inventory received from the host since Repomanager 6.5.0
    public const NO_INVENTORY = 'no-inventory';

    /**
     *  Return the coverage of a host (row of the hosts table), from the information of its current inventory (see Inventory::getInfo())
     */
    public static function get(array $host, array $inventoryInfo) : string
    {
        if (empty($inventoryInfo['Format'])) {
            return self::NO_INVENTORY;
        }

        $os = Os::get($host);

        if ($inventoryInfo['Format'] == 'legacy') {
            // The OS of a Debian based host is only known for sure from the os-release fields sent by linupdate >= 3.18.0
            if (($host['Os_family'] ?? '') == 'Debian') {
                return self::AGENT_UPGRADE;
            }

            return $os['family'] === '' ? self::UNSUPPORTED_OS : self::PARTIAL;
        }

        return $os['family'] === '' ? self::UNSUPPORTED_OS : self::FULL;
    }
}
