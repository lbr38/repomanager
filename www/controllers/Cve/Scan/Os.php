<?php

namespace Controllers\Cve\Scan;

/**
 *  Operating system of a host as known by the vulnerability scanner (Trivy v0.77.0): OS family and version
 *  The packages of a host can only be scanned if Trivy has vulnerability data for its OS family
 */
class Os
{
    // os-release ID => Trivy OS family (Trivy reads the same os-release ID, and Debian from /etc/debian_version)
    // Not supported by Trivy: Fedora, CentOS Stream (ID 'centos' too, told apart by its name)
    private const FAMILIES = [
        'debian'    => 'debian',
        'ubuntu'    => 'ubuntu',
        'rhel'      => 'redhat',
        'centos'    => 'centos',
        'rocky'     => 'rocky',
        'almalinux' => 'alma',
        'ol'        => 'oracle'
    ];

    // OS name sent by linupdate < 3.18.0 (no os-release fields) => Trivy OS family
    private const LEGACY_NAMES = [
        'Debian GNU/Linux'         => 'debian',
        'Debian'                   => 'debian',
        'Ubuntu'                   => 'ubuntu',
        'Kubuntu'                  => 'ubuntu',
        'Xubuntu'                  => 'ubuntu',
        'Red Hat Enterprise Linux' => 'redhat',
        'CentOS Linux'             => 'centos',
        'Rocky Linux'              => 'rocky',
        'RockyLinux'               => 'rocky',
        'AlmaLinux'                => 'alma',
        'Alma Linux'               => 'alma',
        'Oracle Linux Server'      => 'oracle'
    ];

    // Codenames of the Ubuntu and Debian releases: a derivative distribution (e.g. Linux Mint) is scanned as the release it is based on
    private const UBUNTU_CODENAMES = [
        'trusty'   => '14.04',
        'xenial'   => '16.04',
        'bionic'   => '18.04',
        'focal'    => '20.04',
        'jammy'    => '22.04',
        'kinetic'  => '22.10',
        'lunar'    => '23.04',
        'mantic'   => '23.10',
        'noble'    => '24.04',
        'oracular' => '24.10',
        'plucky'   => '25.04',
        'questing' => '25.10',
        'resolute' => '26.04'
    ];

    private const DEBIAN_CODENAMES = [
        'jessie'   => '8',
        'stretch'  => '9',
        'buster'   => '10',
        'bullseye' => '11',
        'bookworm' => '12',
        'trixie'   => '13'
    ];

    /**
     *  Return the OS of a host (row of the hosts table) for the vulnerability scanner:
     *  - family: Trivy OS family, empty if the OS is not supported
     *  - version: OS version as Trivy uses it, the major version except for Ubuntu (e.g. 12, 9, 24.04): the hosts of the same
     *    major version share their packages and their scan results
     *  - derivative: os-release ID of a derivative distribution scanned as the release it is based on (e.g. linuxmint), empty otherwise
     */
    public static function get(array $host) : array
    {
        $unsupported = ['family' => '', 'version' => '', 'derivative' => ''];
        $osRelease = json_decode((string) ($host['Os_release'] ?? ''), true);

        // CentOS Stream has the same os-release ID as CentOS Linux, but Trivy has no vulnerability data for it
        if (($host['Os'] ?? '') == 'CentOS Stream') {
            return $unsupported;
        }

        // linupdate < 3.18.0: OS name and version only
        if (!is_array($osRelease) or empty($osRelease['id'])) {
            $family = self::LEGACY_NAMES[$host['Os'] ?? ''] ?? '';
            $version = (string) ($host['Os_version'] ?? '');

            if ($family === '' or $version === '') {
                return $unsupported;
            }

            return ['family' => $family, 'version' => self::trivyVersion($family, $version), 'derivative' => ''];
        }

        $id = $osRelease['id'];
        $idLike = explode(' ', $osRelease['id_like'] ?? '');

        if (isset(self::FAMILIES[$id])) {
            $os = ['family' => self::FAMILIES[$id], 'version' => $osRelease['version_id'] ?? '', 'derivative' => ''];
        } elseif (isset(self::UBUNTU_CODENAMES[$osRelease['ubuntu_codename'] ?? ''])) {
            // Derivative of Ubuntu (e.g. Linux Mint, Pop!_OS)
            $os = ['family' => 'ubuntu', 'version' => self::UBUNTU_CODENAMES[$osRelease['ubuntu_codename']], 'derivative' => $id];
        } elseif (isset(self::DEBIAN_CODENAMES[$osRelease['debian_codename'] ?? ''])) {
            // Derivative of Debian giving its Debian codename (e.g. LMDE)
            $os = ['family' => 'debian', 'version' => self::DEBIAN_CODENAMES[$osRelease['debian_codename']], 'derivative' => $id];
        } elseif (in_array('debian', $idLike) and isset(self::DEBIAN_CODENAMES[$osRelease['version_codename'] ?? ''])) {
            // Derivative of Debian using the Debian codename (e.g. Raspbian)
            $os = ['family' => 'debian', 'version' => self::DEBIAN_CODENAMES[$osRelease['version_codename']], 'derivative' => $id];
        } else {
            return $unsupported;
        }

        // A release without version (e.g. Debian testing) cannot be scanned
        if ($os['version'] === '') {
            return $unsupported;
        }

        $os['version'] = self::trivyVersion($os['family'], $os['version']);

        return $os;
    }

    /**
     *  Return an OS version as Trivy uses it: the major version, except for Ubuntu (XX.YY)
     */
    private static function trivyVersion(string $family, string $version) : string
    {
        $parts = explode('.', $version);

        if ($family == 'ubuntu') {
            return implode('.', array_slice($parts, 0, 2));
        }

        return $parts[0];
    }

    /**
     *  Return the type of the packages of an OS family: deb or rpm
     */
    public static function packageType(string $family) : string
    {
        return in_array($family, ['debian', 'ubuntu']) ? 'deb' : 'rpm';
    }
}
