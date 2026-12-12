<?php

namespace Controllers\Cve\Scan;

use Exception;

/**
 *  Scan of the hosts packages for vulnerabilities, run every minute by the cve-scan service unit
 *  - the vulnerability database of Trivy is downloaded when missing or older than 24 hours
 *  - the inventories of the queued hosts (inventory received, host reset) and of the hosts never checked are read, and those of
 *    all the hosts after each download of the database: the distinct packages of the hosts of the same OS are scanned once,
 *    their results are shared
 *  - the packages not scanned with the current database are scanned, by batches (one SBOM per OS and batch)
 *  - the vulnerabilities of the hosts checked and of the hosts having packages scanned are computed (with their state, see
 *    HostState), then the vulnerabilities of all the hosts (vulnerabilities list), and the new critical vulnerabilities are
 *    notified by email if enabled
 *  Every write is a short transaction (one per host or per batch): the agents (queue) and the web pages are never blocked long
 *  A host is also checked again when its updates available have changed (queued) or its running kernel has changed
 */
class Scan
{
    // Maximum number of packages per SBOM: the memory used by Trivy grows with the number of packages scanned at once
    private const BATCH_SIZE = 2000;
    // Delay before a failed download of the vulnerability database is tried again
    private const DB_DOWNLOAD_RETRY_DELAY = 900;

    // Maximum number of vulnerabilities listed in the notification email
    private const NOTIFY_MAX_VULNERABILITIES = 50;

    private $model;
    private $log;
    private $workDir;
    private $hostnames = [];
    // Hosts deleted since their last scan, removed by checkHosts()
    private $deletedHosts = 0;
    // New critical vulnerabilities of the hosts (Host_id, Vulnerability_id, Fixable, State), see updateHosts()
    private $newCriticals = [];

    /**
     *  The log function receives the messages to log (e.g. the log of the service unit)
     */
    public function __construct(callable|null $log = null)
    {
        $this->model = new \Models\Cve\Scan();
        $this->log = $log;
        $this->workDir = TRIVY_DIR . '/scan';
    }

    /**
     *  Queue a host whose inventory has changed (or has been reset), its packages are checked by the next scan
     *  Nothing is queued when the scan is disabled: all the hosts are checked when it is enabled
     *  An error is only logged: it must not fail the request of the host (the inventory is saved), all the hosts are checked
     *  again after the next download of the vulnerability database
     */
    public static function queue(int $hostId) : void
    {
        if (!defined('CVE_SCAN_ENABLED') or CVE_SCAN_ENABLED != 'true') {
            return;
        }

        try {
            (new \Models\Cve\Scan())->queue($hostId);
        } catch (Exception $e) {
            \Controllers\Database\Log::error($e);
        }
    }

    /**
     *  Delete the data of the scan (vulnerability database, scan results), return true if there was data to delete
     *  Called when the scan is disabled: the data is rebuilt when it is enabled again (download of the database, scan of all the hosts)
     *  The vulnerabilities database must not be opened when the scan is disabled: opening it creates it again
     */
    public static function deleteData() : bool
    {
        $deleted = false;

        if (is_dir(TRIVY_DIR)) {
            if (!\Controllers\Filesystem\Directory::deleteRecursive(TRIVY_DIR)) {
                throw new Exception('could not delete directory ' . TRIVY_DIR);
            }

            $deleted = true;
        }

        foreach ([CVE_DB, CVE_DB . '-wal', CVE_DB . '-shm'] as $file) {
            if (file_exists($file)) {
                if (!unlink($file)) {
                    throw new Exception('could not delete ' . $file);
                }

                $deleted = true;
            }
        }

        return $deleted;
    }

    /**
     *  Run the scan
     */
    public function run() : void
    {
        if (CVE_SCAN_ENABLED != 'true') {
            return;
        }

        $dbVersion = $this->updateDb();

        // No database yet (a failed download is tried again later)
        if ($dbVersion === '') {
            return;
        }

        $checkedHosts = $this->checkHosts($dbVersion);
        $scannedPackages = $this->scanPackages($dbVersion);

        if (empty($scannedPackages) and empty($checkedHosts) and $this->deletedHosts == 0) {
            return;
        }

        // The hosts checked, and the hosts having packages scanned (all of them after a download of the database)
        $this->updateHosts(array_values(array_unique(array_merge($checkedHosts, $this->model->getHostsIdsByPackages($scannedPackages)))));
        $this->notify();
        $this->model->cleanup();
        $this->model->updateSummary();
        $this->log('Scan completed');
    }

    /**
     *  Download the vulnerability database if needed, return the version of the current one, empty if there is none
     *  A failed download is tried again after a delay, the current database is used meanwhile
     */
    private function updateDb() : string
    {
        $lastAttempt = (int) $this->model->getInfo('db_download_attempt');

        if (Trivy::dbUpdateNeeded() and time() - $lastAttempt > self::DB_DOWNLOAD_RETRY_DELAY) {
            $this->model->setInfo('db_download_attempt', (string) time());
            $this->log('Downloading the vulnerability database');

            try {
                Trivy::updateDb();
                $this->model->setInfo('db_download_error', '');
                $this->log('Vulnerability database downloaded, updated at ' . (Trivy::getDbMetadata()['UpdatedAt'] ?? 'unknown'));
            } catch (Exception $e) {
                $message = 'Could not download the vulnerability database (next attempt in ' . (self::DB_DOWNLOAD_RETRY_DELAY / 60) . ' minutes): ' . $e->getMessage();

                // Shown in the web interface
                $this->model->setInfo('db_download_error', $e->getMessage());

                if (empty(Trivy::getDbMetadata())) {
                    throw new Exception($message);
                }

                $this->log($message . '. The current database is used');
            }
        }

        return (string) (Trivy::getDbMetadata()['UpdatedAt'] ?? '');
    }

    /**
     *  Read the inventory of the hosts to check, set their packages to scan, return the Id of the checked hosts
     *  All the hosts are checked with a new vulnerability database (or when the scan has just been enabled), otherwise the queued ones
     */
    private function checkHosts(string $dbVersion) : array
    {
        $hosts = (new \Controllers\Host\Listing())->get();
        $hostsIds = array_map('intval', array_column($hosts, 'Id'));
        $this->hostnames = array_combine($hostsIds, array_map('strval', array_column($hosts, 'Hostname')));
        $kernels = array_combine($hostsIds, array_map('strval', array_column($hosts, 'Kernel')));
        $checkedKernels = $this->model->getHostsKernel();
        $checkedHostsIds = array_keys($checkedKernels);

        // Hosts deleted since their last scan
        foreach (array_diff($checkedHostsIds, $hostsIds) as $hostId) {
            $this->model->deleteHost($hostId);
            $this->deletedHosts++;
        }

        $queue = $this->model->getQueue();
        $allHosts = $this->model->getInfo('hosts_checked_with') !== $dbVersion;

        // Otherwise the queued hosts, the hosts never checked (added since the last check of all the hosts: the web interface
        // tells their state, e.g. no inventory yet, without waiting for the next database), and the hosts running another kernel
        $hostsToCheck = $allHosts ? $hostsIds : array_values(array_unique(array_merge(
            array_intersect(array_keys($queue), $hostsIds),
            array_diff($hostsIds, $checkedHostsIds),
            array_keys(array_filter($kernels, fn ($kernel, $hostId) => isset($checkedKernels[$hostId]) and $checkedKernels[$hostId] !== $kernel, ARRAY_FILTER_USE_BOTH))
        )));
        $checkedHosts = [];

        if (!empty($hostsToCheck)) {
            $this->log('Reading the packages inventory of ' . count($hostsToCheck) . ' host(s)');
        }

        foreach ($hostsToCheck as $hostId) {
            try {
                $this->checkHost($hostId);
                $checkedHosts[] = $hostId;
            } catch (Exception $e) {
                $this->log('Could not read the packages inventory of host #' . $hostId . ': ' . $e->getMessage());
            }
        }

        $this->model->dequeue($queue);

        if ($allHosts) {
            $this->model->setInfo('hosts_checked_with', $dbVersion);
        }

        return $checkedHosts;
    }

    /**
     *  Read the inventory of a host, set its packages to scan, its running kernel and its updates available
     */
    private function checkHost(int $hostId) : void
    {
        $host = (new \Controllers\Host\Host())->get($hostId);
        $inventory = new \Controllers\Host\Package\Inventory($hostId);
        $inventoryInfo = $inventory->getInfo();
        $os = Os::get($host);
        $coverage = Coverage::get($host, $inventoryInfo);
        $inventoryPackages = empty($inventoryInfo) ? [] : $inventory->get();
        $packages = [];
        $available = [];

        // Hosts with an inventory that can be scanned (see Coverage)
        if (in_array($coverage, [Coverage::FULL, Coverage::PARTIAL])) {
            foreach ($inventoryPackages as $inventoryPackage) {
                $package = Package::get($inventoryPackage, $os, $inventoryInfo['Format']);

                if ($package !== null) {
                    $packages[$package['Hash']] = $package;
                }
            }

            foreach ((new \Controllers\Host\Package\Package($hostId))->getAvailable() as $update) {
                $available[(string) $update['Name']] = (string) $update['Version'];
            }
        }

        $this->model->setHost($hostId, $os, $coverage, $inventoryInfo, count($inventoryPackages), array_values($packages), (string) ($host['Kernel'] ?? ''), $available);
    }

    /**
     *  Compute the vulnerabilities of hosts: for each one, its highest severity among the packages of the host, whether the
     *  distribution has fixed it in one of them, and its state (see HostState). Collect the new critical vulnerabilities
     */
    private function updateHosts(array $hostsIds) : void
    {
        foreach ($hostsIds as $hostId) {
            try {
                $data = $this->model->getHostData($hostId);

                if (empty($data)) {
                    continue;
                }

                $vulnerabilities = [];
                $notRunning = [];

                if (!empty($data['Packages'])) {
                    $hostState = new HostState(Os::packageType($data['Scan']['Os_family']), (string) $data['Scan']['Kernel'], $data['Packages'], $data['Available']);
                    $states = $hostState->get($data['Matches']);
                    $notRunning = $hostState->notRunning();

                    foreach ($data['Matches'] as $match) {
                        $id = (string) $match['Vulnerability_id'];
                        $level = \Controllers\Cve\Vulnerability::level((string) $match['Severity']);

                        if (!isset($vulnerabilities[$id])) {
                            $vulnerabilities[$id] = ['Level' => $level, 'Fixable' => 0, 'State' => '', 'Version' => '', 'Packages' => []];
                        }

                        $vulnerabilities[$id]['Level'] = max($vulnerabilities[$id]['Level'], $level);

                        if ($match['Status'] == 'fixed') {
                            $vulnerabilities[$id]['Fixable'] = 1;
                        }
                    }

                    foreach ($states as $id => $state) {
                        if (isset($vulnerabilities[$id])) {
                            $vulnerabilities[$id]['State'] = $state['State'];
                            $vulnerabilities[$id]['Version'] = $state['Version'];
                            $vulnerabilities[$id]['Packages'] = $state['Packages'];
                        }
                    }
                }

                foreach ($this->model->setHostVulnerabilities($hostId, $vulnerabilities, $notRunning) as $id) {
                    $this->newCriticals[] = ['Host_id' => $hostId, 'Vulnerability_id' => $id, 'Fixable' => $vulnerabilities[$id]['Fixable'], 'State' => $vulnerabilities[$id]['State']];
                }
            } catch (Exception $e) {
                $this->log('Could not compute the vulnerabilities of host #' . $hostId . ': ' . $e->getMessage());
            }
        }
    }

    /**
     *  Send the critical vulnerabilities newly found on the hosts by email to the recipients set in the settings, if enabled
     *  The critical vulnerabilities found by the first scan (scan just enabled, vulnerabilities database emptied) are only stored
     */
    private function notify() : void
    {
        $firstScan = $this->model->getInfo('critical_baseline') === null;
        $new = $this->newCriticals;
        $this->newCriticals = [];

        if ($firstScan) {
            $this->model->setInfo('critical_baseline', date('Y-m-d H:i:s'));
            return;
        }

        if (empty($new) or !defined('CVE_SCAN_NOTIFY') or CVE_SCAN_NOTIFY != 'true' or empty(CVE_SCAN_NOTIFY_RECIPIENT)) {
            return;
        }

        $vulnerabilities = [];
        $hostsIds = [];
        $titles = $this->model->getTitles(array_unique(array_column($new, 'Vulnerability_id')));

        // By vulnerability, then by host
        usort($new, fn ($a, $b) => [$a['Vulnerability_id'], $a['Host_id']] <=> [$b['Vulnerability_id'], $b['Host_id']]);

        foreach ($new as $row) {
            $id = (string) $row['Vulnerability_id'];
            $hostsIds[$row['Host_id']] = true;

            if (!isset($vulnerabilities[$id])) {
                $vulnerabilities[$id] = ['Id' => $id, 'Title' => $titles[$id] ?? '', 'Hosts' => [], 'States' => []];
            }

            $vulnerabilities[$id]['Hosts'][] = $this->hostnames[$row['Host_id']] ?? '#' . $row['Host_id'];
            $vulnerabilities[$id]['States'][] = $row['State'] !== '' ? $row['State'] : ($row['Fixable'] == 1 ? 'fixed' : '');
        }

        $count = count($vulnerabilities);
        $listed = array_slice(array_values($vulnerabilities), 0, self::NOTIFY_MAX_VULNERABILITIES);

        foreach ($listed as &$vulnerability) {
            $vulnerability['Fix'] = self::fixDescription($vulnerability['States']);
        }

        unset($vulnerability);

        try {
            new \Controllers\Mail(
                implode(',', CVE_SCAN_NOTIFY_RECIPIENT),
                $count . ' new critical vulnerabilit' . ($count > 1 ? 'ies' : 'y') . ' on ' . count($hostsIds) . ' host' . (count($hostsIds) > 1 ? 's' : '') . ' (' . WWW_HOSTNAME . ')',
                \Controllers\Mail::render('vulnerabilities', ['vulnerabilities' => $listed, 'more' => $count - count($listed)]),
                __SERVER_PROTOCOL__ . '://' . WWW_HOSTNAME . '/cves',
                'See the vulnerabilities'
            );

            $this->log('Notification of ' . $count . ' new critical vulnerabilit' . ($count > 1 ? 'ies' : 'y') . ' sent');
        } catch (Exception $e) {
            $this->log('Could not send the notification of the new critical vulnerabilities: ' . $e->getMessage());
            (new \Controllers\Log\Log())->log('error', 'Vulnerability scan', 'Could not send the notification of the new critical vulnerabilities: ' . $e->getMessage());
        }
    }

    /**
     *  Return the description of the fix of a vulnerability for the hosts it affects (state of each host, see HostState,
     *  'fixed' if fixed by the distribution without known state, empty if not fixed)
     */
    private static function fixDescription(array $states) : string
    {
        $descriptions = [
            HostState::UPDATE      => 'update available',
            HostState::PENDING     => 'fix not in the repositories yet',
            HostState::REBOOT      => 'reboot required on the fixed kernel installed',
            HostState::NOT_RUNNING => 'affects a kernel not running',
            'fixed'                => 'fix available',
            ''                     => 'no fix yet'
        ];
        $counts = array_count_values($states);
        $parts = [];

        foreach ($descriptions as $state => $description) {
            if (isset($counts[$state])) {
                $parts[] = (count($states) > 1 ? $counts[$state] . ' host' . ($counts[$state] > 1 ? 's' : '') . ': ' : '') . $description;
            }
        }

        return ucfirst(implode(', ', $parts));
    }

    /**
     *  Scan the packages not scanned with the current vulnerability database, return the Id of the packages scanned
     */
    private function scanPackages(string $dbVersion) : array
    {
        $scanned = [];

        foreach ($this->model->getOsToScan($dbVersion) as $os) {
            $this->createWorkDir();
            $count = 0;
            $start = microtime(true);

            $this->model->setOs($os['Os_family'], $os['Os_version'], Trivy::isEosl($os['Os_family'], $os['Os_version'], $this->workDir));

            while (!empty($packages = $this->model->getPackagesToScan($os['Os_family'], $os['Os_version'], $dbVersion, self::BATCH_SIZE))) {
                $this->scanBatch($os['Os_family'], $os['Os_version'], $packages, $dbVersion);
                $count += count($packages);
                array_push($scanned, ...array_map('intval', array_column($packages, 'Id')));
            }

            $this->log('Scanned ' . $count . ' package(s) of ' . $os['Os_family'] . ' ' . $os['Os_version'] . ' in ' . round(microtime(true) - $start, 1) . 's');
        }

        return $scanned;
    }

    /**
     *  Scan a batch of packages of an OS, store the vulnerabilities found
     */
    private function scanBatch(string $osFamily, string $osVersion, array $packages, string $dbVersion) : void
    {
        $sbomFile = $this->workDir . '/sbom.json';
        $resultFile = $this->workDir . '/result.txt';
        $packagesIds = array_map('intval', array_column($packages, 'Id'));

        if (!file_put_contents($sbomFile, Sbom::get($osFamily, $osVersion, $packages))) {
            throw new Exception('could not write ' . $sbomFile);
        }

        Trivy::scan($sbomFile, $resultFile);

        [$matches, $vulnerabilities] = self::parseResult($resultFile, $packagesIds);

        $this->model->setMatches($packagesIds, $matches, $vulnerabilities, $dbVersion);

        unlink($sbomFile);
        unlink($resultFile);
    }

    /**
     *  Return the vulnerabilities found by Trivy (see the template): their matches with the packages, and their details
     *  Only the packages of the batch are kept (Id of the packages of the batch)
     */
    public static function parseResult(string $resultFile, array $packagesIds) : array
    {
        $packagesIds = array_flip($packagesIds);
        $matches = [];
        $vulnerabilities = [];
        $handle = fopen($resultFile, 'r');

        if ($handle === false) {
            throw new Exception('could not read ' . $resultFile);
        }

        while (($line = fgets($handle)) !== false) {
            $fields = explode("\t", rtrim($line, "\r\n"));

            if ($fields[0] == 'M' and count($fields) == 6 and str_starts_with($fields[1], 'pkg-')) {
                $packageId = (int) substr($fields[1], 4);

                if (isset($packagesIds[$packageId])) {
                    $matches[$packageId . "\t" . $fields[2]] = [
                        'Id_package'       => $packageId,
                        'Vulnerability_id' => $fields[2],
                        'Fixed_version'    => $fields[3],
                        'Status'           => $fields[4],
                        'Severity'         => $fields[5]
                    ];
                }
            } elseif ($fields[0] == 'V' and count($fields) == 3) {
                $details = json_decode($fields[2], true);

                if (!is_array($details)) {
                    continue;
                }

                $vulnerabilities[$fields[1]] = [
                    'Id'             => $fields[1],
                    'Title'          => (string) ($details['title'] ?? ''),
                    'Description'    => (string) ($details['description'] ?? ''),
                    'Severity'       => (string) ($details['severity'] ?? ''),
                    'Published_date' => (string) ($details['published'] ?? ''),
                    'Modified_date'  => (string) ($details['modified'] ?? ''),
                    'Url'            => (string) ($details['url'] ?? ''),
                    'Details'        => json_encode([
                        'cvss'            => $details['cvss'] ?? null,
                        'references'      => $details['references'] ?? [],
                        'cwe'             => $details['cwe'] ?? [],
                        'vendor_severity' => $details['vendor_severity'] ?? null
                    ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
                ];
            }
        }

        fclose($handle);

        return [array_values($matches), array_values($vulnerabilities)];
    }

    /**
     *  Create the working directory of the scan
     */
    private function createWorkDir() : void
    {
        if (!is_dir($this->workDir) and !mkdir($this->workDir, 0770, true)) {
            throw new Exception('could not create directory ' . $this->workDir);
        }
    }

    /**
     *  Log a message
     */
    private function log(string $message) : void
    {
        if ($this->log !== null) {
            ($this->log)($message);
        }
    }
}
