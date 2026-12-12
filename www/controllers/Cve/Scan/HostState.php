<?php

namespace Controllers\Cve\Scan;

/**
 *  State of the vulnerabilities of a host, from its packages, the updates available in its repositories and its running kernel:
 *  - UPDATE: the vulnerability is fixed by the updates available in the repositories of the host
 *  - PENDING: the distribution has fixed it, but the fix is not in the repositories of the host yet (e.g. a mirror not updated)
 *  - REBOOT: it only affects the running kernel, a newer kernel fixing it is installed: the host must be rebooted on it
 *  - NOT_RUNNING: it only affects kernels installed but not running
 *
 *  Kernel: the packages built from the kernel source (e.g. linux-headers-*, linux-libc-dev, kernel-core, kernel-tools) of the
 *  version of an installed kernel belong to this kernel. The running kernel is the kernel image package of the running kernel
 *  release (uname -r). Without it (e.g. kernel removed while running, container), no kernel state is given.
 *
 *  Versions available: deb versions are compared in the terms of the vulnerability data, the version of the source package:
 *  the version available of a package is converted as its installed version is (epoch of the binary package, binNMU suffix).
 *
 *  Updates fixing a vulnerability (UPDATE): the updates of the packages affected, or for a vulnerability of the kernel, the
 *  updates of the kernel packages to a kernel version fixing it (e.g. linux-image-amd64, kernel-core, linux-libc-dev).
 */
class HostState
{
    public const UPDATE = 'update';
    public const PENDING = 'pending';
    public const REBOOT = 'reboot';
    public const NOT_RUNNING = 'not-running';

    // Kernel image packages, the running kernel is one of them
    private const DEB_KERNEL_IMAGE = '/^linux-image-(?:unsigned-)?\d/';
    private const RPM_KERNEL_IMAGE = '/^kernel(?:-uek)?(?:-(?:rt|debug|64k|zfcpdump))*(?:-core)?$/';
    // deb packages of a single kernel version (e.g. linux-headers-6.1.0-41-amd64): a newer kernel is another package
    private const DEB_KERNEL_VERSION_PACKAGE = '/-\d+\.\d+(?:\.\d+)?-\d+/';
    // Architecture suffix of the versions available on rpm hosts (%{version}-%{release}.%{arch})
    private const RPM_ARCH = '/\.(?:x86_64|noarch|aarch64|i686|i386|ppc64le|ppc64|s390x|armv7hl|riscv64)$/';

    private $format;
    private $packages;
    private $available;
    private $kernelVersions = [];
    private $runningKernel = null;
    private $newestKernel = null;
    private $kernelUpdate = null;
    private $kernelAvailable = [];

    /**
     *  Format: deb or rpm. Kernel: running kernel release (uname -r), empty if unknown
     *  Packages of the host scanned: package Id => Name, Arch, Version, Source_name, Source_version
     *  Available: updates available in the repositories of the host, package name => version (as sent by the host)
     */
    public function __construct(string $format, string $kernel, array $packages, array $available)
    {
        $this->format = $format;
        $this->packages = $packages;
        $this->available = $available;

        $this->setKernel($kernel);
    }

    /**
     *  Return the state of the vulnerabilities of the host having one: vulnerability Id => State, Version (the version of the
     *  updates fixing it, or of the kernel to reboot on), Packages (UPDATE: names of the packages whose update fixes it)
     *  Matches: vulnerabilities found in the packages of the host (Id_package, Vulnerability_id, Status, Fixed_version)
     */
    public function get(array $matches) : array
    {
        $vulnerabilities = [];
        $states = [];

        foreach ($matches as $match) {
            if (isset($this->packages[$match['Id_package']])) {
                $vulnerabilities[$match['Vulnerability_id']][] = $match;
            }
        }

        foreach ($vulnerabilities as $vulnerabilityId => $vulnerabilityMatches) {
            $state = $this->getState($vulnerabilityMatches);

            if ($state !== null) {
                $states[$vulnerabilityId] = $state;
            }
        }

        return $states;
    }

    /**
     *  Return the Ids of the packages of the installed kernels not running (empty if the running kernel is unknown)
     */
    public function notRunning() : array
    {
        $ids = [];

        if ($this->runningKernel === null) {
            return $ids;
        }

        foreach ($this->packages as $id => $package) {
            $kernelVersion = $this->kernelVersion($package);

            if ($kernelVersion !== null and $kernelVersion !== $this->runningKernel) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     *  Return the state of a vulnerability from its matches with the packages of the host, null if none applies
     */
    private function getState(array $matches) : array|null
    {
        $kernelMatches = [];
        $otherMatches = [];

        foreach ($matches as $match) {
            $package = $this->packages[$match['Id_package']];

            if ($this->kernelVersion($package) !== null) {
                $kernelMatches[] = $match;
            } else {
                $otherMatches[] = $match;
            }
        }

        // Vulnerability of the kernel only (with a known running kernel)
        if ($this->runningKernel !== null and empty($otherMatches)) {
            $affectedKernels = [];

            foreach ($kernelMatches as $match) {
                $affectedKernels[$this->kernelVersion($this->packages[$match['Id_package']])] = true;
            }

            if (!isset($affectedKernels[$this->runningKernel])) {
                return ['State' => self::NOT_RUNNING, 'Version' => '', 'Packages' => []];
            }

            if (Version::compare($this->format, $this->newestKernel, $this->runningKernel) > 0 and !isset($affectedKernels[$this->newestKernel])) {
                return ['State' => self::REBOOT, 'Version' => $this->newestKernel, 'Packages' => []];
            }
        }

        // Packages to update: the kernel packages of the running kernel only (the others are not used)
        $relevantMatches = $otherMatches;

        foreach ($kernelMatches as $match) {
            if ($this->runningKernel === null or $this->kernelVersion($this->packages[$match['Id_package']]) === $this->runningKernel) {
                $relevantMatches[] = $match;
            }
        }

        if (empty($relevantMatches)) {
            return null;
        }

        $versions = [];
        $packages = [];
        $unknown = false;

        foreach ($relevantMatches as $match) {
            if ($match['Status'] != 'fixed') {
                return null;
            }

            $fix = $this->fixedBy($this->packages[$match['Id_package']], (string) $match['Fixed_version']);

            if ($fix === false) {
                return ['State' => self::PENDING, 'Version' => '', 'Packages' => []];
            }

            if ($fix === null) {
                $unknown = true;
                continue;
            }

            $versions[$fix['Version']] = true;

            foreach ($fix['Packages'] as $name) {
                $packages[$name] = true;
            }
        }

        if ($unknown) {
            return null;
        }

        return ['State' => self::UPDATE, 'Version' => implode(', ', array_keys($versions)), 'Packages' => array_keys($packages)];
    }

    /**
     *  Return the update of a package fixing a vulnerability (fixed version(s) given by the distribution): the version available
     *  (Version) and the names of the packages to update (Packages: the package, or the kernel packages updated to a version
     *  fixing it), false if the repositories of the host have no update fixing it, null if it cannot be told
     */
    private function fixedBy(array $package, string $fixedVersion) : array|false|null
    {
        $kernelVersion = $this->kernelVersion($package);

        // Kernel package: fixed by a newer kernel (another package for most deb packages, see setKernel())
        if ($kernelVersion !== null) {
            if ($this->kernelUpdate === null) {
                return null;
            }

            $threshold = $this->threshold($fixedVersion, $kernelVersion);

            // No threshold, or the fixed kernel is already installed (the running kernel is unknown or other packages are affected)
            if ($threshold === null or Version::compare($this->format, (string) $this->newestKernel, $threshold) >= 0) {
                return null;
            }

            if ($this->kernelUpdate === '' or Version::compare($this->format, $this->kernelUpdate, $threshold) < 0) {
                return false;
            }

            $packages = [];

            foreach ($this->kernelAvailable as $name => $version) {
                if (Version::compare($this->format, $version, $threshold) >= 0) {
                    $packages[] = (string) $name;
                }
            }

            return ['Version' => $this->kernelUpdate, 'Packages' => $packages];
        }

        if (!isset($this->available[$package['Name']])) {
            return false;
        }

        $available = (string) $this->available[$package['Name']];

        if ($this->format == 'deb') {
            $installed = $package['Source_version'] !== '' ? (string) $package['Source_version'] : (string) $package['Version'];
            $converted = self::toSourceVersion((string) $package['Version'], $installed, $available);
        } else {
            $installed = (string) $package['Version'];
            $converted = $this->toRpmVersion($installed, $available);
        }

        $threshold = $this->threshold($fixedVersion, $installed);

        if ($converted === null or $threshold === null) {
            return null;
        }

        return Version::compare($this->format, $converted, $threshold) >= 0 ? ['Version' => $available, 'Packages' => [(string) $package['Name']]] : false;
    }

    /**
     *  Return the version fixing a vulnerability for an installed version: the lowest of the fixed versions given (e.g. one per
     *  branch) greater than the installed one, null if none is
     */
    private function threshold(string $fixedVersion, string $installed) : string|null
    {
        $threshold = null;

        foreach (array_filter(array_map('trim', explode(',', $fixedVersion)), 'strlen') as $version) {
            if (Version::compare($this->format, $version, $installed) > 0 and ($threshold === null or Version::compare($this->format, $version, $threshold) < 0)) {
                $threshold = $version;
            }
        }

        return $threshold;
    }

    /**
     *  Return the version of the source package of a deb version available, converted as the installed version of the package
     *  is to its source version: identical, without the epoch of the binary package, without the binNMU suffix (+bN)
     *  Null if the installed version is not one of these
     */
    public static function toSourceVersion(string $installed, string $source, string $available) : string|null
    {
        $conversions = [
            fn ($version) => $version,
            fn ($version) => preg_replace('/^\d+:/', '', $version),
            fn ($version) => preg_replace('/\+b\d+$/', '', $version),
            fn ($version) => preg_replace(['/^\d+:/', '/\+b\d+$/'], '', $version)
        ];

        foreach ($conversions as $conversion) {
            if ($conversion($installed) === $source) {
                return $conversion($available);
            }
        }

        return null;
    }

    /**
     *  Return a rpm version available ('version-release.arch') as an installed version ('[epoch:]version-release'): without its
     *  architecture, with the epoch of the installed version (the versions available are given without it)
     */
    private function toRpmVersion(string $installed, string $available) : string
    {
        $available = preg_replace(self::RPM_ARCH, '', $available);

        if (!str_contains($available, ':') and preg_match('/^(\d+):/', $installed, $epoch)) {
            $available = $epoch[1] . ':' . $available;
        }

        return $available;
    }

    /**
     *  Return the version of the kernel a package belongs to (built from the kernel source, of the version of an installed kernel),
     *  null if it does not belong to a kernel
     */
    private function kernelVersion(array $package) : string|null
    {
        $source = $package['Source_name'] !== '' ? (string) $package['Source_name'] : (string) $package['Name'];

        if (!str_starts_with($source, $this->format == 'deb' ? 'linux' : 'kernel')) {
            return null;
        }

        $version = $this->format == 'deb' ? (string) $package['Version'] : (string) preg_replace('/^\d+:/', '', $package['Version']);

        if (isset($this->kernelVersions[$version])) {
            return $version;
        }

        // deb tools of their own version built from the kernel source, suffixed with the kernel version (e.g. bpftool 7.7.0+7.0.0-44.44)
        if ($this->format == 'deb' and preg_match('/\+([^+]+)$/', $version, $kernel) and isset($this->kernelVersions[$kernel[1]])) {
            return $kernel[1];
        }

        return null;
    }

    /**
     *  Set the installed kernels (versions of the kernel image packages), the running and newest ones, and the version of the
     *  kernel update available: the highest version available of the kernel packages ('' if none), null if it cannot be told
     *  (deb: when the only kernel packages are packages of a single kernel version, a newer kernel is not their update)
     *  The kernel version available of each kernel package having an update is kept (kernelAvailable)
     */
    private function setKernel(string $kernel) : void
    {
        $runningPackages = ['linux-image-' . $kernel, 'linux-image-unsigned-' . $kernel, 'linux-image-' . $kernel . '-unsigned'];

        foreach ($this->packages as $package) {
            $name = (string) $package['Name'];

            if ($this->format == 'deb') {
                if (!preg_match(self::DEB_KERNEL_IMAGE, $name)) {
                    continue;
                }

                $version = (string) $package['Version'];
                $running = in_array($name, $runningPackages, true);
            } else {
                if (!preg_match(self::RPM_KERNEL_IMAGE, $name)) {
                    continue;
                }

                $version = (string) preg_replace('/^\d+:/', '', $package['Version']);
                $release = $version . '.' . $package['Arch'];
                $running = ($kernel === $release or str_starts_with($kernel, $release . '+'));
            }

            $this->kernelVersions[$version] = true;

            if ($kernel !== '' and $running) {
                $this->runningKernel = $version;
            }

            if ($this->newestKernel === null or Version::compare($this->format, $version, $this->newestKernel) > 0) {
                $this->newestKernel = $version;
            }
        }

        $known = false;

        foreach ($this->packages as $package) {
            if ($this->kernelVersion($package) === null) {
                continue;
            }

            if ($this->format == 'rpm' or !preg_match(self::DEB_KERNEL_VERSION_PACKAGE, (string) $package['Name'])) {
                $known = true;
            }

            if (!isset($this->available[$package['Name']])) {
                continue;
            }

            $version = (string) $this->available[$package['Name']];

            if ($this->format == 'rpm') {
                $version = (string) preg_replace([self::RPM_ARCH, '/^\d+:/'], '', $version);

            // Version suffixed with the kernel version (see kernelVersion())
            } elseif ($package['Version'] !== $this->kernelVersion($package)) {
                if (!preg_match('/\+([^+]+)$/', $version, $kernel)) {
                    continue;
                }

                $version = $kernel[1];
            }

            $this->kernelAvailable[(string) $package['Name']] = $version;

            if ($this->kernelUpdate === null or $this->kernelUpdate === '' or Version::compare($this->format, $version, $this->kernelUpdate) > 0) {
                $this->kernelUpdate = $version;
            }
        }

        if ($this->kernelUpdate === null and $known) {
            $this->kernelUpdate = '';
        }
    }
}
