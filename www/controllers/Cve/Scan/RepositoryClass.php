<?php

namespace Controllers\Cve\Scan;

/**
 *  Class of the repository a package comes from, determined as Trivy does when it scans a system itself:
 *  Trivy does not scan the packages of third-party repositories, the vulnerability data of the distribution does not apply to them
 *  Rules of Trivy v0.77.0: pkg/fanal/analyzer/pkg/rpm/rpm.go (osVendors) and pkg/fanal/analyzer/pkg/dpkg/dpkg.go (thirdPartyMaintainer*)
 */
class RepositoryClass
{
    public const OFFICIAL = 'official';
    public const THIRD_PARTY = 'third-party';
    // Not known (inventory sent by linupdate < 3.18.0, without vendor nor maintainer): the package is scanned
    public const UNKNOWN = '';

    // rpm: official vendors (prefixes of the Vendor tag), any other vendor is a third-party one
    private const RPM_OFFICIAL_VENDORS = [
        'Amazon Linux',
        'Amazon.com',
        'CentOS',
        'Fedora Project',
        'Oracle America',
        'Red Hat',
        'AlmaLinux',
        'CloudLinux',
        'VMware',
        'SUSE',
        'openSUSE',
        'Microsoft Corporation',
        'Rocky'
    ];

    // deb: third-party maintainers, exact values then substrings of the Maintainer field, any other maintainer is an official one
    private const DEB_THIRD_PARTY_MAINTAINERS_EXACT = [
        'GitHub',
        'HashiCorp'
    ];

    private const DEB_THIRD_PARTY_MAINTAINERS = [
        'support@docker.com',
        '@nvidia.com',
        'Google Cloud CLI Authors',
        'sapmachine@sap.com',
        '@hashicorp.com',
        '@microsoft.com',
        '@mongodb.com',
        'developers@lists.mariadb.org',
        'dev@couchdb.apache.org',
        'info@elastic.co',
        'nginx-packaging@f5.com',
        '@konghq.com',
        '@cloudflare.com',
        'support@influxdb.com',
        'support@gitlab.com',
        'contact@grafana.com',
        '@datadoghq.com',
        '@nodesource.com',
        'info@tailscale.com',
        '@openrobotics.org',
        '@osrfoundation.org'
    ];

    /**
     *  Return the repository class of a package of an inventory (row of packages_inventory)
     *  Package type of the host OS (deb or rpm, see Os::packageType()), format of the inventory (full or legacy)
     */
    public static function get(array $package, string $packageType, string $format) : string
    {
        if ($format != 'full') {
            return self::UNKNOWN;
        }

        if ($packageType == 'rpm') {
            $vendor = (string) ($package['Vendor'] ?? '');

            // Official Amazon Linux packages may have no vendor: they are recognized from their release
            if ($vendor === '') {
                $release = substr(strrchr((string) ($package['Version'] ?? ''), '-') ?: '', 1);

                return str_contains($release, 'amzn') ? self::OFFICIAL : self::THIRD_PARTY;
            }

            foreach (self::RPM_OFFICIAL_VENDORS as $officialVendor) {
                if (str_starts_with($vendor, $officialVendor)) {
                    return self::OFFICIAL;
                }
            }

            return self::THIRD_PARTY;
        }

        $maintainer = (string) ($package['Maintainer'] ?? '');

        if (in_array($maintainer, self::DEB_THIRD_PARTY_MAINTAINERS_EXACT, true)) {
            return self::THIRD_PARTY;
        }

        foreach (self::DEB_THIRD_PARTY_MAINTAINERS as $pattern) {
            if (str_contains($maintainer, $pattern)) {
                return self::THIRD_PARTY;
            }
        }

        return self::OFFICIAL;
    }
}
