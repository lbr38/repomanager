<?php

namespace Controllers\Cve\Scan;

/**
 *  Package of a host inventory as it is scanned for vulnerabilities
 */
class Package
{
    /**
     *  Return the package to scan from a package of a host inventory (row of packages_inventory), null if it is not scanned:
     *  - package from a third-party repository: the vulnerability data of the distribution does not apply to it (Trivy ignores it)
     *  - package of a module without its modularity label (rpm, sent by linupdate < 3.18.0): it would be matched against
     *    the non-modular package of the same name (missed vulnerabilities and false positives)
     *  OS of the host as given by Os::get(), format of the inventory (full or legacy)
     *  The package is identified by a hash of its fields: the hosts having the same package share it and its scan results
     */
    public static function get(array $package, array $os, string $format) : array|null
    {
        $packageType = Os::packageType($os['family']);

        if (RepositoryClass::get($package, $packageType, $format) == RepositoryClass::THIRD_PARTY) {
            return null;
        }

        if ($packageType == 'rpm' and $package['Modularity_label'] === '' and preg_match('/\.module[+_]el/', $package['Version'])) {
            return null;
        }

        $scanned = [
            'Os_family'        => $os['family'],
            'Os_version'       => $os['version'],
            'Name'             => (string) $package['Name'],
            'Arch'             => (string) $package['Arch'],
            'Version'          => (string) $package['Version'],
            'Source_name'      => (string) $package['Source_name'],
            'Source_version'   => (string) $package['Source_version'],
            'Modularity_label' => (string) $package['Modularity_label']
        ];

        $scanned['Hash'] = sha1(json_encode(array_values($scanned)));

        return $scanned;
    }
}
