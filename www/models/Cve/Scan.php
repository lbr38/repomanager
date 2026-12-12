<?php

namespace Models\Cve;

use Exception;

class Scan extends \Models\Model
{
    public function __construct()
    {
        // Open database
        $this->getConnection('cve');
    }

    /**
     *  Queue a host to scan again, or update the time it has been queued
     */
    public function queue(int $hostId) : void
    {
        $stmt = $this->db->prepare("INSERT OR REPLACE INTO queue (Host_id, Queued_at) VALUES (:hostId, :queuedAt)");
        $stmt->bindValue(':hostId', $hostId);
        $stmt->bindValue(':queuedAt', microtime(true));
        $stmt->execute();
    }

    /**
     *  Return the queued hosts: host Id => time it has been queued
     */
    public function getQueue() : array
    {
        $queue = [];
        $result = $this->db->query("SELECT Host_id, Queued_at FROM queue");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $queue[(int) $row['Host_id']] = $row['Queued_at'];
        }

        return $queue;
    }

    /**
     *  Remove hosts from the queue (host Id => time it has been queued, as returned by getQueue())
     *  A host queued again since then is kept
     */
    public function dequeue(array $queue) : void
    {
        $this->transaction(function () use ($queue) {
            $stmt = $this->db->prepare("DELETE FROM queue WHERE Host_id = :hostId AND Queued_at = :queuedAt");

            foreach ($queue as $hostId => $queuedAt) {
                $stmt->bindValue(':hostId', $hostId);
                $stmt->bindValue(':queuedAt', $queuedAt);
                $stmt->execute();
                $stmt->reset();
            }
        });
    }

    /**
     *  Return a scan information, null if it is not set
     */
    public function getInfo(string $name) : string|null
    {
        $stmt = $this->db->prepare("SELECT Value FROM info WHERE Name = :name");
        $stmt->bindValue(':name', $name);
        $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

        return $row === false ? null : $row['Value'];
    }

    /**
     *  Set a scan information
     */
    public function setInfo(string $name, string $value) : void
    {
        $stmt = $this->db->prepare("INSERT OR REPLACE INTO info (Name, Value) VALUES (:name, :value)");
        $stmt->bindValue(':name', $name);
        $stmt->bindValue(':value', $value);
        $stmt->execute();
    }

    /**
     *  Return the running kernel of the hosts when they have been checked, by host Id
     */
    public function getHostsKernel() : array
    {
        $kernels = [];
        $result = $this->db->query("SELECT Host_id, Kernel FROM hosts_scan");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $kernels[(int) $row['Host_id']] = (string) $row['Kernel'];
        }

        return $kernels;
    }

    /**
     *  Delete the scan state and the packages list of a host
     */
    public function deleteHost(int $hostId) : void
    {
        $this->transaction(function () use ($hostId) {
            foreach (['hosts_scan', 'hosts_packages', 'hosts_available', 'hosts_vulnerabilities', 'hosts_fixes', 'queue'] as $table) {
                $stmt = $this->db->prepare("DELETE FROM " . $table . " WHERE Host_id = :hostId");
                $stmt->bindValue(':hostId', $hostId);
                $stmt->execute();
            }
        });
    }

    /**
     *  Set the scan state, the packages to scan, the running kernel and the updates available (name => version) of a host
     *  The packages are shared with the other hosts having them: a package already known keeps its scan results
     *  The vulnerabilities counters of the host are kept, they are computed again by setHostVulnerabilities()
     */
    public function setHost(int $hostId, array $os, string $coverage, array $inventoryInfo, int $packagesCount, array $packages, string $kernel, array $available) : void
    {
        $this->transaction(function () use ($hostId, $os, $coverage, $inventoryInfo, $packagesCount, $packages, $kernel, $available) {
            $insertStmt = $this->db->prepare("INSERT OR IGNORE INTO packages (Hash, Os_family, Os_version, Name, Arch, Version, Source_name, Source_version, Modularity_label) VALUES (:hash, :osFamily, :osVersion, :name, :arch, :version, :sourceName, :sourceVersion, :modularityLabel)");
            $selectStmt = $this->db->prepare("SELECT Id FROM packages WHERE Hash = :hash");
            $ids = [];

            foreach ($packages as $package) {
                $insertStmt->bindValue(':hash', $package['Hash']);
                $insertStmt->bindValue(':osFamily', $package['Os_family']);
                $insertStmt->bindValue(':osVersion', $package['Os_version']);
                $insertStmt->bindValue(':name', $package['Name']);
                $insertStmt->bindValue(':arch', $package['Arch']);
                $insertStmt->bindValue(':version', $package['Version']);
                $insertStmt->bindValue(':sourceName', $package['Source_name']);
                $insertStmt->bindValue(':sourceVersion', $package['Source_version']);
                $insertStmt->bindValue(':modularityLabel', $package['Modularity_label']);
                $insertStmt->execute();
                $insertStmt->reset();

                $selectStmt->bindValue(':hash', $package['Hash']);
                $row = $selectStmt->execute()->fetchArray(SQLITE3_ASSOC);
                $selectStmt->reset();

                $ids[(int) $row['Id']] = true;
            }

            $stmt = $this->db->prepare("DELETE FROM hosts_packages WHERE Host_id = :hostId");
            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();

            $stmt = $this->db->prepare("INSERT INTO hosts_packages (Host_id, Id_package) VALUES (:hostId, :packageId)");

            foreach (array_keys($ids) as $packageId) {
                $stmt->bindValue(':hostId', $hostId);
                $stmt->bindValue(':packageId', $packageId);
                $stmt->execute();
                $stmt->reset();
            }

            $stmt = $this->db->prepare("DELETE FROM hosts_available WHERE Host_id = :hostId");
            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();

            $stmt = $this->db->prepare("INSERT INTO hosts_available (Host_id, Name, Version) VALUES (:hostId, :name, :version)");

            foreach ($available as $name => $version) {
                $stmt->bindValue(':hostId', $hostId);
                $stmt->bindValue(':name', (string) $name);
                $stmt->bindValue(':version', (string) $version);
                $stmt->execute();
                $stmt->reset();
            }

            // The counters of vulnerabilities are kept until they are updated, at the end of the scan
            $stmt = $this->db->prepare("INSERT INTO hosts_scan (Host_id, Os_family, Os_version, Coverage, Inventory_date, Inventory_time, Packages, Packages_scanned, Kernel, Date, Time)
                VALUES (:hostId, :osFamily, :osVersion, :coverage, :inventoryDate, :inventoryTime, :packages, :packagesScanned, :kernel, :date, :time)
                ON CONFLICT (Host_id) DO UPDATE SET Os_family = excluded.Os_family, Os_version = excluded.Os_version, Coverage = excluded.Coverage,
                Inventory_date = excluded.Inventory_date, Inventory_time = excluded.Inventory_time, Packages = excluded.Packages,
                Packages_scanned = excluded.Packages_scanned, Kernel = excluded.Kernel, Date = excluded.Date, Time = excluded.Time");
            $stmt->bindValue(':hostId', $hostId);
            $stmt->bindValue(':osFamily', $os['family']);
            $stmt->bindValue(':osVersion', $os['version']);
            $stmt->bindValue(':coverage', $coverage);
            $stmt->bindValue(':inventoryDate', $inventoryInfo['Date'] ?? null);
            $stmt->bindValue(':inventoryTime', $inventoryInfo['Time'] ?? null);
            $stmt->bindValue(':packages', $packagesCount);
            $stmt->bindValue(':packagesScanned', count($ids));
            $stmt->bindValue(':kernel', $kernel);
            $stmt->bindValue(':date', date('Y-m-d'));
            $stmt->bindValue(':time', date('H:i:s'));
            $stmt->execute();
        });
    }

    /**
     *  Return the OS (family and version) having packages not scanned with the given Trivy database
     */
    public function getOsToScan(string $dbVersion) : array
    {
        $os = [];
        $stmt = $this->db->prepare("SELECT DISTINCT Os_family, Os_version FROM packages WHERE Db_version IS NULL OR Db_version != :dbVersion ORDER BY Os_family, Os_version");
        $stmt->bindValue(':dbVersion', $dbVersion);
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $os[] = $row;
        }

        return $os;
    }

    /**
     *  Return packages of an OS not scanned with the given Trivy database
     */
    public function getPackagesToScan(string $osFamily, string $osVersion, string $dbVersion, int $limit) : array
    {
        $packages = [];
        $stmt = $this->db->prepare("SELECT * FROM packages WHERE Os_family = :osFamily AND Os_version = :osVersion AND (Db_version IS NULL OR Db_version != :dbVersion) ORDER BY Id LIMIT :limit");
        $stmt->bindValue(':osFamily', $osFamily);
        $stmt->bindValue(':osVersion', $osVersion);
        $stmt->bindValue(':dbVersion', $dbVersion);
        $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $packages[] = $row;
        }

        return $packages;
    }

    /**
     *  Replace the vulnerabilities found in packages, mark the packages as scanned with the given Trivy database
     */
    public function setMatches(array $packagesIds, array $matches, array $vulnerabilities, string $dbVersion) : void
    {
        $this->transaction(function () use ($packagesIds, $matches, $vulnerabilities, $dbVersion) {
            $deleteStmt = $this->db->prepare("DELETE FROM matches WHERE Id_package = :packageId");
            $updateStmt = $this->db->prepare("UPDATE packages SET Db_version = :dbVersion WHERE Id = :packageId");

            foreach ($packagesIds as $packageId) {
                $deleteStmt->bindValue(':packageId', $packageId);
                $deleteStmt->execute();
                $deleteStmt->reset();

                $updateStmt->bindValue(':dbVersion', $dbVersion);
                $updateStmt->bindValue(':packageId', $packageId);
                $updateStmt->execute();
                $updateStmt->reset();
            }

            $stmt = $this->db->prepare("INSERT INTO matches (Id_package, Vulnerability_id, Status, Fixed_version, Severity) VALUES (:packageId, :vulnerabilityId, :status, :fixedVersion, :severity)");

            foreach ($matches as $match) {
                $stmt->bindValue(':packageId', $match['Id_package']);
                $stmt->bindValue(':vulnerabilityId', $match['Vulnerability_id']);
                $stmt->bindValue(':status', $match['Status']);
                $stmt->bindValue(':fixedVersion', $match['Fixed_version']);
                $stmt->bindValue(':severity', $match['Severity']);
                $stmt->execute();
                $stmt->reset();
            }

            $stmt = $this->db->prepare("INSERT OR REPLACE INTO vulnerabilities (Id, Title, Description, Severity, Published_date, Modified_date, Url, Details) VALUES (:id, :title, :description, :severity, :publishedDate, :modifiedDate, :url, :details)");

            foreach ($vulnerabilities as $vulnerability) {
                $stmt->bindValue(':id', $vulnerability['Id']);
                $stmt->bindValue(':title', $vulnerability['Title']);
                $stmt->bindValue(':description', $vulnerability['Description']);
                $stmt->bindValue(':severity', $vulnerability['Severity']);
                $stmt->bindValue(':publishedDate', $vulnerability['Published_date']);
                $stmt->bindValue(':modifiedDate', $vulnerability['Modified_date']);
                $stmt->bindValue(':url', $vulnerability['Url']);
                $stmt->bindValue(':details', $vulnerability['Details']);
                $stmt->execute();
                $stmt->reset();
            }
        });
    }

    /**
     *  Set whether the distribution still supports an OS
     */
    public function setOs(string $osFamily, string $osVersion, bool $eosl) : void
    {
        $stmt = $this->db->prepare("INSERT OR REPLACE INTO os (Os_family, Os_version, Eosl) VALUES (:osFamily, :osVersion, :eosl)");
        $stmt->bindValue(':osFamily', $osFamily);
        $stmt->bindValue(':osVersion', $osVersion);
        $stmt->bindValue(':eosl', $eosl ? 'true' : 'false');
        $stmt->execute();
    }

    /**
     *  Return the data of a host to compute the state of its vulnerabilities (see Controllers\Cve\Scan\HostState):
     *  its scan state (Scan), its packages scanned (Packages, by Id), their vulnerabilities (Matches) and the updates
     *  available (Available, name => version). Empty if the host has no scan state
     */
    public function getHostData(int $hostId) : array
    {
        $data = ['Scan' => [], 'Packages' => [], 'Matches' => [], 'Available' => []];

        $stmt = $this->db->prepare("SELECT * FROM hosts_scan WHERE Host_id = :hostId");
        $stmt->bindValue(':hostId', $hostId);
        $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

        if ($row === false) {
            return [];
        }

        $data['Scan'] = $row;

        $stmt = $this->db->prepare("SELECT packages.Id, packages.Name, packages.Arch, packages.Version, packages.Source_name, packages.Source_version
                                    FROM hosts_packages INNER JOIN packages ON packages.Id = hosts_packages.Id_package WHERE hosts_packages.Host_id = :hostId");
        $stmt->bindValue(':hostId', $hostId);
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data['Packages'][(int) $row['Id']] = $row;
        }

        $stmt = $this->db->prepare("SELECT matches.Id_package, matches.Vulnerability_id, matches.Status, matches.Fixed_version, matches.Severity
                                    FROM hosts_packages INNER JOIN matches ON matches.Id_package = hosts_packages.Id_package WHERE hosts_packages.Host_id = :hostId");
        $stmt->bindValue(':hostId', $hostId);
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data['Matches'][] = $row;
        }

        $stmt = $this->db->prepare("SELECT Name, Version FROM hosts_available WHERE Host_id = :hostId");
        $stmt->bindValue(':hostId', $hostId);
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data['Available'][(string) $row['Name']] = (string) $row['Version'];
        }

        return $data;
    }

    /**
     *  Replace the vulnerabilities of a host (vulnerability Id => Level, Fixable, State, Version, Packages: names of the packages
     *  whose update fixes it, see Controllers\Cve\Scan\Scan::updateHosts()), set its packages of the installed kernels not
     *  running (package Ids) and its counters. Return the Id of its new critical vulnerabilities (not critical for it before)
     *  One short transaction per host: the scan never blocks the agents (queue) and the web pages for long
     */
    public function setHostVulnerabilities(int $hostId, array $vulnerabilities, array $notRunning) : array
    {
        $newCriticals = [];

        $this->transaction(function () use ($hostId, $vulnerabilities, $notRunning, &$newCriticals) {
            $criticals = [];
            $stmt = $this->db->prepare("SELECT Vulnerability_id FROM hosts_vulnerabilities WHERE Host_id = :hostId AND Level = 4");
            $stmt->bindValue(':hostId', $hostId);
            $result = $stmt->execute();

            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $criticals[(string) $row['Vulnerability_id']] = true;
            }

            foreach (['hosts_vulnerabilities', 'hosts_fixes'] as $table) {
                $stmt = $this->db->prepare("DELETE FROM " . $table . " WHERE Host_id = :hostId");
                $stmt->bindValue(':hostId', $hostId);
                $stmt->execute();
            }

            $vulnerabilityStmt = $this->db->prepare("INSERT INTO hosts_vulnerabilities (Host_id, Vulnerability_id, Level, Fixable, State, Version) VALUES (:hostId, :vulnerabilityId, :level, :fixable, :state, :version)");
            $fixStmt = $this->db->prepare("INSERT OR IGNORE INTO hosts_fixes (Host_id, Name, Vulnerability_id) VALUES (:hostId, :name, :vulnerabilityId)");
            $counters = ['Critical' => 0, 'High' => 0, 'Medium' => 0, 'Low' => 0, 'Unknown' => 0, 'Fixable' => 0, 'Updatable' => 0, 'Pending' => 0, 'Reboot' => 0, 'Not_running' => 0];
            $levels = [4 => 'Critical', 3 => 'High', 2 => 'Medium', 1 => 'Low', 0 => 'Unknown'];
            $states = ['update' => 'Updatable', 'pending' => 'Pending', 'reboot' => 'Reboot', 'not-running' => 'Not_running'];

            foreach ($vulnerabilities as $vulnerabilityId => $vulnerability) {
                $vulnerabilityStmt->bindValue(':hostId', $hostId);
                $vulnerabilityStmt->bindValue(':vulnerabilityId', (string) $vulnerabilityId);
                $vulnerabilityStmt->bindValue(':level', (int) $vulnerability['Level']);
                $vulnerabilityStmt->bindValue(':fixable', (int) $vulnerability['Fixable']);
                $vulnerabilityStmt->bindValue(':state', (string) $vulnerability['State']);
                $vulnerabilityStmt->bindValue(':version', (string) $vulnerability['Version']);
                $vulnerabilityStmt->execute();
                $vulnerabilityStmt->reset();

                foreach ($vulnerability['Packages'] as $name) {
                    $fixStmt->bindValue(':hostId', $hostId);
                    $fixStmt->bindValue(':name', (string) $name);
                    $fixStmt->bindValue(':vulnerabilityId', (string) $vulnerabilityId);
                    $fixStmt->execute();
                    $fixStmt->reset();
                }

                $counters[$levels[(int) $vulnerability['Level']] ?? 'Unknown']++;
                $counters['Fixable'] += (int) $vulnerability['Fixable'];

                if (isset($states[$vulnerability['State']])) {
                    $counters[$states[$vulnerability['State']]]++;
                }

                if ($vulnerability['Level'] == 4 and !isset($criticals[(string) $vulnerabilityId])) {
                    $newCriticals[] = (string) $vulnerabilityId;
                }
            }

            $stmt = $this->db->prepare("UPDATE hosts_packages SET Not_running = 0 WHERE Host_id = :hostId");
            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();

            $stmt = $this->db->prepare("UPDATE hosts_packages SET Not_running = 1 WHERE Host_id = :hostId AND Id_package = :packageId");

            foreach ($notRunning as $packageId) {
                $stmt->bindValue(':hostId', $hostId);
                $stmt->bindValue(':packageId', (int) $packageId);
                $stmt->execute();
                $stmt->reset();
            }

            $stmt = $this->db->prepare("UPDATE hosts_scan SET Critical = :Critical, High = :High, Medium = :Medium, Low = :Low, Unknown = :Unknown, Fixable = :Fixable,
                Updatable = :Updatable, Pending = :Pending, Reboot = :Reboot, Not_running = :Not_running WHERE Host_id = :hostId");

            foreach ($counters as $name => $count) {
                $stmt->bindValue(':' . $name, $count);
            }

            $stmt->bindValue(':hostId', $hostId);
            $stmt->execute();
        });

        return $newCriticals;
    }

    /**
     *  Return the Id of the hosts having one of the given packages (package Ids)
     */
    public function getHostsIdsByPackages(array $packagesIds) : array
    {
        $ids = [];

        if (empty($packagesIds)) {
            return $ids;
        }

        $stmt = $this->db->prepare("SELECT DISTINCT Host_id FROM hosts_packages WHERE Id_package IN (SELECT value FROM json_each(:ids))");
        $stmt->bindValue(':ids', json_encode(array_values(array_map('intval', $packagesIds))));
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $ids[] = (int) $row['Host_id'];
        }

        return $ids;
    }

    /**
     *  Return the title of vulnerabilities by Id (empty if unknown)
     */
    public function getTitles(array $ids) : array
    {
        $titles = [];

        if (empty($ids)) {
            return $titles;
        }

        $stmt = $this->db->prepare("SELECT Id, Title FROM vulnerabilities WHERE Id IN (SELECT value FROM json_each(:ids))");
        $stmt->bindValue(':ids', json_encode(array_values(array_map('strval', $ids))));
        $result = $stmt->execute();

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $titles[(string) $row['Id']] = (string) $row['Title'];
        }

        return $titles;
    }

    /**
     *  Compute the vulnerabilities of all the hosts (vulnerabilities_summary, read by the vulnerabilities list) from the vulnerabilities
     *  of each host. Computed in a temporary table first (reading only), then copied in a short transaction
     */
    public function updateSummary() : void
    {
        $this->db->exec("CREATE TEMP TABLE IF NOT EXISTS summary_new (Vulnerability_id VARCHAR(255) PRIMARY KEY NOT NULL, Level INTEGER NOT NULL, Hosts INTEGER NOT NULL, Fixable_hosts INTEGER NOT NULL, Packages TEXT NOT NULL)");
        $this->db->exec("DELETE FROM temp.summary_new");
        $this->db->exec("INSERT INTO temp.summary_new (Vulnerability_id, Level, Hosts, Fixable_hosts, Packages)
            SELECT hosts.Vulnerability_id, hosts.Level, hosts.Hosts, hosts.Fixable_hosts, COALESCE(packages.Names, '')
            FROM (
                SELECT Vulnerability_id, MAX(Level) AS Level, COUNT(*) AS Hosts, SUM(Fixable) AS Fixable_hosts
                FROM hosts_vulnerabilities GROUP BY Vulnerability_id
            ) AS hosts
            LEFT JOIN (
                SELECT matches.Vulnerability_id, GROUP_CONCAT(DISTINCT packages.Name) AS Names
                FROM matches INNER JOIN packages ON packages.Id = matches.Id_package
                GROUP BY matches.Vulnerability_id
            ) AS packages ON packages.Vulnerability_id = hosts.Vulnerability_id");

        $this->transaction(function () {
            $this->db->exec("DELETE FROM vulnerabilities_summary");
            $this->db->exec("INSERT INTO vulnerabilities_summary (Vulnerability_id, Level, Hosts, Fixable_hosts, Packages) SELECT Vulnerability_id, Level, Hosts, Fixable_hosts, Packages FROM temp.summary_new");
        });

        $this->db->exec("DELETE FROM temp.summary_new");
    }

    /**
     *  Delete the packages no host has anymore, with their vulnerabilities, the OS without packages, and the data of hosts
     *  without scan state
     */
    public function cleanup() : void
    {
        $this->transaction(function () {
            foreach (['hosts_available', 'hosts_vulnerabilities', 'hosts_fixes'] as $table) {
                $this->db->exec("DELETE FROM " . $table . " WHERE Host_id NOT IN (SELECT Host_id FROM hosts_scan)");
            }

            $this->db->exec("DELETE FROM packages WHERE Id NOT IN (SELECT Id_package FROM hosts_packages)");
            $this->db->exec("DELETE FROM matches WHERE Id_package NOT IN (SELECT Id FROM packages)");
            $this->db->exec("DELETE FROM vulnerabilities WHERE Id NOT IN (SELECT Vulnerability_id FROM matches)");
            $this->db->exec("DELETE FROM os WHERE (Os_family, Os_version) NOT IN (SELECT Os_family, Os_version FROM packages)");
        });
    }

    /**
     *  Run a function in a transaction, rolled back if the function fails
     */
    private function transaction(callable $function) : void
    {
        $this->db->exec("BEGIN IMMEDIATE TRANSACTION");

        try {
            $function();
            $this->db->exec("COMMIT");
        } catch (Exception $e) {
            $this->db->exec("ROLLBACK");
            throw $e;
        }
    }
}
