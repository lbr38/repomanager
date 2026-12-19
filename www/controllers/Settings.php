<?php

namespace Controllers;

use Exception;
use Controllers\Utils\Validate;

class Settings
{
    private $model;

    public function __construct()
    {
        $this->model = new \Models\Settings();
    }

    /**
     *  Get settings
     */
    public function get() : array
    {
        return $this->model->get();
    }

    /**
     *  Apply settings
     */
    public function apply(array $sendSettings) : void
    {
        if (!IS_ADMIN) {
            throw new Exception('You are not allowed to perform this action');
        }

        $settingsToApply = [];

        /**
         *  Main configuration / Global settings
         */
        if (!empty($sendSettings['timezone'])) {
            $timezone = Validate::string($sendSettings['timezone']);

            if (!Validate::alphaNumericHyphen($timezone, ['/'])) {
                throw new Exception('Invalid timezone value for ' . $timezone);
            }

            $settingsToApply['TIMEZONE'] = $timezone;
        }

        if (!empty($sendSettings['emailRecipient'])) {
            foreach ($sendSettings['emailRecipient'] as $email) {
                $emailRecipient = Validate::string($email);

                if (!Validate::alphaNumericHyphen($emailRecipient, ['@', '.'])) {
                    throw new Exception('Invalid email address format for ' . $emailRecipient);
                }
                if (!Validate::email($emailRecipient)) {
                    throw new Exception('Invalid email address format for ' . $emailRecipient);
                }
            }

            $settingsToApply['EMAIL_RECIPIENT'] = implode(',', $sendSettings['emailRecipient']);
        } else {
            $settingsToApply['EMAIL_RECIPIENT'] = '';
        }

        if (!empty($sendSettings['session-timeout'])) {
            if (is_numeric($sendSettings['session-timeout']) and $sendSettings['session-timeout'] >= 15) {
                $settingsToApply['SESSION_TIMEOUT'] = $sendSettings['session-timeout'];
            }
        }

        if (!empty($sendSettings['proxy'])) {
            /**
             *  Check that URL is valid
             */
            if (!preg_match('#^https?://#', $sendSettings['proxy'])) {
                throw new Exception('Proxy URL must start with http(s)://');
            }

            $settingsToApply['PROXY'] = Validate::string($sendSettings['proxy']);
        } else {
            $settingsToApply['PROXY'] = '';
        }

        if (!empty($sendSettings['login-banner'])) {
            $settingsToApply['LOGIN_BANNER'] = Validate::string($sendSettings['login-banner']);
        } else {
            $settingsToApply['LOGIN_BANNER'] = '';
        }

        if (!empty($sendSettings['task-queuing'])) {
            if ($sendSettings['task-queuing'] == 'true') {
                $settingsToApply['TASK_QUEUING'] = 'true';
            } else {
                $settingsToApply['TASK_QUEUING'] = 'false';
            }
        }

        if (!empty($sendSettings['task-queuing-max-simultaneous']) and is_numeric($sendSettings['task-queuing-max-simultaneous']) and $sendSettings['task-queuing-max-simultaneous'] > 0) {
            $settingsToApply['TASK_QUEUING_MAX_SIMULTANEOUS'] = Validate::string($sendSettings['task-queuing-max-simultaneous']);
        }

        if (!empty($sendSettings['task-execution-memory-limit']) and is_numeric($sendSettings['task-execution-memory-limit']) and $sendSettings['task-execution-memory-limit'] > 2) {
            $settingsToApply['TASK_EXECUTION_MEMORY_LIMIT'] = Validate::string($sendSettings['task-execution-memory-limit']);
        }

        if (!empty($sendSettings['task-clean-older-than']) and is_numeric($sendSettings['task-clean-older-than']) and $sendSettings['task-clean-older-than'] >= 1) {
            $settingsToApply['TASK_CLEAN_OLDER_THAN'] = Validate::string($sendSettings['task-clean-older-than']);
        }

        /**
         *  Repositories / Mirroring settings
         */
        if (!empty($sendSettings['repo-deduplication']) and in_array($sendSettings['repo-deduplication'], ['true', 'false'])) {
            $settingsToApply['REPO_DEDUPLICATION'] = $sendSettings['repo-deduplication'];
        }

        if (isset($sendSettings['retention'])) {
            $retention = Validate::string($sendSettings['retention']);

            if (!is_numeric($retention) or $retention < 0) {
                throw new Exception('Invalid retention value');
            }

            $settingsToApply['RETENTION'] = $retention;
        }

        if (isset($sendSettings['repoConfFilesPrefix'])) {
            $repoConfFilesPrefix = Validate::string($sendSettings['repoConfFilesPrefix']);

            if (!Validate::alphaNumericHyphen($repoConfFilesPrefix)) {
                throw new Exception('Invalid prefix value for ' . $repoConfFilesPrefix);
            }

            $settingsToApply['REPO_CONF_FILES_PREFIX'] = $repoConfFilesPrefix;
        }

        if (!empty($sendSettings['mirrorPackageDownloadTimeout'])) {
            if (is_numeric($sendSettings['mirrorPackageDownloadTimeout']) and $sendSettings['mirrorPackageDownloadTimeout'] > 0) {
                $settingsToApply['MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT'] = $sendSettings['mirrorPackageDownloadTimeout'];
            } else {
                $settingsToApply['MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT'] = 300;
            }
        }

        if (!empty($sendSettings['mirror-package-download-retries'])) {
            if (is_numeric($sendSettings['mirror-package-download-retries']) and $sendSettings['mirror-package-download-retries'] > 0) {
                $settingsToApply['MIRRORING_PACKAGE_DOWNLOAD_RETRIES'] = $sendSettings['mirror-package-download-retries'];
            } else {
                $settingsToApply['MIRRORING_PACKAGE_DOWNLOAD_RETRIES'] = 3;
            }
        }

        if (!empty($sendSettings['mirrorPackageChecksumFailure'])) {
            if (in_array($sendSettings['mirrorPackageChecksumFailure'], ['error', 'ignore', 'keep'])) {
                $settingsToApply['MIRRORING_PACKAGE_CHECKSUM_FAILURE'] = $sendSettings['mirrorPackageChecksumFailure'];
            }
        }

        /**
         *  Repositories / RPM
         */
        if (!empty($sendSettings['rpmRepo'])) {
            if ($sendSettings['rpmRepo'] == 'true') {
                $settingsToApply['RPM_REPO'] = 'true';
            } else {
                $settingsToApply['RPM_REPO'] = 'false';
            }
        }

        if (!empty($sendSettings['rpmSignPackages'])) {
            if ($sendSettings['rpmSignPackages'] == "true") {
                $settingsToApply['RPM_SIGN_PACKAGES'] = 'true';
            } else {
                $settingsToApply['RPM_SIGN_PACKAGES'] = 'false';
            }
        }

        if (!empty($sendSettings['releasever']) and is_numeric($sendSettings['releasever'])) {
            $settingsToApply['RELEASEVER'] = $sendSettings['releasever'];
        }

        if (!empty($sendSettings['rpmDefaultArch'])) {
            /**
             *  Convert array to a string with values separated by a comma
             */
            $rpmDefaultArch = Validate::string(implode(',', $sendSettings['rpmDefaultArch']));

            if (!Validate::alphaNumericHyphen($rpmDefaultArch, [','])) {
                throw new Exception('Invalid architecture value for ' . $rpmDefaultArch);
            }

            $settingsToApply['RPM_DEFAULT_ARCH'] = $rpmDefaultArch;
        }

        if (!empty($sendSettings['rpm-missing-signature'])) {
            if (in_array($sendSettings['rpm-missing-signature'], ['download', 'ignore', 'error'])) {
                $settingsToApply['RPM_MISSING_SIGNATURE'] = $sendSettings['rpm-missing-signature'];
            } else {
                $settingsToApply['RPM_MISSING_SIGNATURE'] = 'error';
            }
        }

        if (!empty($sendSettings['rpm-invalid-signature'])) {
            if (in_array($sendSettings['rpm-invalid-signature'], ['download', 'ignore', 'error'])) {
                $settingsToApply['RPM_INVALID_SIGNATURE'] = $sendSettings['rpm-invalid-signature'];
            } else {
                $settingsToApply['RPM_INVALID_SIGNATURE'] = 'error';
            }
        }

        if (!empty($sendSettings['rpm-signature-fail'])) {
            if (in_array($sendSettings['rpm-signature-fail'], ['keep', 'ignore', 'error'])) {
                $settingsToApply['RPM_SIGNATURE_FAIL'] = $sendSettings['rpm-signature-fail'];
            } else {
                $settingsToApply['RPM_SIGNATURE_FAIL'] = 'error';
            }
        }

        /**
         *  Repositories / DEB
         */
        if (!empty($sendSettings['debRepo'])) {
            if ($sendSettings['debRepo'] == 'true') {
                $settingsToApply['DEB_REPO'] = 'true';
            } else {
                $settingsToApply['DEB_REPO'] = 'false';
            }
        }

        if (!empty($sendSettings['debSignRepo'])) {
            if ($sendSettings['debSignRepo'] == "true") {
                $settingsToApply['DEB_SIGN_REPO'] = 'true';
            } else {
                $settingsToApply['DEB_SIGN_REPO'] = 'false';
            }
        }

        if (!empty($sendSettings['debDefaultArch'])) {
            /**
             *  Convert array to a string with values separated by a comma
             */
            $debDefaultArch = Validate::string(implode(',', $sendSettings['debDefaultArch']));

            if (!Validate::alphaNumericHyphen($debDefaultArch, [','])) {
                throw new Exception('Invalid architecture value for ' . $debDefaultArch);
            }

            $settingsToApply['DEB_DEFAULT_ARCH'] = $debDefaultArch;
        }

        if (!empty($sendSettings['deb-allow-empty-repo'])) {
            if ($sendSettings['deb-allow-empty-repo'] == 'true') {
                $settingsToApply['DEB_ALLOW_EMPTY_REPO'] = 'true';
            } else {
                $settingsToApply['DEB_ALLOW_EMPTY_REPO'] = 'false';
            }
        }

        if (!empty($sendSettings['deb-invalid-signature'])) {
            if (in_array($sendSettings['deb-invalid-signature'], ['ignore', 'error'])) {
                $settingsToApply['DEB_INVALID_SIGNATURE'] = $sendSettings['deb-invalid-signature'];
            } else {
                $settingsToApply['DEB_INVALID_SIGNATURE'] = 'error';
            }
        }

        /**
         *  Repositories / ARCH
         */
        if (!empty($sendSettings['archRepo'])) {
            if ($sendSettings['archRepo'] == 'true') {
                $settingsToApply['ARCH_REPO'] = 'true';
            } else {
                $settingsToApply['ARCH_REPO'] = 'false';
            }
        }

        /**
         *  Repositories / ALPINE
         */
        if (!empty($sendSettings['alpineRepo'])) {
            if ($sendSettings['alpineRepo'] == 'true') {
                $settingsToApply['ALPINE_REPO'] = 'true';
            } else {
                $settingsToApply['ALPINE_REPO'] = 'false';
            }
        }

        /**
         *  Repositories / OPENBSD
         */
        if (!empty($sendSettings['openbsdRepo'])) {
            if ($sendSettings['openbsdRepo'] == 'true') {
                $settingsToApply['OPENBSD_REPO'] = 'true';
            } else {
                $settingsToApply['OPENBSD_REPO'] = 'false';
            }
        }

        /**
         *  Repositories / FREEBSD
         */
        if (!empty($sendSettings['freebsdRepo'])) {
            if ($sendSettings['freebsdRepo'] == 'true') {
                $settingsToApply['FREEBSD_REPO'] = 'true';
            } else {
                $settingsToApply['FREEBSD_REPO'] = 'false';
            }
        }

        /**
         *  Repositories / GPG signing key
         */
        if (!empty($sendSettings['gpgKeyID'])) {
            $gpgKeyID = Validate::string($sendSettings['gpgKeyID']);

            if (!Validate::alphaNumericHyphen($gpgKeyID, ['@', '.'])) {
                throw new Exception('Invalid GPG key ID value for ' . $gpgKeyID);
            }

            $settingsToApply['GPG_SIGNING_KEYID'] = $gpgKeyID;
        }

        /**
         *  Repositories / Statistics
         */
        if (!empty($sendSettings['statsEnable'])) {
            if ($sendSettings['statsEnable'] == "true") {
                $settingsToApply['STATS_ENABLED'] = 'true';
            } else {
                $settingsToApply['STATS_ENABLED'] = 'false';
            }
        }

        /**
         *  Scheduled tasks
         */
        if (!empty($sendSettings['scheduled-tasks-reminders'])) {
            if ($sendSettings['scheduled-tasks-reminders'] == "true") {
                $settingsToApply['SCHEDULED_TASKS_REMINDERS'] = 'true';
            } else {
                $settingsToApply['SCHEDULED_TASKS_REMINDERS'] = 'false';
            }
        }

        /**
         *  Hosts & profiles
         */
        if (!empty($sendSettings['manageHosts'])) {
            if ($sendSettings['manageHosts'] == "true") {
                $settingsToApply['MANAGE_HOSTS'] = 'true';
            } else {
                $settingsToApply['MANAGE_HOSTS'] = 'false';
            }
        }

        /**
         *  CVE
         */
        if (!empty($sendSettings['cveScanEnabled'])) {
            if ($sendSettings['cveScanEnabled'] == 'true') {
                $settingsToApply['CVE_SCAN_ENABLED'] = 'true';
            } else {
                $settingsToApply['CVE_SCAN_ENABLED'] = 'false';
            }
        }

        // Email the new critical vulnerabilities to the recipients below
        if (!empty($sendSettings['cveScanNotify'])) {
            if ($sendSettings['cveScanNotify'] == 'true') {
                $settingsToApply['CVE_SCAN_NOTIFY'] = 'true';
            } else {
                $settingsToApply['CVE_SCAN_NOTIFY'] = 'false';
            }
        }

        if (!empty($sendSettings['cveScanNotifyRecipient'])) {
            foreach ($sendSettings['cveScanNotifyRecipient'] as $email) {
                $email = Validate::string($email);

                if (!Validate::alphaNumericHyphen($email, ['@', '.']) or !Validate::email($email)) {
                    throw new Exception('Invalid email address format for ' . $email);
                }
            }

            $settingsToApply['CVE_SCAN_NOTIFY_RECIPIENT'] = implode(',', $sendSettings['cveScanNotifyRecipient']);
        } else {
            $settingsToApply['CVE_SCAN_NOTIFY_RECIPIENT'] = '';
        }

        // Email a report of the vulnerabilities of the hosts to the same recipients, every day or every week, at the time below
        if (!empty($sendSettings['cveScanReport'])) {
            if ($sendSettings['cveScanReport'] == 'true') {
                $settingsToApply['CVE_SCAN_REPORT'] = 'true';
            } else {
                $settingsToApply['CVE_SCAN_REPORT'] = 'false';
            }
        }

        if (!empty($sendSettings['cveScanReportTime'])) {
            if (!is_string($sendSettings['cveScanReportTime']) or !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $sendSettings['cveScanReportTime'])) {
                throw new Exception('Invalid time of the vulnerability report: it must be HH:MM, e.g. 08:00');
            }

            $settingsToApply['CVE_SCAN_REPORT_TIME'] = $sendSettings['cveScanReportTime'];
        }

        // Daily report, or day of the weekly report
        if (!empty($sendSettings['cveScanReportFrequency'])) {
            if (!is_string($sendSettings['cveScanReportFrequency']) or !array_key_exists($sendSettings['cveScanReportFrequency'], \Controllers\Cve\Scan\Report::FREQUENCIES)) {
                throw new Exception('Invalid frequency of the vulnerability report');
            }

            $settingsToApply['CVE_SCAN_REPORT_FREQUENCY'] = $sendSettings['cveScanReportFrequency'];
        }

        // Trivy database repository: empty for the default repositories of Trivy, or OCI repositories separated by commas (by priority)
        if (!empty($sendSettings['cveScanDbRepository'])) {
            $cveScanDbRepositories = array_filter(array_map('trim', explode(',', Validate::string($sendSettings['cveScanDbRepository']))), 'strlen');

            foreach ($cveScanDbRepositories as $repository) {
                if (!preg_match('#^[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._-]+)+(:[A-Za-z0-9._-]+)?$#', $repository)) {
                    throw new Exception('Invalid Trivy database repository: it must be an OCI repository, e.g. registry.example.com/aquasec/trivy-db:2');
                }
            }

            $settingsToApply['CVE_SCAN_DB_REPOSITORY'] = implode(',', $cveScanDbRepositories);
        } else {
            $settingsToApply['CVE_SCAN_DB_REPOSITORY'] = '';
        }

        /**
         * OIDC
         */
        if (!empty($sendSettings['oidcEnable'])) {
            if ($sendSettings['oidcEnable'] == 'true') {
                $settingsToApply['OIDC_ENABLED'] = 'true';
            } else {
                $settingsToApply['OIDC_ENABLED'] = 'false';
            }
        }

        if (!empty($sendSettings['ssoOidcOnly'])) {
            if ($sendSettings['ssoOidcOnly'] == 'true') {
                $settingsToApply['SSO_OIDC_ONLY'] = 'true';
            } else {
                $settingsToApply['SSO_OIDC_ONLY'] = 'false';
            }
        }

        if (isset($sendSettings['oidcProviderUrl'])) {
            $ssoOidcOnly = Validate::string($sendSettings['oidcProviderUrl']);
            $settingsToApply['OIDC_PROVIDER_URL'] = $ssoOidcOnly;
        }

        if (isset($sendSettings['oidcAuthorizationEndpoint'])) {
            $oidcAuthorizationEndpoint = Validate::string($sendSettings['oidcAuthorizationEndpoint']);
            $settingsToApply['OIDC_AUTHORIZATION_ENDPOINT'] = $oidcAuthorizationEndpoint;
        }

        if (isset($sendSettings['oidcTokenEndpoint'])) {
            $oidcTokenEndpoint = Validate::string($sendSettings['oidcTokenEndpoint']);
            $settingsToApply['OIDC_TOKEN_ENDPOINT'] = $oidcTokenEndpoint;
        }

        if (isset($sendSettings['oidcUserinfoEndpoint'])) {
            $oidcUserinfoEndpoint = Validate::string($sendSettings['oidcUserinfoEndpoint']);
            $settingsToApply['OIDC_USERINFO_ENDPOINT'] = $oidcUserinfoEndpoint;
        }

        if (isset($sendSettings['oidcScopes'])) {
            $oidcScopes = Validate::string($sendSettings['oidcScopes']);
            $settingsToApply['OIDC_SCOPES'] = $oidcScopes;
        }

        if (isset($sendSettings['oidcClientId'])) {
            $oidcClientId = Validate::string($sendSettings['oidcClientId']);
            $settingsToApply['OIDC_CLIENT_ID'] = $oidcClientId;
        }

        // An empty secret means that the current secret must be kept (the secret is never sent back to the browser)
        if (isset($sendSettings['oidcClientSecret']) and $sendSettings['oidcClientSecret'] !== '') {
            $oidcClientSecret = Validate::string($sendSettings['oidcClientSecret']);
            $settingsToApply['OIDC_CLIENT_SECRET'] = $oidcClientSecret;
        }

        if (!empty($sendSettings['oidcUsername'])) {
            $oidcUsername = Validate::string($sendSettings['oidcUsername']);
            $settingsToApply['OIDC_USERNAME'] = $oidcUsername;
        }

        if (!empty($sendSettings['oidcFirstName'])) {
            $oidcFirstName = Validate::string($sendSettings['oidcFirstName']);
            $settingsToApply['OIDC_FIRST_NAME'] = $oidcFirstName;
        }

        if (!empty($sendSettings['oidcLastName'])) {
            $oidcLastName = Validate::string($sendSettings['oidcLastName']);
            $settingsToApply['OIDC_LAST_NAME'] = $oidcLastName;
        }

        if (!empty($sendSettings['oidcEmail'])) {
            $oidcEmail = Validate::string($sendSettings['oidcEmail']);
            $settingsToApply['OIDC_EMAIL'] = $oidcEmail;
        }

        if (!empty($sendSettings['oidcGroups'])) {
            $oidcGroups = Validate::string($sendSettings['oidcGroups']);
            $settingsToApply['OIDC_GROUPS'] = $oidcGroups;
        }

        if (!empty($sendSettings['oidcGroupAdministrator'])) {
            $oidcGroupAdministrator = Validate::string($sendSettings['oidcGroupAdministrator']);
            $settingsToApply['OIDC_GROUP_ADMINISTRATOR'] = $oidcGroupAdministrator;
        }

        if (!empty($sendSettings['oidcGroupSuperAdministrator'])) {
            $oidcGroupSuperAdministrator = Validate::string($sendSettings['oidcGroupSuperAdministrator']);
            $settingsToApply['OIDC_GROUP_SUPER_ADMINISTRATOR'] = $oidcGroupSuperAdministrator;
        }

        if (!empty($sendSettings['oidcHttpProxy'])) {
            $oidcHttpProxy = Validate::string($sendSettings['oidcHttpProxy']);

            if (!preg_match('#^https?://#', $oidcHttpProxy)) {
                throw new Exception('OIDC HTTP proxy URL must start with http(s)://');
            }

            $settingsToApply['OIDC_HTTP_PROXY'] = $oidcHttpProxy;
        } else {
            $settingsToApply['OIDC_HTTP_PROXY'] = '';
        }

        if (!empty($sendSettings['oidcCertPath'])) {
            $oidcCertPath = realpath(Validate::string($sendSettings['oidcCertPath']));

            if (!file_exists($oidcCertPath)) {
                throw new Exception('OIDC certificate file does not exist');
            }

            // Certificate path must be inside the data directory to be valid
            if (!preg_match('#^' . DATA_DIR . '/#', $oidcCertPath)) {
                throw new Exception('OIDC certificate path is not valid');
            }

            $settingsToApply['OIDC_CERT_PATH'] = $oidcCertPath;
        } else {
            $settingsToApply['OIDC_CERT_PATH'] = '';
        }

        // Current settings, for history
        $before = $this->model->get();

        /**
         *  Write settings to database
         */
        $this->model->apply($settingsToApply);

        // Queued tasks may be started now, if tasks queuing has been disabled or its maximum number of simultaneous tasks increased
        (new \Controllers\Task\Queue())->dispatch();

        // Add history, only if some settings have been changed (secrets values are never stored)
        $changes = \Controllers\History\Details::diff($before, $settingsToApply, secrets: ['OIDC_CLIENT_SECRET']);

        if (!empty($changes)) {
            \Controllers\History\Save::set('Settings edited', category: 'settings', changes: $changes);
        }
    }

    /**
     *  Enable or disable debug mode
     */
    public function enableDebugMode(bool $enable) : void
    {
        if (!IS_ADMIN) {
            throw new Exception('You are not allowed to perform this action');
        }

        // Create or remove the .debug file in the data directory to enable or disable debug mode
        if ($enable) {
            if (!file_exists(DATA_DIR . '/.debug')) {
                if (!touch(DATA_DIR . '/.debug')) {
                    throw new Exception('Failed to enable debug mode');
                }
            }
        } else {
            if (file_exists(DATA_DIR . '/.debug')) {
                if (!unlink(DATA_DIR . '/.debug')) {
                    throw new Exception('Failed to disable debug mode');
                }
            }
        }
    }
}
