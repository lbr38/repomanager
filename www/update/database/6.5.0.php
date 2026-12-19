<?php
/**
 *  6.5.0 update
 */

/**
 *  Create notifications_read table: notifications marked as read, per user
 */
try {
    $this->db->exec("CREATE TABLE IF NOT EXISTS notifications_read (
    Id_notification INTEGER NOT NULL,
    Id_user INTEGER NOT NULL,
    UNIQUE (Id_notification, Id_user))");
} catch (Exception $e) {
    throw new Exception('could not create notifications_read table: ' . $e->getMessage());
}

/**
 *  Add Audience column to notifications table: 'all' or 'admin' (only visible to administrators)
 */
if (!$this->db->columnExist('notifications', 'Audience')) {
    try {
        $this->db->exec("ALTER TABLE notifications ADD COLUMN Audience CHAR(5) NOT NULL DEFAULT 'all'");
    } catch (Exception $e) {
        throw new Exception('could not add Audience column to notifications table: ' . $e->getMessage());
    }
}

/**
 *  Notifications were marked as read globally (Status column), they are now marked as read per user:
 *  consider already acquitted notifications as read by all existing users, then delete the Status column
 */
if ($this->db->columnExist('notifications', 'Status')) {
    try {
        $this->db->exec("INSERT OR IGNORE INTO notifications_read (Id_notification, Id_user)
        SELECT notifications.Id, users.Id FROM notifications, users WHERE notifications.Status = 'acquitted'");

        $this->db->exec("ALTER TABLE notifications DROP COLUMN Status");
    } catch (Exception $e) {
        throw new Exception('could not migrate read notifications: ' . $e->getMessage());
    }
}

/**
 *  Add Icon column to groups table, in main and hosts databases: icon uploaded for the group (NULL for the default icon)
 */
if (!$this->db->columnExist('groups', 'Icon')) {
    try {
        $this->db->exec("ALTER TABLE groups ADD COLUMN Icon VARCHAR(32)");
    } catch (Exception $e) {
        throw new Exception('could not add Icon column to groups table: ' . $e->getMessage());
    }
}

$hostsDb = new \Models\Connection('hosts');

if (!$hostsDb->columnExist('groups', 'Icon')) {
    try {
        $hostsDb->exec("ALTER TABLE groups ADD COLUMN Icon VARCHAR(32)");
    } catch (Exception $e) {
        throw new Exception('could not add Icon column to hosts groups table: ' . $e->getMessage());
    }
}

/**
 *  Add Os_release column to hosts table: identification fields of /etc/os-release sent by linupdate >= 3.18.0 (JSON)
 */
if (!$hostsDb->columnExist('hosts', 'Os_release')) {
    try {
        $hostsDb->exec("ALTER TABLE hosts ADD COLUMN Os_release TEXT");
    } catch (Exception $e) {
        throw new Exception('could not add Os_release column to hosts table: ' . $e->getMessage());
    }
}

/**
 *  Vulnerability scan of the hosts packages (Trivy): add its settings, the scan and its notifications (new critical vulnerabilities,
 *  daily or weekly report) are disabled by default
 */
foreach (['CVE_SCAN_ENABLED' => ['CHAR(5)', 'false'], 'CVE_SCAN_DB_REPOSITORY' => ['VARCHAR(255)', ''], 'CVE_SCAN_NOTIFY' => ['CHAR(5)', 'false'], 'CVE_SCAN_REPORT' => ['CHAR(5)', 'false'], 'CVE_SCAN_REPORT_TIME' => ['CHAR(5)', '08:00'], 'CVE_SCAN_REPORT_FREQUENCY' => ['VARCHAR(9)', 'daily']] as $column => [$type, $default]) {
    if (!$this->db->columnExist('settings', $column)) {
        try {
            $this->db->exec("ALTER TABLE settings ADD COLUMN " . $column . " " . $type);
            $this->db->exec("UPDATE settings SET " . $column . " = '" . $default . "'");
        } catch (Exception $e) {
            throw new Exception('could not add ' . $column . ' column to settings table: ' . $e->getMessage());
        }
    }
}

/**
 *  Recipients of the new critical vulnerabilities notification: pre-filled with the default contact
 */
if (!$this->db->columnExist('settings', 'CVE_SCAN_NOTIFY_RECIPIENT')) {
    try {
        $this->db->exec("ALTER TABLE settings ADD COLUMN CVE_SCAN_NOTIFY_RECIPIENT VARCHAR(255)");
        $this->db->exec("UPDATE settings SET CVE_SCAN_NOTIFY_RECIPIENT = COALESCE(EMAIL_RECIPIENT, '')");
    } catch (Exception $e) {
        throw new Exception('could not add CVE_SCAN_NOTIFY_RECIPIENT column to settings table: ' . $e->getMessage());
    }
}

/**
 *  The import of CVEs from the NVD (disabled since a previous release) is replaced by the vulnerability scan: delete its settings and tables
 *  CVE_SCAN_HOSTS is not reused, a former 'true' value would enable the scan without the administrator's consent
 */
foreach (['CVE_IMPORT', 'CVE_IMPORT_TIME', 'CVE_SCAN_HOSTS'] as $column) {
    if ($this->db->columnExist('settings', $column)) {
        try {
            $this->db->exec("ALTER TABLE settings DROP COLUMN " . $column);
        } catch (Exception $e) {
            throw new Exception('could not delete ' . $column . ' column from settings table: ' . $e->getMessage());
        }
    }
}

foreach (['cve', 'cve_cpe', 'cve_reference', 'cve_affected_hosts', 'cve_import', 'cve_affected_hosts_import'] as $table) {
    try {
        $this->db->exec("DROP TABLE IF EXISTS " . $table);
    } catch (Exception $e) {
        throw new Exception('could not delete ' . $table . ' table: ' . $e->getMessage());
    }
}
