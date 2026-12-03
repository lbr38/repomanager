<?php
/**
 *  6.4.0 update
 */

/**
 *  Add ALPINE_REPO column to settings table: enable Alpine Linux repositories (mirrors only)
 *  Enabled by default, as the other package types on a new installation
 */
if (!$this->db->columnExist('settings', 'ALPINE_REPO')) {
    try {
        $this->db->exec("ALTER TABLE settings ADD COLUMN ALPINE_REPO CHAR(5)");
        $this->db->exec("UPDATE settings SET ALPINE_REPO = 'true'");
    } catch (Exception $e) {
        throw new Exception('could not add ALPINE_REPO column to settings table');
    }
}

/**
 *  Add OPENBSD_REPO column to settings table: enable OpenBSD repositories (mirrors only)
 *  Enabled by default, as the other package types on a new installation
 */
if (!$this->db->columnExist('settings', 'OPENBSD_REPO')) {
    try {
        $this->db->exec("ALTER TABLE settings ADD COLUMN OPENBSD_REPO CHAR(5)");
        $this->db->exec("UPDATE settings SET OPENBSD_REPO = 'true'");
    } catch (Exception $e) {
        throw new Exception('could not add OPENBSD_REPO column to settings table');
    }
}

/**
 *  Add FREEBSD_REPO column to settings table: enable FreeBSD repositories (mirrors only)
 *  Enabled by default, as the other package types on a new installation
 */
if (!$this->db->columnExist('settings', 'FREEBSD_REPO')) {
    try {
        $this->db->exec("ALTER TABLE settings ADD COLUMN FREEBSD_REPO CHAR(5)");
        $this->db->exec("UPDATE settings SET FREEBSD_REPO = 'true'");
    } catch (Exception $e) {
        throw new Exception('could not add FREEBSD_REPO column to settings table');
    }
}

/**
 *  Host packages: names, versions and repositories were escaped (htmlspecialchars) when stored, and are now escaped when printed
 *  Decode the values stored by previous versions, otherwise they would be escaped twice and would not match the values sent by the hosts
 *  Only values containing '&' can have been modified by the escaping
 */
try {
    $hostsDb = new \Models\Connection('hosts');
    $result = $hostsDb->query("SELECT Id FROM hosts");
    $hostIds = [];

    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $hostIds[] = $row['Id'];
    }
} catch (Exception $e) {
    throw new Exception('could not retrieve hosts list: ' . $e->getMessage());
}

$hostPackagesColumns = [
    'packages'           => ['Name', 'Version'],
    'packages_history'   => ['Name', 'Version'],
    'packages_available' => ['Name', 'Version', 'Repository']
];

foreach ($hostIds as $hostId) {
    // Ignore hosts without database
    if (!file_exists(HOSTS_DIR . '/' . $hostId . '/properties.db')) {
        continue;
    }

    try {
        $hostDb = new \Models\Connection('host', $hostId);

        foreach ($hostPackagesColumns as $table => $columns) {
            foreach ($columns as $column) {
                $result = $hostDb->query("SELECT rowid, " . $column . " FROM " . $table . " WHERE " . $column . " LIKE '%&%'");
                $rows = [];

                while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                    $rows[] = $row;
                }

                foreach ($rows as $row) {
                    $decoded = htmlspecialchars_decode($row[$column], ENT_QUOTES);

                    if ($decoded === $row[$column]) {
                        continue;
                    }

                    $stmt = $hostDb->prepare("UPDATE " . $table . " SET " . $column . " = :value WHERE rowid = :rowid");
                    $stmt->bindValue(':value', $decoded);
                    $stmt->bindValue(':rowid', $row['rowid']);
                    $stmt->execute();
                }
            }
        }

        $hostDb->close();
    } catch (Exception $e) {
        throw new Exception('could not decode packages of host #' . $hostId . ': ' . $e->getMessage());
    }
}

unset($hostsDb, $hostIds, $hostPackagesColumns, $hostDb, $result, $rows, $row, $decoded, $stmt);
