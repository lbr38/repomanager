<?php

namespace Models;

use Controllers\Database\Log as DbLog;
use SQLite3;
use Exception;

class Connection extends SQLite3
{
    // Schema version of the vulnerabilities database (see generateCveTables())
    private const CVE_SCHEMA_VERSION = 7;
    // Tables of the vulnerabilities database kept when it is created again for another schema version: their data cannot be rebuilt
    private const CVE_KEPT_TABLES = ['history', 'hosts_history'];

    public $required;
    public $count;

    public function __construct(string $database, int|null $databaseId = null, bool $check = true)
    {
        /**
         *  Open database from its name
         *  If database does not exist it is automatically created
         */
        try {
            if (!is_dir(DB_DIR)) {
                if (!mkdir(DB_DIR, 0770, true)) {
                    throw new Exception('Unable to create database directory');
                }
            }

            /**
             *  Open database
             *
             *  Case where database is 'main', it is the main database 'repomanager.db'
             */
            if ($database == 'main') {
                $this->open(DB);
                $this->busyTimeout(30000);
                $this->enableExceptions(true);
                $this->enableWAL();

                /**
                 *  If check is true, check if tables are missing before generating them
                 *  This avoid to execute all CREATE tables queries each time the class is instanciated, and should speed up page loading
                 */
                if ($check) {
                    $this->checkMainTables();
                } else {
                    $this->generateMainTables();
                }

            // Case where database is 'stats', it is the stats database 'repomanager-stats.db'
            } elseif ($database == 'stats') {
                $this->open(STATS_DB);
                $this->busyTimeout(30000);
                $this->enableExceptions(true);
                $this->enableWAL();

                /**
                 *  If check is true, check if tables are missing before generating them
                 *  This avoid to execute all CREATE tables queries each time the class is instanciated, and should speed up page loading
                 */
                if ($check) {
                    $this->checkStatsTables();
                } else {
                    $this->generateStatsTables();
                }

            // Case where database is 'hosts', it is the hosts database 'repomanager-hosts.db'
            } elseif ($database == 'hosts') {
                $this->open(HOSTS_DB);
                $this->busyTimeout(30000);
                $this->enableExceptions(true);
                $this->enableWAL();

                /**
                 *  If check is true, check if tables are missing before generating them
                 *  This avoid to execute all CREATE tables queries each time the class is instanciated, and should speed up page loading
                 */
                if ($check) {
                    $this->checkHostsTables();
                } else {
                    $this->generateHostsTables();
                }

            // Case where database is 'host', it is a host database 'properties.db', databaseId must be set
            } elseif ($database == 'host' and !empty($databaseId)) {
                $this->open(HOSTS_DIR . '/' . $databaseId . '/properties.db');
                $this->busyTimeout(30000);
                $this->enableExceptions(true);
                $this->enableWAL();
                $this->generateHostTables();

            // Case where database is 'ws', it is the websockets database 'repomanager-ws.db'
            } elseif ($database == 'ws') {
                $this->open(WS_DB);
                $this->busyTimeout(30000);
                $this->enableExceptions(true);
                $this->enableWAL();
                $this->generateWsTables();

            // Case where database is 'cve', it is the vulnerabilities database 'repomanager-cve.db'
            } elseif ($database == 'cve') {
                $this->open(CVE_DB);
                $this->busyTimeout(30000);
                $this->enableExceptions(true);
                $this->enableWAL();
                $this->generateCveTables();
            // Case where database is 'task-log', it is a task log database 'task-<databaseId>-log.db'
            } elseif ($database == 'task-log' and !empty($databaseId)) {
                $this->open(MAIN_LOGS_DIR . '/repomanager-task-' . $databaseId . '-log.db');
                $this->busyTimeout(30000);
                $this->enableExceptions(true);
                $this->enableWAL();
                $this->generateTaskLogTables();

            // Case where database is not 'main', 'stats', 'hosts' or 'host'
            } else {
                throw new Exception("unknown database: $database");
            }
        } catch (Exception $e) {
            throw new Exception('Error while opening ' . $database . ' database: ' . $e->getMessage());
        }
    }

    /**
     *  Enable WAL mode
     */
    private function enableWAL(): void
    {
        $this->exec('pragma journal_mode = WAL; pragma synchronous = normal; pragma temp_store = memory; pragma mmap_size = 30000000000;');
    }

    /**
     *  Count the number of tables in the database
     */
    public function countTables(): int
    {
        $result = $this->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");

        return $this->count($result);
    }

    /**
     *  Check if all tables are present in the main database
     */
    public function checkMainTables(): bool
    {
        $this->required = 29;
        $this->count = $this->countTables();

        // If the number of required tables != $required then try to regenerate the tables
        if ($this->count != $this->required) {
            $this->generateMainTables();

            // Count again the number of tables after the regeneration attempt, return false if it's still not good
            $this->count = $this->countTables();

            if ($this->count != $this->required) {
                return false;
            }
        }

        return true;
    }

    /**
     *  Check if all tables are present in the stats database
     */
    public function checkStatsTables(): bool
    {
        $this->required = 5;
        $this->count = $this->countTables();

        // If the number of required tables != $required then try to regenerate the tables
        if ($this->count != $this->required) {
            $this->generateStatsTables();

            // Count again the number of tables after the regeneration attempt, return false if it's still not good
            $this->count = $this->countTables();

            if ($this->count != $this->required) {
                return false;
            }
        }

        return true;
    }

    /**
     *  Check if all tables are present in the hosts database
     */
    public function checkHostsTables(): bool
    {
        $this->required = 5;
        $this->count = $this->countTables();

        // If the number of required tables != $required then try to regenerate the tables
        if ($this->count != $this->required) {
            $this->generateHostsTables();

            // Count again the number of tables after the regeneration attempt, return false if it's still not good
            $this->count = $this->countTables();

            if ($this->count != $this->required) {
                return false;
            }
        }

        return true;
    }

    /**
     *  Check if all tables are present in a ws database
     */
    public function checkWsTables(): bool
    {
        $this->required = 1;
        $this->count = $this->countTables();

        // If the number of required tables != $required then try to regenerate the tables
        if ($this->count != $this->required) {
            $this->generateWsTables();

            // Count again the number of tables after the regeneration attempt, return false if it's still not good
            $this->count = $this->countTables();

            if ($this->count != $this->required) {
                return false;
            }
        }

        return true;
    }

    /**
     *  Generate tables in the main database
     */
    private function generateMainTables(): void
    {
        // repos table
        $this->exec("CREATE TABLE IF NOT EXISTS repos (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Releasever VARCHAR(255),
        Dist VARCHAR(255),
        Section VARCHAR(255),
        Source VARCHAR(255) NOT NULL,
        Package_type VARCHAR(10) NOT NULL,
        Description VARCHAR(255),
        Tags VARCHAR(255),
        Retention INTEGER /* NULL: global setting, -1: keep all */)");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS repos_ALL_index ON repos (Name, Releasever, Dist, Section, Source, Package_type)");

        // repos_snap table
        $this->exec("CREATE TABLE IF NOT EXISTS repos_snap (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Date DATE NOT NULL,
        Time TIME NOT NULL,
        Signed CHAR(5) NOT NULL, /* true, false */
        Arch VARCHAR(255),
        Advanced_params TEXT,
        Type CHAR(6) NOT NULL,
        Reconstruct CHAR(8), /* needed, running, failed */
        Size INTEGER, /* size in bytes */
        Size_human VARCHAR(255), /* human readable size */
        Status CHAR(8) NOT NULL,
        Id_repo INTEGER NOT NULL)");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS idx_repos_snap ON repos_snap (Date, Time, Signed, Arch, Type, Reconstruct, Size, Size_human, Status, Id_repo)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_repos_snap_status_id_repo ON repos_snap (Status, Id_repo)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_repos_snap_id_repo ON repos_snap (Id_repo)");

        // repos_env table
        $this->exec("CREATE TABLE IF NOT EXISTS repos_env (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Env VARCHAR(255),
        Id_snap INTEGER NOT NULL)");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS idx_repos_env ON repos_env (Env, Id_snap)");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS idx_repos_env_id_snap ON repos_env (Id_snap)");

        // mirrors table
        $this->exec("CREATE TABLE IF NOT EXISTS mirrors (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Releasever VARCHAR(255) NOT NULL DEFAULT '', /* rpm release version, alpine branch, empty otherwise */
        Package_type VARCHAR(10) NOT NULL,
        Source VARCHAR(255) NOT NULL,
        Params TEXT, /* JSON */
        Description VARCHAR(255),
        Tags VARCHAR(255),
        Retention INTEGER /* NULL: global setting, -1: keep all */)");

        // Create indexes
        $this->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_mirrors_type_name_releasever ON mirrors (Package_type, Name, Releasever)");

        // mirrors_snap table
        $this->exec("CREATE TABLE IF NOT EXISTS mirrors_snap (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Date DATE NOT NULL,
        Time TIME NOT NULL,
        Size INTEGER, /* size in bytes */
        Status CHAR(8) NOT NULL, /* active, deleted */
        Id_mirror INTEGER NOT NULL)");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS idx_mirrors_snap_status_id_mirror ON mirrors_snap (Status, Id_mirror)");

        // mirrors_env table
        $this->exec("CREATE TABLE IF NOT EXISTS mirrors_env (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Env VARCHAR(255) NOT NULL,
        Id_snap INTEGER NOT NULL)");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS idx_mirrors_env_id_snap ON mirrors_env (Id_snap)");

        // mirror_group_members table (repositories groups members are in group_members)
        $this->exec("CREATE TABLE IF NOT EXISTS mirror_group_members (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Id_mirror INTEGER NOT NULL,
        Id_group INTEGER NOT NULL)");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS idx_mirror_group_members_id_mirror ON mirror_group_members (Id_mirror)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_mirror_group_members_id_group ON mirror_group_members (Id_group)");

        // env table
        $newEnvTable = !$this->tableExist('env');

        $this->exec("CREATE TABLE IF NOT EXISTS env (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Color VARCHAR(255),
        Protected CHAR(5))"); /* true, false */

        // Insert default envs on a new installation only: they must not come back once deleted by the user
        // Single query, for another process creating the tables at the same time not to insert them twice
        if ($newEnvTable) {
            $this->exec("INSERT INTO env (Name, Color)
            SELECT * FROM (VALUES ('preprod', '#ffffff'), ('prod', '#F32F63'))
            WHERE NOT EXISTS (SELECT 1 FROM env)");
        }

        // sources table
        $this->exec("CREATE TABLE IF NOT EXISTS sources (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Definition TEXT,
        Method VARCHAR(255))");

        // users table
        $this->exec("CREATE TABLE IF NOT EXISTS users (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Username VARCHAR(255) NOT NULL,
        Password CHAR(60),
        Api_key CHAR(32),
        First_name VARCHAR(50),
        Last_name VARCHAR(50),
        Email VARCHAR(100),
        Role INTEGER NOT NULL,
        Type CHAR(5) NOT NULL,
        State CHAR(7) NOT NULL)"); /* active / deleted */

        // Create user_permissions table
        $this->exec("CREATE TABLE IF NOT EXISTS user_permissions (
        Permissions VARCHAR(255),
        User_id INTEGER NOT NULL)");

        // Create user_preferences table
        $this->exec("CREATE TABLE IF NOT EXISTS user_preferences (
        Preferences TEXT,
        User_id INTEGER NOT NULL UNIQUE)");

        // user_role table
        $this->exec("CREATE TABLE IF NOT EXISTS user_role (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name CHAR(15) NOT NULL UNIQUE)");

        // If user_role table is empty (just created) then we create default roles
        $result = $this->query("SELECT Id FROM user_role");
        if ($this->isempty($result) === true) {
            // super-administrator role: all permissions
            $this->exec("INSERT INTO user_role ('Name') VALUES ('super-administrator')");

            // administrator role: all permissions except user management (only super-administrator can manage users)
            $this->exec("INSERT INTO user_role ('Name') VALUES ('administrator')");

            // usage role: read-only permissions
            $this->exec("INSERT INTO user_role ('Name') VALUES ('usage')");
        }

        // If users table is empty (just created) then we create admin user (default password 'repomanager' and role n°1 (super-administrator))
        $result = $this->query("SELECT Id FROM users");
        if ($this->isempty($result) === true) {
            $password_hashed = '$2y$10$FD6/70o2nXPf76SAPYIGSutauQ96LqKie5PLanoYBNbCWen492cX6';

            try {
                $stmt = $this->prepare("INSERT INTO users ('Username', 'Password', 'First_name', 'Role', 'State', 'Type') VALUES ('admin', :password_hashed, 'Administrator', '1', 'active', 'local')");
                $stmt->bindValue(':password_hashed', $password_hashed);
                $stmt->execute();
            } catch (Exception $e) {
                DbLog::error($e);
            }
        }

        // history table
        $this->exec("CREATE TABLE IF NOT EXISTS history (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Date DATE NOT NULL,
        Time TIME NOT NULL,
        Id_user INTEGER NOT NULL,
        Username VARCHAR(255),
        Ip VARCHAR(255),
        Ip_forwarded VARCHAR(255),
        User_agent VARCHAR(255),
        Action VARCHAR(255) NOT NULL,
        State CHAR(7), /* success or error */
        Category VARCHAR(255),
        Details TEXT)"); /* JSON: changes (before/after values) and parameters of the action */

        // Index used to count recent failed authentications
        $this->exec("CREATE INDEX IF NOT EXISTS history_date_time ON history (Date, Time)");

        // groups table (Icon: name of the icon uploaded for the group, NULL for the default icon)
        $this->exec("CREATE TABLE IF NOT EXISTS groups (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255) UNIQUE NOT NULL,
        Icon VARCHAR(32))");

        // group_members table
        $this->exec("CREATE TABLE IF NOT EXISTS group_members (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Id_repo INTEGER NOT NULL,
        Id_group INTEGER NOT NULL);");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS group_members_id_repo_index ON group_members (Id_repo)");
        $this->exec("CREATE INDEX IF NOT EXISTS group_members_id_group_index ON group_members (Id_group)");

        // group_repos_order table: order of the repositories and mirrors of each group on the repositories list (drag and drop)
        $this->exec("CREATE TABLE IF NOT EXISTS group_repos_order (
        Id_group INTEGER NOT NULL UNIQUE, /* 0: 'Default' group (repositories and mirrors member of no group) */
        Repos TEXT NOT NULL)"); /* JSON: ordered list of the repositories Ids, mirrors Ids are prefixed with 'mirror-' */

        $this->exec("CREATE TABLE IF NOT EXISTS tasks (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Type CHAR(9), /* immediate, scheduled */
        Date DATE,
        Time TIME,
        Raw_params TEXT NOT NULL,
        Duration INTEGER,
        Status CHAR(9), /* new, scheduled, running, done, stopped */
        Parent_task_id INTEGER,
        Relaunched_from_task_id INTEGER,
        Launched_by VARCHAR(255))");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS tasks_rawparams_status ON tasks (Raw_params, Status)");
        $this->exec("CREATE INDEX IF NOT EXISTS tasks_status ON tasks (Status)");
        $this->exec("CREATE INDEX IF NOT EXISTS tasks_parent_task_id ON tasks (Parent_task_id)");
        // TODO 6.2+
        // $this->exec("CREATE INDEX IF NOT EXISTS tasks_relaunched_from_task_id ON tasks (Relaunched_from_task_id)");

        // profile_settings table
        $this->exec("CREATE TABLE IF NOT EXISTS profile_settings (
        Package_type VARCHAR(255))");

        // If profile_settings table is empty (just created) then we populate it
        $result = $this->query("SELECT * FROM profile_settings");
        if ($this->isempty($result) === true) {
            $this->exec("INSERT INTO profile_settings (Package_type) VALUES ('deb,rpm')");
        }

        // profile table
        $this->exec("CREATE TABLE IF NOT EXISTS profile (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Package_exclude VARCHAR(255),
        Package_exclude_major VARCHAR(255),
        Service_reload VARCHAR(255),
        Service_restart VARCHAR(255),
        Notes VARCHAR(255))");

        // profile_repo_members table
        $this->exec("CREATE TABLE IF NOT EXISTS profile_repo_members (
        Id_profile INTEGER NOT NULL,
        Id_repo INTEGER NOT NULL)");

        // profile_package table
        $this->exec("CREATE TABLE IF NOT EXISTS profile_package (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255) UNIQUE NOT NULL)");

        // If profile_package table is empty (just created) then we populate it
        $result = $this->query("SELECT Id FROM profile_package");
        if ($this->isempty($result) === true) {
            $this->exec("INSERT INTO profile_package (Name) VALUES ('apache'), ('httpd'), ('php'), ('php-fpm'), ('mysql'), ('fail2ban'), ('nrpe'), ('munin-node'), ('node'), ('newrelic'), ('nginx'), ('haproxy'), ('netdata'), ('nfs'), ('rsnapshot'), ('kernel'), ('java'), ('redis'), ('varnish'), ('mongo'), ('rabbit'), ('clamav'), ('clam'), ('gpg'), ('gnupg')");
        }

        // profile_service table
        $this->exec("CREATE TABLE IF NOT EXISTS profile_service (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255) UNIQUE NOT NULL)");

        // If profile_service table is empty (just created) then we populate it
        $result = $this->query("SELECT Id FROM profile_service");
        if ($this->isempty($result) === true) {
            $this->exec("INSERT INTO profile_service (Name) VALUES ('apache'), ('httpd'), ('php-fpm'), ('mysqld'), ('fail2ban'), ('nrpe'), ('munin-node'), ('nginx'), ('haproxy'), ('netdata'), ('nfsd'), ('redis'), ('varnish'), ('mongod'), ('clamd')");
        }

        // Create system_monitoring table
        $this->exec("CREATE TABLE IF NOT EXISTS system_monitoring (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Timestamp VARCHAR(255) NOT NULL,
        Cpu_usage REAL,
        Memory_usage REAL,
        Disk_usage REAL)");

        // Create indexes on system_monitoring table
        $this->exec("CREATE INDEX IF NOT EXISTS system_monitoring_index ON system_monitoring (Timestamp, Cpu_usage, Memory_usage, Disk_usage)");

        // notifications table
        $this->exec("CREATE TABLE IF NOT EXISTS notifications (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Id_notification CHAR(5) NOT NULL,
        Title VARCHAR(255) NOT NULL,
        Message VARCHAR(255) NOT NULL,
        Audience CHAR(5) NOT NULL DEFAULT 'all')"); /* all, admin */

        // notifications_read table: notifications marked as read, per user
        $this->exec("CREATE TABLE IF NOT EXISTS notifications_read (
        Id_notification INTEGER NOT NULL,
        Id_user INTEGER NOT NULL,
        UNIQUE (Id_notification, Id_user))");

        // settings table
        $this->exec("CREATE TABLE IF NOT EXISTS settings (
        /* General settings */
        DEBUG_MODE CHAR(5),
        TIMEZONE VARCHAR(255),
        EMAIL_RECIPIENT VARCHAR(255),
        SESSION_TIMEOUT INTEGER,
        PROXY VARCHAR(255),
        LOGIN_BANNER VARCHAR(255),
        TASK_EXECUTION_MEMORY_LIMIT INTEGER,
        TASK_QUEUING CHAR(5),
        TASK_QUEUING_MAX_SIMULTANEOUS INTEGER,
        TASK_CLEAN_OLDER_THAN INTEGER,
        /* Repo settings */
        REPO_DEDUPLICATION CHAR(5), /* true, false */
        RETENTION INTEGER,
        REPO_CONF_FILES_PREFIX VARCHAR(255),
        /* Mirroring */
        MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT INTEGER,
        MIRRORING_PACKAGE_DOWNLOAD_RETRIES INTEGER,
        MIRRORING_PACKAGE_CHECKSUM_FAILURE VARCHAR(20), /* error, ignore, keep */
        /* RPM */
        RPM_REPO CHAR(5),
        RPM_SIGN_PACKAGES CHAR(5),
        RELEASEVER CHAR(5),
        RPM_DEFAULT_ARCH VARCHAR(255),
        RPM_MISSING_SIGNATURE VARCHAR(255), /* download, ignore, error */
        RPM_INVALID_SIGNATURE VARCHAR(255), /* download, ignore, error */
        RPM_SIGNATURE_FAIL VARCHAR(255), /* keep, ignore, error */
        /* DEB */
        DEB_REPO CHAR(5),
        DEB_SIGN_REPO CHAR(5),
        DEB_DEFAULT_ARCH VARCHAR(255),
        DEB_ALLOW_EMPTY_REPO CHAR(5),
        DEB_INVALID_SIGNATURE VARCHAR(255), /* ignore, error */
        /* ARCH */
        ARCH_REPO CHAR(5),
        /* ALPINE */
        ALPINE_REPO CHAR(5),
        /* OPENBSD */
        OPENBSD_REPO CHAR(5),
        /* FREEBSD */
        FREEBSD_REPO CHAR(5),
        /* GPG signing key */
        GPG_SIGNING_KEYID VARCHAR(255),
        /* Scheduled tasks settings */
        SCHEDULED_TASKS_REMINDERS CHAR(5),
        /* Statistics & metrics settings */
        STATS_ENABLED CHAR(5),
        /* Hosts and profiles settings */
        MANAGE_HOSTS CHAR(5),
        /* CVE settings: vulnerability scan of the hosts packages, Trivy database repository (empty = Trivy default) */
        CVE_SCAN_ENABLED CHAR(5),
        CVE_SCAN_DB_REPOSITORY VARCHAR(255),
        CVE_SCAN_NOTIFY CHAR(5), /* email the new critical vulnerabilities to CVE_SCAN_NOTIFY_RECIPIENT */
        CVE_SCAN_NOTIFY_RECIPIENT VARCHAR(255),
        CVE_SCAN_REPORT CHAR(5), /* email a report of the vulnerabilities of the hosts to CVE_SCAN_NOTIFY_RECIPIENT */
        CVE_SCAN_REPORT_TIME CHAR(5), /* time of the report (HH:MM), the vulnerabilities are recorded every day at this time */
        CVE_SCAN_REPORT_FREQUENCY VARCHAR(9), /* daily, or the day of the weekly report (monday to sunday) */
        /* OIDC settings */
        OIDC_ENABLED CHAR(5),
        SSO_OIDC_ONLY CHAR(5),
        OIDC_PROVIDER_URL VARCHAR(255),
        OIDC_AUTHORIZATION_ENDPOINT VARCHAR(255),
        OIDC_TOKEN_ENDPOINT VARCHAR(255),
        OIDC_USERINFO_ENDPOINT VARCHAR(255),
        OIDC_SCOPES VARCHAR(255),
        OIDC_CLIENT_ID VARCHAR(255),
        OIDC_CLIENT_SECRET VARCHAR(255),
        OIDC_USERNAME VARCHAR(255),
        OIDC_FIRST_NAME VARCHAR(255),
        OIDC_LAST_NAME VARCHAR(255),
        OIDC_EMAIL VARCHAR(255),
        OIDC_GROUPS VARCHAR(255),
        OIDC_GROUP_ADMINISTRATOR VARCHAR(255),
        OIDC_GROUP_SUPER_ADMINISTRATOR VARCHAR(255),
        OIDC_HTTP_PROXY VARCHAR(255),
        OIDC_CERT_PATH VARCHAR(255))");

        // If settings table is empty then populate it
        $result = $this->query("SELECT * FROM settings");
        if ($this->isempty($result) === true) {
            // Set default values
            $fqdn = 'localhost';

            // FQDN file is created on container startup (entrypoint)
            if (file_exists(ROOT . '/.fqdn')) {
                $fqdn = trim(file_get_contents(ROOT . '/.fqdn'));
            }

            // GPG key Id
            $gpgKeyId = 'repomanager@' . $fqdn;

            /**
             *  For each OIDC setting, use the value from custom settings file (app.yaml) if defined, otherwise use default value
             *  (if a value was not defined, it means that there was no app.yaml file or the value was not defined in it)
             */
            $oidcEnabled = defined('OIDC_ENABLED') ? OIDC_ENABLED : 'false';
            $ssoOidcOnly = defined('SSO_OIDC_ONLY') ? SSO_OIDC_ONLY : 'false';
            $oidcProviderUrl = defined('OIDC_PROVIDER_URL') ? OIDC_PROVIDER_URL : '';
            $oidcAuthorizationEndpoint = defined('OIDC_AUTHORIZATION_ENDPOINT') ? OIDC_AUTHORIZATION_ENDPOINT : '';
            $oidcTokenEndpoint = defined('OIDC_TOKEN_ENDPOINT') ? OIDC_TOKEN_ENDPOINT : '';
            $oidcUserinfoEndpoint = defined('OIDC_USERINFO_ENDPOINT') ? OIDC_USERINFO_ENDPOINT : '';
            $oidcScopes = defined('OIDC_SCOPES') ? OIDC_SCOPES : 'groups,email,profile';
            $oidcClientId = defined('OIDC_CLIENT_ID') ? OIDC_CLIENT_ID : '';
            $oidcClientSecret = defined('OIDC_CLIENT_SECRET') ? OIDC_CLIENT_SECRET : '';
            $oidcUsername = defined('OIDC_USERNAME') ? OIDC_USERNAME : 'preferred_username';
            $oidcFirstName = defined('OIDC_FIRST_NAME') ? OIDC_FIRST_NAME : 'given_name';
            $oidcLastName = defined('OIDC_LAST_NAME') ? OIDC_LAST_NAME : 'family_name';
            $oidcEmail = defined('OIDC_EMAIL') ? OIDC_EMAIL : 'email';
            $oidcGroups = defined('OIDC_GROUPS') ? OIDC_GROUPS : 'groups';
            $oidcGroupAdministrator = defined('OIDC_GROUP_ADMINISTRATOR') ? OIDC_GROUP_ADMINISTRATOR : 'administrator';
            $oidcGroupSuperAdministrator = defined('OIDC_GROUP_SUPER_ADMINISTRATOR') ? OIDC_GROUP_SUPER_ADMINISTRATOR : 'super-administrator';
            $oidcHttpProxy = defined('OIDC_HTTP_PROXY') ? OIDC_HTTP_PROXY : '';
            $oidcCertPath = defined('OIDC_CERT_PATH') ? OIDC_CERT_PATH : '';

            $this->exec("INSERT INTO settings (
                EMAIL_RECIPIENT,
                SESSION_TIMEOUT,
                DEBUG_MODE,
                REPO_DEDUPLICATION,
                REPO_CONF_FILES_PREFIX,
                TIMEZONE,
                TASK_EXECUTION_MEMORY_LIMIT,
                TASK_QUEUING,
                TASK_QUEUING_MAX_SIMULTANEOUS,
                TASK_CLEAN_OLDER_THAN,
                MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT,
                MIRRORING_PACKAGE_DOWNLOAD_RETRIES,
                MIRRORING_PACKAGE_CHECKSUM_FAILURE,
                RPM_REPO,
                RPM_SIGN_PACKAGES,
                RELEASEVER,
                RPM_DEFAULT_ARCH,
                RPM_MISSING_SIGNATURE,
                RPM_INVALID_SIGNATURE,
                RPM_SIGNATURE_FAIL,
                DEB_REPO,
                DEB_SIGN_REPO,
                DEB_DEFAULT_ARCH,
                DEB_ALLOW_EMPTY_REPO,
                DEB_INVALID_SIGNATURE,
                ARCH_REPO,
                ALPINE_REPO,
                OPENBSD_REPO,
                FREEBSD_REPO,
                GPG_SIGNING_KEYID,
                SCHEDULED_TASKS_REMINDERS,
                RETENTION,
                STATS_ENABLED,
                MANAGE_HOSTS,
                CVE_SCAN_ENABLED,
                CVE_SCAN_DB_REPOSITORY,
                CVE_SCAN_NOTIFY,
                CVE_SCAN_NOTIFY_RECIPIENT,
                CVE_SCAN_REPORT,
                CVE_SCAN_REPORT_TIME,
                CVE_SCAN_REPORT_FREQUENCY,
                OIDC_ENABLED,
                SSO_OIDC_ONLY,
                OIDC_PROVIDER_URL,
                OIDC_AUTHORIZATION_ENDPOINT,
                OIDC_TOKEN_ENDPOINT,
                OIDC_USERINFO_ENDPOINT,
                OIDC_SCOPES,
                OIDC_CLIENT_ID,
                OIDC_CLIENT_SECRET,
                OIDC_USERNAME,
                OIDC_FIRST_NAME,
                OIDC_LAST_NAME,
                OIDC_EMAIL,
                OIDC_GROUPS,
                OIDC_GROUP_ADMINISTRATOR,
                OIDC_GROUP_SUPER_ADMINISTRATOR,
                OIDC_HTTP_PROXY,
                OIDC_CERT_PATH
            )
            VALUES (
                '',
                '3600',
                'false',
                'true',
                'repomanager-',
                'Europe/Paris',
                '512',
                'false',
                '3',
                '730',
                '300',
                '3',
                'error',
                'true',
                'true',
                '10',
                'noarch,x86_64',
                'error',
                'error',
                'error',
                'true',
                'true',
                'amd64',
                'false',
                'error',
                'true',
                'true',
                'true',
                'true',
                '$gpgKeyId',
                'true',
                '3',
                'true',
                'true',
                'false',
                '',
                'false',
                '',
                'false',
                '08:00',
                'daily',
                '$oidcEnabled',
                '$ssoOidcOnly',
                '$oidcProviderUrl',
                '$oidcAuthorizationEndpoint',
                '$oidcTokenEndpoint',
                '$oidcUserinfoEndpoint',
                '$oidcScopes',
                '$oidcClientId',
                '$oidcClientSecret',
                '$oidcUsername',
                '$oidcFirstName',
                '$oidcLastName',
                '$oidcEmail',
                '$oidcGroups',
                '$oidcGroupAdministrator',
                '$oidcGroupSuperAdministrator',
                '$oidcHttpProxy',
                '$oidcCertPath'
            )");
        }

        // Generate logs table if not exists
        $this->exec("CREATE TABLE IF NOT EXISTS logs (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Date DATE NOT NULL,
        Time TIME NOT NULL,
        Type CHAR(5) NOT NULL, /* info, error */
        Component VARCHAR(255),
        Message VARCHAR(255) NOT NULL,
        Details TEXT,
        Status CHAR(9) NOT NULL)"); /* new, acquitted */

        // Generate layout_container_state table if not exists
        $this->exec("CREATE TABLE IF NOT EXISTS layout_container_state (
        Container VARCHAR(255) NOT NULL)");
    }

    /**
     *  Generate tables in the stats database
     */
    private function generateStatsTables(): void
    {
        // stats table
        $this->exec("CREATE TABLE IF NOT EXISTS repo_stats (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Timestamp INTEGER NOT NULL,
        Snapshot_date DATE NOT NULL,
        Snapshot_size INTEGER NOT NULL,
        Snapshot_packages_count INTEGER NOT NULL,
        Id_repo INTEGER NOT NULL)");

        // access_deb table
        $this->exec("CREATE TABLE IF NOT EXISTS access_deb (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Timestamp INTEGER NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Dist VARCHAR(255) NOT NULL,
        Section VARCHAR(255) NOT NULL,
        Env VARCHAR(255) NOT NULL,
        Source VARCHAR(255) NOT NULL,
        IP VARCHAR(16) NOT NULL,
        Request VARCHAR(255) NOT NULL,
        Request_result VARCHAR(8) NOT NULL)");

        // access_rpm table
        $this->exec("CREATE TABLE IF NOT EXISTS access_rpm (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Timestamp INTEGER NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Releasever VARCHAR(255) NOT NULL,
        Env VARCHAR(255) NOT NULL,
        Source VARCHAR(255) NOT NULL,
        IP VARCHAR(16) NOT NULL,
        Request VARCHAR(255) NOT NULL,
        Request_result VARCHAR(8) NOT NULL)");

        // access_mirror table, mirrors are identified by their Id (a deb mirror can contain several distributions)
        $this->exec("CREATE TABLE IF NOT EXISTS access_mirror (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Timestamp INTEGER NOT NULL,
        Id_mirror INTEGER NOT NULL,
        Env VARCHAR(255) NOT NULL,
        Source VARCHAR(255) NOT NULL,
        IP VARCHAR(16) NOT NULL,
        Request VARCHAR(255) NOT NULL,
        Request_result VARCHAR(8) NOT NULL)");

        // access_queue table
        $this->exec("CREATE TABLE IF NOT EXISTS access_queue (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Request VARCHAR(255) NOT NULL)");

        // Create indexes
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_deb ON access_deb (Name, Dist, Section, Env, Source, IP, Request, Request_result, Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_rpm ON access_rpm (Name, Releasever, Env, Source, IP, Request, Request_result, Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_repo_stats ON repo_stats (Snapshot_date, Snapshot_size, Snapshot_packages_count, Id_repo, Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_repo_stats_id_repo ON repo_stats (Id_repo)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_repo_stats_timestamp ON repo_stats (Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_rpm_timestamp ON access_rpm (Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_deb_timestamp ON access_deb (Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_rpm_name_releasever_timestamp ON access_rpm (Name, Releasever, Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_deb_name_dist_section_timestamp ON access_deb (Name, Dist, Section, Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_rpm_name_releasever_env_timestamp ON access_rpm (Name, Releasever, Env, Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_deb_name_dist_section_env_timestamp ON access_deb (Name, Dist, Section, Env, Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_mirror_timestamp ON access_mirror (Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_mirror_id_mirror_timestamp ON access_mirror (Id_mirror, Timestamp)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_access_mirror_id_mirror_env_timestamp ON access_mirror (Id_mirror, Env, Timestamp)");
    }

    /**
     *  Generate tables in the hosts database
     */
    private function generateHostsTables(): void
    {
        // requests table
        $this->exec("CREATE TABLE IF NOT EXISTS requests (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Date DATE NOT NULL,
        Time TIME NOT NULL,
        Request VARCHAR(255) NOT NULL,
        Status VARCHAR(255) NOT NULL, /* new, sent, received, failed, completed */
        Info VARCHAR(255), /* error or info message */
        Response VARCHAR(255),
        Response_json VARCHAR(255),
        Retry INTEGER NOT NULL,
        Next_retry VARCHAR(255),
        Id_host INTEGER NOT NULL)");

        // hosts table
        $this->exec("CREATE TABLE IF NOT EXISTS hosts (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Ip VARCHAR(15) NOT NULL,
        Hostname VARCHAR(255) NOT NULL,
        Os VARCHAR(255),
        Os_version VARCHAR(255),
        Os_family VARCHAR(255),
        Cpu VARCHAR(255),
        Ram VARCHAR(255),
        Network VARCHAR(255),
        Kernel VARCHAR(255),
        Arch CHAR(10),
        Type VARCHAR(255),
        Profile VARCHAR(255),
        Env VARCHAR(255),
        AuthId VARCHAR(255),
        Token VARCHAR(255),
        Online_status CHAR(8), /* online / unreachable */
        Online_status_date DATE,
        Online_status_time TIME,
        Reboot_required CHAR(5),
        Uptime VARCHAR(255),
        Agent_version VARCHAR(255),
        Public_ip VARCHAR(255),
        Description VARCHAR(255),
        Tags VARCHAR(255),
        Os_release TEXT)"); /* identification fields of /etc/os-release sent by linupdate >= 3.18.0 (JSON) */

        // groups table (Icon: name of the icon uploaded for the group, NULL for the default icon)
        $this->exec("CREATE TABLE IF NOT EXISTS groups (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255) UNIQUE NOT NULL,
        Icon VARCHAR(32))");

        // group_members table
        $this->exec("CREATE TABLE IF NOT EXISTS group_members (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Id_host INTEGER NOT NULL,
        Id_group INTEGER NOT NULL)");

        // settings table
        $this->exec("CREATE TABLE IF NOT EXISTS settings (settings TEXT)");

        // Insert default values in settings table, if empty
        if ($this->isempty($this->query("SELECT * FROM settings"))) {
            $this->exec("INSERT INTO settings (settings) VALUES ('{}')");
        }

        // Create indexes
        // hosts table indexes:
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts ON hosts (Ip, Hostname, Os, Os_version, Os_family, Kernel, Arch, Type, Profile, Env, AuthId, Token, Online_status, Online_status_date, Online_status_time, Reboot_required, Agent_version)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_authid ON hosts (AuthId)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_token ON hosts (Token)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_authid_token ON hosts (AuthId, Token)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_hostname ON hosts (Hostname)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_os_version ON hosts (Os, Os_version)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_kernel ON hosts (Kernel)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_arch ON hosts (Arch)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_profile ON hosts (Profile)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_env ON hosts (Env)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_hosts_status_online_date_time ON hosts (Online_status, Online_status_date, Online_status_time)");
        // groups table indexes:
        $this->exec("CREATE INDEX IF NOT EXISTS idx_groups ON groups (Name)");
        // group_members table indexes:
        $this->exec("CREATE INDEX IF NOT EXISTS idx_group_members ON group_members (Id_host, Id_group)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_group_members_id_host ON group_members (Id_host)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_group_members_id_group ON group_members (Id_group)");
        // requests table indexes:
        $this->exec("CREATE INDEX IF NOT EXISTS idx_requests_id_host ON requests (Id_host)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_requests_status ON requests (Status)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_requests_date_time ON requests (Date, Time)");
    }

    /**
     *  Generate tables in the database dedicated to a host
     *  This function is public because it can be called when resetting a host
     */
    public function generateHostTables(): void
    {
        // packages table, inventory of all packages installed on the host
        $this->exec("CREATE TABLE IF NOT EXISTS packages (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255),
        Version VARCHAR(255),
        State VARCHAR(255),
        Type VARCHAR(255),
        Security CHAR(5), /* true, false */
        Date DATE NOT NULL,
        Time TIME NOT NULL,
        Id_event INTEGER)");

        // history table, history of all packages installed on the host (installed, updated, removed)
        $this->exec("CREATE TABLE IF NOT EXISTS packages_history (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Name VARCHAR(255),
        Version VARCHAR(255),
        State VARCHAR(255),
        Type VARCHAR(255),
        Security CHAR(5), /* true, false */
        Date DATE NOT NULL,
        Time TIME NOT NULL,
        Id_event INTEGER)");

        // packages_available table, available packages for update
        $this->exec("CREATE TABLE IF NOT EXISTS packages_available (
        Name VARCHAR(255),
        Version VARCHAR(255),
        Security CHAR(5), /* true, false */
        Repository VARCHAR(255))");

        /**
         *  packages_inventory table, current inventory of the packages installed on the host, replaced by each inventory sent by the host
         *  One row per installed package (several versions of a package can be installed, e.g. kernels), empty values when unknown:
         *  Name without the architecture suffix, Version without the architecture ([epoch:]version[-release]),
         *  source package (Source_name, Source_version), Maintainer (deb), Vendor and Modularity_label (rpm): sent by linupdate >= 3.18.0
         */
        $this->exec("CREATE TABLE IF NOT EXISTS packages_inventory (
        Name VARCHAR(255) NOT NULL,
        Arch VARCHAR(255) NOT NULL,
        Version VARCHAR(255) NOT NULL,
        Source_name VARCHAR(255) NOT NULL,
        Source_version VARCHAR(255) NOT NULL,
        Maintainer VARCHAR(255) NOT NULL,
        Vendor VARCHAR(255) NOT NULL,
        Modularity_label VARCHAR(255) NOT NULL)");

        // packages_inventory_info table, a single row describing the current inventory
        $this->exec("CREATE TABLE IF NOT EXISTS packages_inventory_info (
        Format VARCHAR(6) NOT NULL, /* full (linupdate >= 3.18.0, with the packages details), legacy (name and version only) */
        Date DATE NOT NULL,
        Time TIME NOT NULL)");

        // events table
        $this->exec("CREATE TABLE IF NOT EXISTS events (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Date DATE NOT NULL,
        Time TIME NOT NULL,
        Date_end DATE NOT NULL,
        Time_end TIME NOT NULL,
        Report VARCHAR(255),
        Command VARCHAR(255),
        Status VARCHAR(7))"); /* error / warning / unknown / done */

        // Create indexes
        // packages table indexes:
        $this->exec("CREATE INDEX IF NOT EXISTS host_packages_available_name_version ON packages_available (Name, Version);");
        $this->exec("CREATE INDEX IF NOT EXISTS host_packages_name_version ON packages (Name, Version);");
        $this->exec("CREATE INDEX IF NOT EXISTS host_packages_state ON packages (State);");
        $this->exec("CREATE INDEX IF NOT EXISTS host_packages_id_event_state ON packages (Id_event, State)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_host_packages_state_date_time ON packages (State, Date, Time)");
        // packages_history table indexes:
        $this->exec("CREATE INDEX IF NOT EXISTS host_packages_history_id_event_State ON packages_history (Id_event, State)");
        $this->exec("CREATE INDEX IF NOT EXISTS host_packages_history_name ON packages_history (Name)");
        $this->exec("CREATE INDEX IF NOT EXISTS host_packages_history_state ON packages_history (State)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_host_packages_history_state_date_time ON packages_history (State, Date, Time)");
        // packages_inventory table indexes:
        $this->exec("CREATE INDEX IF NOT EXISTS idx_host_packages_inventory_name ON packages_inventory (Name)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_host_packages_inventory_source_name ON packages_inventory (Source_name)");
    }

    /**
     *  Generate tables in the ws database
     */
    private function generateWsTables(): void
    {
        // ws_connections table
        $this->exec("CREATE TABLE IF NOT EXISTS ws_connections (
        Connection_id INTEGER,
        Type VARCHAR(255),
        Id_host INTEGER,
        Authenticated CHAR(5))"); /* true, false */

        // ws_connections table indexes:
        $this->exec("CREATE INDEX IF NOT EXISTS ws_connections_type ON ws_connections (Type)");
        $this->exec("CREATE INDEX IF NOT EXISTS ws_connections_authenticated ON ws_connections (Authenticated)");
        $this->exec("CREATE INDEX IF NOT EXISTS ws_connections_connection_id ON ws_connections (Connection_id)");
        $this->exec("CREATE INDEX IF NOT EXISTS ws_connections_id_host ON ws_connections (Id_host)");
    }

    /**
     *  Generate tables in the vulnerabilities database, filled by the scan of the hosts packages
     *  Its data is derived from the hosts inventories and the Trivy database: it can be deleted, it is rebuilt by the next scans.
     *  A database of another schema version (user_version) is emptied and created again rather than migrated, except the history
     *  tables (see CVE_KEPT_TABLES): their data cannot be rebuilt, change them with ALTER TABLE here if needed
     */
    private function generateCveTables(): void
    {
        if ((int) $this->querySingle("PRAGMA user_version") == self::CVE_SCHEMA_VERSION) {
            return;
        }

        $this->exec("BEGIN IMMEDIATE TRANSACTION");

        try {
            // Checked again in the transaction: another process may have created the tables meanwhile
            if ((int) $this->querySingle("PRAGMA user_version") != self::CVE_SCHEMA_VERSION) {
                $tables = [];
                $result = $this->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");

                while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                    if (!in_array($row['name'], self::CVE_KEPT_TABLES, true)) {
                        $tables[] = $row['name'];
                    }
                }

                foreach ($tables as $table) {
                    $this->exec('DROP TABLE "' . $table . '"');
                }

                $this->createCveTables();
                $this->exec("PRAGMA user_version = " . self::CVE_SCHEMA_VERSION);
            }

            $this->exec("COMMIT");
        } catch (Exception $e) {
            $this->exec("ROLLBACK");
            throw $e;
        }
    }

    /**
     *  Create the tables of the vulnerabilities database
     */
    private function createCveTables(): void
    {
        // Distinct packages of the hosts, by OS family and version as known by Trivy, shared by the hosts having them
        $this->exec("CREATE TABLE IF NOT EXISTS packages (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Hash CHAR(40) NOT NULL, /* sha1 of the fields below, from Os_family to Modularity_label */
        Os_family VARCHAR(32) NOT NULL,
        Os_version VARCHAR(32) NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Arch VARCHAR(255) NOT NULL,
        Version VARCHAR(255) NOT NULL,
        Source_name VARCHAR(255) NOT NULL,
        Source_version VARCHAR(255) NOT NULL,
        Modularity_label VARCHAR(255) NOT NULL,
        Db_version VARCHAR(64))"); /* version of the Trivy database the package has been scanned with, NULL if never scanned */

        // Vulnerabilities found in each package
        $this->exec("CREATE TABLE IF NOT EXISTS matches (
        Id_package INTEGER NOT NULL,
        Vulnerability_id VARCHAR(255) NOT NULL,
        Status VARCHAR(32) NOT NULL, /* fixed, affected, will_not_fix, fix_deferred, end_of_life, under_investigation... */
        Fixed_version VARCHAR(255) NOT NULL,
        Severity VARCHAR(16) NOT NULL)"); /* CRITICAL, HIGH, MEDIUM, LOW, UNKNOWN (severity given by the distribution if any) */

        // Details of each vulnerability
        $this->exec("CREATE TABLE IF NOT EXISTS vulnerabilities (
        Id VARCHAR(255) PRIMARY KEY NOT NULL,
        Title TEXT NOT NULL,
        Description TEXT NOT NULL,
        Severity VARCHAR(16) NOT NULL,
        Published_date VARCHAR(32) NOT NULL,
        Modified_date VARCHAR(32) NOT NULL,
        Url VARCHAR(255) NOT NULL,
        Details TEXT NOT NULL)"); /* JSON: CVSS scores, references, CWE and severities by vendor */

        // Packages of each host
        $this->exec("CREATE TABLE IF NOT EXISTS hosts_packages (
        Host_id INTEGER NOT NULL,
        Id_package INTEGER NOT NULL,
        Not_running INTEGER NOT NULL DEFAULT 0)"); /* 1: package of an installed kernel not running (see Controllers\Cve\Scan\HostState) */

        // Scan state of each host
        $this->exec("CREATE TABLE IF NOT EXISTS hosts_scan (
        Host_id INTEGER PRIMARY KEY NOT NULL,
        Os_family VARCHAR(32) NOT NULL, /* OS as known by Trivy, empty if not supported */
        Os_version VARCHAR(32) NOT NULL,
        Coverage VARCHAR(16) NOT NULL, /* see Controllers\Cve\Scan\Coverage */
        Inventory_date DATE, /* date and time of the inventory scanned, NULL if the host has no inventory */
        Inventory_time TIME,
        Packages INTEGER NOT NULL, /* packages of the inventory */
        Packages_scanned INTEGER NOT NULL, /* packages scanned (third-party packages and packages not covered are not) */
        Critical INTEGER NOT NULL DEFAULT 0, /* number of vulnerabilities by severity */
        High INTEGER NOT NULL DEFAULT 0,
        Medium INTEGER NOT NULL DEFAULT 0,
        Low INTEGER NOT NULL DEFAULT 0,
        Unknown INTEGER NOT NULL DEFAULT 0,
        Fixable INTEGER NOT NULL DEFAULT 0, /* number of vulnerabilities with a fix available */
        Updatable INTEGER NOT NULL DEFAULT 0, /* number of vulnerabilities by state (see hosts_vulnerabilities) */
        Pending INTEGER NOT NULL DEFAULT 0,
        Reboot INTEGER NOT NULL DEFAULT 0,
        Not_running INTEGER NOT NULL DEFAULT 0,
        Kernel VARCHAR(255) NOT NULL DEFAULT '', /* running kernel release when the host has been checked */
        Date DATE NOT NULL,
        Time TIME NOT NULL)");

        // Updates available in the repositories of each host, as sent by the host (one version per package name)
        $this->exec("CREATE TABLE IF NOT EXISTS hosts_available (
        Host_id INTEGER NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Version VARCHAR(255) NOT NULL)");

        // Vulnerabilities of each host, computed at each scan of the host (the pages listing them for all the hosts read them, not the matches)
        $this->exec("CREATE TABLE IF NOT EXISTS hosts_vulnerabilities (
        Host_id INTEGER NOT NULL,
        Vulnerability_id VARCHAR(255) NOT NULL,
        Level INTEGER NOT NULL, /* highest severity level among the packages of the host: 4 critical, 3 high, 2 medium, 1 low, 0 unknown */
        Fixable INTEGER NOT NULL, /* 1: fixed by the distribution in one of the packages of the host */
        State VARCHAR(16) NOT NULL, /* update, pending, reboot, not-running, empty if none (see Controllers\Cve\Scan\HostState) */
        Version VARCHAR(255) NOT NULL, /* version of the updates fixing it, or of the kernel to reboot on */
        PRIMARY KEY (Host_id, Vulnerability_id)) WITHOUT ROWID");

        // Updates available fixing the vulnerabilities of each host (state update): name of the package to update, vulnerability fixed
        $this->exec("CREATE TABLE IF NOT EXISTS hosts_fixes (
        Host_id INTEGER NOT NULL,
        Name VARCHAR(255) NOT NULL,
        Vulnerability_id VARCHAR(255) NOT NULL,
        PRIMARY KEY (Host_id, Name, Vulnerability_id)) WITHOUT ROWID");

        // Vulnerabilities of all the hosts, computed at the end of each scan from hosts_vulnerabilities (vulnerabilities list)
        $this->exec("CREATE TABLE IF NOT EXISTS vulnerabilities_summary (
        Vulnerability_id VARCHAR(255) PRIMARY KEY NOT NULL,
        Level INTEGER NOT NULL, /* highest severity level among the hosts affected */
        Hosts INTEGER NOT NULL, /* number of hosts affected */
        Fixable_hosts INTEGER NOT NULL, /* number of hosts affected for which the distribution has fixed it */
        Packages TEXT NOT NULL)"); /* names of the packages affected, separated by commas */

        // Hosts to scan again (inventory received, host reset)
        $this->exec("CREATE TABLE IF NOT EXISTS queue (
        Host_id INTEGER PRIMARY KEY NOT NULL,
        Queued_at REAL NOT NULL)"); /* a host queued again during a scan is kept in the queue */

        // OS known by Trivy, whether the distribution still supports it (end of support: no more vulnerability data)
        $this->exec("CREATE TABLE IF NOT EXISTS os (
        Os_family VARCHAR(32) NOT NULL,
        Os_version VARCHAR(32) NOT NULL,
        Eosl CHAR(5) NOT NULL,
        PRIMARY KEY (Os_family, Os_version))");

        // Scan information (name / value)
        $this->exec("CREATE TABLE IF NOT EXISTS info (
        Name VARCHAR(255) PRIMARY KEY NOT NULL,
        Value TEXT NOT NULL)");

        // Vulnerabilities of all the hosts recorded every day at the time of the daily report (see Controllers\Cve\Scan\Report)
        // Kept when the database is created again for another schema version (see CVE_KEPT_TABLES)
        $this->exec("CREATE TABLE IF NOT EXISTS history (
        Date DATE PRIMARY KEY NOT NULL,
        Time TIME NOT NULL,
        Hosts INTEGER NOT NULL, /* hosts scanned */
        Vulnerable_hosts INTEGER NOT NULL, /* hosts scanned having vulnerabilities */
        Critical INTEGER NOT NULL, /* number of vulnerabilities by severity (see vulnerabilities_summary) */
        High INTEGER NOT NULL,
        Medium INTEGER NOT NULL,
        Low INTEGER NOT NULL,
        Unknown INTEGER NOT NULL,
        Fixable INTEGER NOT NULL)"); /* number of vulnerabilities fixed by the distribution for at least one host */

        // Vulnerabilities of each host scanned, recorded with the history above (see hosts_scan), kept as well
        $this->exec("CREATE TABLE IF NOT EXISTS hosts_history (
        Date DATE NOT NULL,
        Host_id INTEGER NOT NULL,
        Critical INTEGER NOT NULL,
        High INTEGER NOT NULL,
        Medium INTEGER NOT NULL,
        Low INTEGER NOT NULL,
        Unknown INTEGER NOT NULL,
        Fixable INTEGER NOT NULL,
        PRIMARY KEY (Date, Host_id)) WITHOUT ROWID");

        // Create indexes
        $this->exec("CREATE UNIQUE INDEX IF NOT EXISTS packages_hash_index ON packages (Hash)");
        $this->exec("CREATE INDEX IF NOT EXISTS packages_os_index ON packages (Os_family, Os_version, Db_version)");
        $this->exec("CREATE INDEX IF NOT EXISTS matches_package_index ON matches (Id_package)");
        $this->exec("CREATE INDEX IF NOT EXISTS matches_vulnerability_index ON matches (Vulnerability_id)");
        $this->exec("CREATE INDEX IF NOT EXISTS hosts_packages_host_index ON hosts_packages (Host_id, Id_package)");
        $this->exec("CREATE INDEX IF NOT EXISTS hosts_packages_package_index ON hosts_packages (Id_package)");
        $this->exec("CREATE INDEX IF NOT EXISTS hosts_available_host_index ON hosts_available (Host_id)");
    }

    /**
     *  Generate tables in the task logs database
     */
    private function generateTaskLogTables(): void
    {
        // steps table
        $this->exec("CREATE TABLE IF NOT EXISTS steps (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Identifier VARCHAR(255),
        Title VARCHAR(255),
        Status CHAR(9), /* running, completed, error */
        Start REAL,
        End REAL,
        Duration REAL,
        Message VARCHAR(255))");

        // substeps table
        $this->exec("CREATE TABLE IF NOT EXISTS substeps (
        Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
        Identifier VARCHAR(255),
        Title VARCHAR(255),
        Note VARCHAR(255),
        Status CHAR(9), /* new, running, completed, error */
        Start REAL,
        End REAL,
        Duration REAL,
        Output TEXT,
        Step_id INTEGER)");

        $this->exec("CREATE INDEX IF NOT EXISTS idx_steps_step_id ON substeps (Step_id)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_substeps_identifier_step_id ON substeps (Identifier, Step_id)");
        $this->exec("CREATE INDEX IF NOT EXISTS idx_substeps_status_step_id ON substeps (Status, Step_id)");
    }

    /**
     *  Return true if result is empty and false if not
     */
    public function isempty($result): bool
    {
        $count = 0;

        // Count the number of rows returned by the query
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $count++;
        }

        // If count == 0 then result is empty
        if ($count == 0) {
            return true;
        }

        return false;
    }

    /**
     *  Return the number of rows resulting from a query
     */
    public function count(object $result): int
    {
        $count = 0;

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $count++;
        }

        return $count;
    }

    /**
     *  Return true if table name exists
     */
    public function tableExist(string $tableName): bool
    {
        $result = $this->query("SELECT name FROM sqlite_master WHERE type='table' AND name='{$tableName}'");

        if ($this->count($result) > 0) {
            return true;
        }

        return false;
    }

    /**
     *  Return true if column name exists in the specified table
     */
    public function columnExist(string $tableName, string $columnName): bool
    {
        $columns = [];

        $result = $this->query("PRAGMA table_info($tableName)");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $columns[] = $row;
        }

        foreach ($columns as $column) {
            if ($column['name'] == $columnName) {
                return true;
            }
        }

        return false;
    }
}
