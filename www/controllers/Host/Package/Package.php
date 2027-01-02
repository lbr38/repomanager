<?php

namespace Controllers\Host\Package;

use Exception;
use Throwable;
use Controllers\Cve\Scan\Version;
use Controllers\Utils\Validate;

class Package
{
    private $hostId;
    private $model;

    /**
     *  Event model: to save the packages of an event in the same transaction as the event
     */
    public function __construct(int $hostId, \Models\Host\Package\Event|null $eventModel = null)
    {
        $this->hostId = $hostId;
        $this->model = new \Models\Host\Package\Package($hostId);

        if ($eventModel !== null) {
            $this->model->useConnection($eventModel);
        }
    }

    /**
     *  Get packages by date and state
     */
    public function getByDate(string $date, string|null $state = null): array
    {
        return $this->model->getByDate($date, $state);
    }

    /**
     *  Return package Id in database, based on its name and version
     */
    private function getIdByNameVersion(string $name, string $version = ''): int|bool
    {
        return $this->model->getIdByNameVersion($name, $version);
    }

    /**
     *  Return an array with all the information about a package
     */
    public function getPackageInfo(string $packageId): array
    {
        return $this->model->getPackageInfo($packageId);
    }

    /**
     *  Return the list of inventoried packages on the host
     *  Supports optional pagination and search filter
     */
    public function getInventory(string $search = '', bool $withOffset = false, int $offset = 0): array
    {
        return $this->model->getInventory($search, $withOffset, $offset);
    }

    /**
     *  Return the total count of inventoried packages, optionally filtered
     */
    public function countInventory(string $search = ''): int
    {
        return $this->model->countInventory($search);
    }

    /**
     *  Return the list of installed packages on the host
     */
    public function getInstalled(): array
    {
        return $this->model->getInstalled();
    }

    /**
     *  Return the number of installed packages on the host
     */
    public function countInstalled(): int
    {
        return $this->model->countInstalled();
    }

    /**
     *  Return the list of packages available for update on the host
     *  It is possible to add an offset to the request
     */
    public function getAvailable(bool $withOffset = false, int $offset = 0): array
    {
        return $this->model->getAvailable($withOffset, $offset);
    }

    /**
     *  Return latest event date/time where at least one package was upgraded
     */
    public function getLastPackageUpgradeEvent(): array
    {
        return $this->model->getLastPackageUpgradeEvent();
    }

    /**
     *  Return the list of packages from an event and whose package state is defined by $state (installed, upgraded, removed)
     */
    public function getEventPackagesList(int $eventId, string $state): array
    {
        return $this->model->getEventPackagesList($eventId, $state);
    }

    /**
     *  Generate the package details of an event (installed packages, updated packages...) by date and package state
     */
    public function generateDetails(string $date): string
    {
        // Check that the date is valid
        Validate::date($date, 'Y-m-d');

        // Get all packages for the specified date and state
        $packages = $this->getByDate($date);

        ob_start();

        include_once(ROOT . '/views/includes/modals/host/package/event-packages-details.inc.php');

        return ob_get_clean();
    }

    /**
     *  Retrieve the complete history of a package (its installation, its updates, etc...)
     */
    public function generateTimeline(string $packageName): string
    {
        /**
         *  Retrieve the events of the package
         */
        $events = $this->model->generateTimeline($packageName);

        ob_start();

        include_once(ROOT . '/views/includes/modals/host/package/timeline.inc.php');

        return ob_get_clean();
    }

    /**
     *  Retrieve the known vulnerabilities of a package installed (the 10 most severe, and their number), printed from the
     *  number of vulnerabilities of the package:
     *  - in the packages installed: of the version given, as sent by the host
     *  - in the updates available (no version): of the versions installed except the kernels not running, as counted there
     */
    public function generateVulnerabilities(string $packageName, string $packageVersion = ''): string
    {
        if (!\Controllers\Cve\Vulnerability::enabled()) {
            throw new Exception('The vulnerability scan is disabled');
        }

        /**
         *  The package is scanned under its name and version without architecture (e.g. libc6 for libc6:i386, openssl
         *  1:3.0.7-27.el9 for 1:3.0.7-27.el9.x86_64, see Inventory::parse())
         */
        $scannedName = explode(':', $packageName, 2)[0];
        $scannedVersion = null;

        if ($packageVersion !== '') {
            $osFamily = (string) ((new \Controllers\Host\Host())->get($this->hostId)['Os_family'] ?? '');
            $package = Inventory::parse(['name' => $packageName, 'version' => $packageVersion], $osFamily);

            if ($package === null) {
                throw new Exception('Invalid package');
            }

            $scannedName = $package['name'];
            $scannedVersion = $package['version'];
        }

        $vulnerabilities = [];
        $vulnerabilityController = new \Controllers\Cve\Vulnerability();
        $vulnerabilitiesCount = $vulnerabilityController->countByHost($this->hostId, package: $scannedName, version: $scannedVersion);

        if ($vulnerabilitiesCount > 0) {
            $vulnerabilities = $vulnerabilityController->getByHost($this->hostId, package: $scannedName, version: $scannedVersion);
        }

        ob_start();

        include_once(ROOT . '/views/includes/modals/host/package/vulnerabilities.inc.php');

        return ob_get_clean();
    }

    /**
     *  Count the number of packages installed, updated, removed... between two dates (Y-m-d).
     *  Returns an array containing dates => number of packages
     */
    public function countByStatusOverPeriod(string $status, string $dateStart, string $dateEnd): array
    {
        // The packages installed as dependencies are also installed, and the purged ones also removed
        $states = [
            'installed' => ['installed', 'dep-installed'],
            'upgraded'  => ['upgraded'],
            'removed'   => ['removed', 'purged']
        ];

        if (!isset($states[$status])) {
            throw new Exception('invalid status: ' . $status);
        }

        return $this->model->countByStatesOverPeriod($states[$status], $dateStart, $dateEnd);
    }

    /**
     *  Add a new package in database
     */
    private function addPackage(string $name, string $version, string $state, string $type, string $date, string $time, string $eventId = ''): void
    {
        $this->model->addPackage($name, $version, $state, $type, $date, $time, $eventId);
    }

    /**
     *  Delete a package from the available packages list
     */
    private function deletePackageAvailable(string $packageName, string $packageVersion): void
    {
        $this->model->deletePackageAvailable($packageName, $packageVersion);
    }

    /**
     *  Return true if the package exists in database
     */
    private function exists(string $name): bool
    {
        return $this->model->exists($name);
    }

    /**
     *  Add package state in database
     */
    public function setPackageState(string $name, string $version, string $state, string $date, string $time, string $eventId = ''): void
    {
        // Must be read before the package is removed from the available packages list below
        $security = $this->model->getPackageAvailableSecurity($name, $version);

        /**
         *  If the package already exists in database, we update it
         */
        if ($this->exists($name) === true) {
            /**
             *  First we make a copy of the current state of the package in packages_history to keep track.
             *  Retrieving the package Id beforehand
             */
            $packageId = $this->getIdByNameVersion($name);

            /**
             *  Saving the current state
             */
            $this->setPackageHistory($packageId);

            /**
             *  Then we update the package state and its version in the database with the information that has been transmitted
             */
            $this->model->setPackageState($name, $version, $state, $date, $time, $eventId, $security);
        } else {
            /**
             *  If the package does not exist, we add it directly in the specified state (installed, upgraded, removed...)
             */
            $this->model->addPackage($name, $version, $state, 'package', $date, $time, $eventId, $security);
        }

        /**
         *  Finally, if the package and its version were present in packages_available, we remove it
         */
        $this->deletePackageAvailable($name, $version);
    }

    /**
     *  Copy the current state of a package from the packages table to the packages_history table to keep track of this state
     */
    private function setPackageHistory(string $packageId): void
    {
        /**
         *  Retrieving all the information about the package in its current state
         */
        $data = $this->getPackageInfo($packageId);

        if (empty($data)) {
            return;
        }

        /**
         *  Then we copy this state in the packages_history table
         */
        $this->model->setPackageHistory(
            (string) $data['Name'],
            (string) $data['Version'],
            (string) $data['State'],
            (string) $data['Type'],
            (string) $data['Date'],
            (string) $data['Time'],
            (string) $data['Id_event'],
            $data['Security']
        );
    }

    /**
     *  Update the packages installed on the host in database, from its inventory
     *  The packages are normally up to date thanks to the events of the host, except those changed without event (e.g. with dpkg or
     *  rpm directly): the inventory is what is really installed
     */
    public function setPackagesInventory(array $packages): void
    {
        $osFamily = (string) ((new \Controllers\Host\Host())->get($this->hostId)['Os_family'] ?? '');
        $format = 'legacy';
        $installed = [];

        foreach ($packages as $package) {
            $details = Inventory::parse($package, $osFamily);

            // Name or version is missing
            if ($details === null) {
                continue;
            }

            if ($details['format'] == 'full') {
                $format = 'full';
            }

            // Values are stored as sent by the host (they are escaped when printed)
            $installed[trim((string) $package['name'])][trim((string) $package['version'])] = $details['version'];
        }

        // An empty list is ignored
        if (empty($installed)) {
            return;
        }

        $this->model->beginTransaction();

        try {
            $this->alignPackages($installed, $osFamily == 'Redhat' ? 'rpm' : 'deb', $format == 'full');
            $this->model->commit();
        } catch (Throwable $e) {
            $this->model->rollback();
            throw $e;
        }

        // Current inventory with the details of each package (linupdate >= 3.18.0), used to scan the packages for vulnerabilities
        (new Inventory($this->hostId))->set($packages, $osFamily);
    }

    /**
     *  Align the packages in database with the packages installed: name => [version as sent by the host => version without architecture]
     *  The inventories of linupdate < 3.18.0 are not exact: they only add the missing packages
     */
    private function alignPackages(array $installed, string $packageType, bool $exact): void
    {
        $date = date('Y-m-d');
        $time = date('H:i:s');
        $known = [];

        foreach ($this->getInventory() as $package) {
            $name = (string) $package['Name'];

            // Package present twice (simultaneous requests could add it twice): keep the most recent one
            if (isset($known[$name])) {
                $oldest = $package['Id'] < $known[$name]['Id'] ? $package : $known[$name];
                $this->model->deletePackage($oldest['Id']);

                if ($oldest === $package) {
                    continue;
                }
            }

            $known[$name] = $package;
        }

        foreach ($installed as $name => $versions) {
            // A name or a version that is a number (e.g. the game '2048') is an integer once used as a key
            $name = (string) $name;
            $newest = self::newestVersions($versions, $packageType);

            if (!isset($known[$name])) {
                $this->addPackage($name, $newest[0], 'inventored', 'package', $date, $time);
                continue;
            }

            $isInstalled = in_array($known[$name]['State'], \Models\Host\Package\Package::INSTALLED_STATES);

            if (!$isInstalled or ($exact and !in_array((string) $known[$name]['Version'], $newest, true))) {
                $this->setPackageState($name, $newest[0], 'inventored', $date, $time);
            }
        }

        if (!$exact) {
            return;
        }

        foreach ($known as $name => $package) {
            if (!isset($installed[$name]) and in_array($package['State'], \Models\Host\Package\Package::INSTALLED_STATES)) {
                $this->setPackageState((string) $name, (string) $package['Version'], 'removed', $date, $time);
            }
        }
    }

    /**
     *  Return the most recent of the installed versions of a package ([version as sent by the host => version without architecture])
     *  Several versions can be installed (e.g. kernels). Several values are returned if it is installed for several architectures
     */
    private static function newestVersions(array $versions, string $packageType): array
    {
        if (count($versions) == 1) {
            return [(string) array_key_first($versions)];
        }

        $newest = (string) reset($versions);

        foreach ($versions as $version) {
            if (Version::compare($packageType, (string) $version, $newest) > 0) {
                $newest = (string) $version;
            }
        }

        $versions = array_filter($versions, fn ($version) => Version::compare($packageType, (string) $version, $newest) == 0);
        $versions = array_map('strval', array_keys($versions));

        // The same one is returned first whatever the order of the inventory (x86_64 before i686)
        rsort($versions, SORT_STRING);

        return $versions;
    }

    /**
     *  Update the state of available packages (to be updated) of the host in the database
     */
    public function setPackagesAvailable(array $packages): void
    {
        $available = [];

        // An empty list means there is no package available for update
        foreach ($packages as $package) {
            // Values are stored as sent by the host (they are escaped when printed)
            $name    = trim((string) ($package['name'] ?? ''));
            $version = trim((string) ($package['version'] ?? ''));

            // Skip a package without name or version, and a package already listed (e.g. another architecture)
            if ($name === '' or $version === '' or isset($available[$name])) {
                continue;
            }

            $available[$name] = [
                'name'       => $name,
                'version'    => $version,
                'repository' => trim((string) ($package['repository'] ?? '')),
                // Security is optional, a missing value means it is not a security update
                'security'   => (string) ($package['security'] ?? 'false')
            ];
        }

        $this->model->replaceAvailable($available);

        // The vulnerabilities of the host fixed by the updates available are computed again
        \Controllers\Cve\Scan\Scan::queue($this->hostId);
    }

    /**
     *  Search for package(s) in the database of the host
     */
    public function searchPackage(string $name, string $version = '', bool $strictName = false, $strictVersion = false): array
    {
        return $this->model->searchPackage($name, $version, $strictName, $strictVersion);
    }
}
