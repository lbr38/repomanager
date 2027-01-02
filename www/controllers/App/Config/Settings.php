<?php

namespace Controllers\App\Config;

use Controllers\App\Structure\Directory;
use Controllers\Utils\Validate;
use Controllers\Utils\Yaml;
use Exception;

class Settings
{
    /**
     *  Get settings from database
     */
    public static function get()
    {
        $__LOAD_SETTINGS_ERROR = 0;
        $__LOAD_SETTINGS_MESSAGES = [];

        $mysettings = new \Controllers\Settings();
        $myconn = new \Controllers\Connection();

        /**
         *  Check that database exists or generate it with default settings
         */
        $myconn->checkDatabase('main');

        /**
         *  Get all settings
         */
        $settings = $mysettings->get();

        /**
         *  If some settings are empty then we increment $__LOAD_SETTINGS_ERROR which will display a warning banner.
         *  Some settings are exceptions and can be empty
         */
        foreach ($settings as $key => $value) {
            /**
             *  Following parameters can be empty (or equal to 0), we don't increment the error counter in their case
             */
            $ignoreEmptyParam = ['EMAIL_RECIPIENT', 'PROXY', 'LOGIN_BANNER', 'RPM_DEFAULT_ARCH', 'DEB_DEFAULT_ARCH', 'REPO_CONF_FILES_PREFIX', 'RETENTION', 'OIDC_PROVIDER_URL', 'OIDC_AUTHORIZATION_ENDPOINT', 'OIDC_TOKEN_ENDPOINT', 'OIDC_USERINFO_ENDPOINT', 'OIDC_SCOPES', 'OIDC_CLIENT_ID', 'OIDC_CLIENT_SECRET', 'OIDC_HTTP_PROXY', 'OIDC_CERT_PATH', 'CVE_SCAN_DB_REPOSITORY', 'CVE_SCAN_NOTIFY_RECIPIENT'];

            if (in_array($key, $ignoreEmptyParam)) {
                continue;
            }

            if (empty($value)) {
                ++$__LOAD_SETTINGS_ERROR;
                $__LOAD_SETTINGS_MESSAGES[] = self::undefined($key);
            }
        }

        if (!defined('REPOS_DIR')) {
            define('REPOS_DIR', '/home/repo');
        }

        if (!is_writable(REPOS_DIR)) {
            ++$__LOAD_SETTINGS_ERROR;
            $__LOAD_SETTINGS_MESSAGES[] = [
                'message' => 'The repositories directory <code>' . REPOS_DIR . '</code> is not writable.',
                'hint' => Directory::PERMISSIONS_HINT
            ];
        }

        if (!defined('MIRRORS_DIR')) {
            define('MIRRORS_DIR', '/home/mirror');
        }

        if (!is_writable(MIRRORS_DIR)) {
            ++$__LOAD_SETTINGS_ERROR;
            $__LOAD_SETTINGS_MESSAGES[] = [
                'message' => 'The mirrors directory <code>' . MIRRORS_DIR . '</code> is not writable.',
                'hint' => Directory::PERMISSIONS_HINT
            ];
        }

        if (!defined('TIMEZONE')) {
            if (!empty($settings['TIMEZONE'])) {
                define('TIMEZONE', $settings['TIMEZONE']);
            } else {
                define('TIMEZONE', 'Europe/Paris');
            }
        }

        /**
         *  Set default timezone
         */
        date_default_timezone_set(TIMEZONE);

        if (!defined('EMAIL_RECIPIENT')) {
            if (!empty($settings['EMAIL_RECIPIENT'])) {
                define('EMAIL_RECIPIENT', explode(',', $settings['EMAIL_RECIPIENT']));
            } else {
                define('EMAIL_RECIPIENT', array());
            }
        }

        if (!defined('SESSION_TIMEOUT')) {
            if (!empty($settings['SESSION_TIMEOUT'])) {
                define('SESSION_TIMEOUT', $settings['SESSION_TIMEOUT']);
            } else {
                define('SESSION_TIMEOUT', '3600');
            }
        }

        /**
         *  Global settings
         */
        if (!defined('WWW_HOSTNAME')) {
            /**
             *  FQDN file is created by the dockerfile
             */
            if (file_exists(ROOT . '/.fqdn')) {
                define('WWW_HOSTNAME', trim(file_get_contents(ROOT . '/.fqdn')));
            } else {
                define('WWW_HOSTNAME', 'localhost');
            }
        }

        if (!defined('PROXY')) {
            if (!empty($settings['PROXY'])) {
                define('PROXY', $settings['PROXY']);
            } else {
                define('PROXY', '');
            }
        }

        if (!defined('LOGIN_BANNER')) {
            if (!empty($settings['LOGIN_BANNER'])) {
                define('LOGIN_BANNER', $settings['LOGIN_BANNER']);
            } else {
                define('LOGIN_BANNER', '');
            }
        }

        if (!defined('TASK_QUEUING')) {
            if (!empty($settings['TASK_QUEUING'])) {
                define('TASK_QUEUING', $settings['TASK_QUEUING']);
            } else {
                define('TASK_QUEUING', 'false');
            }
        }

        if (!defined('TASK_QUEUING_MAX_SIMULTANEOUS')) {
            if (!empty($settings['TASK_QUEUING_MAX_SIMULTANEOUS'])) {
                define('TASK_QUEUING_MAX_SIMULTANEOUS', $settings['TASK_QUEUING_MAX_SIMULTANEOUS']);
            } else {
                define('TASK_QUEUING_MAX_SIMULTANEOUS', 2);
            }
        }

        if (!defined('TASK_EXECUTION_MEMORY_LIMIT')) {
            if (!empty($settings['TASK_EXECUTION_MEMORY_LIMIT'])) {
                define('TASK_EXECUTION_MEMORY_LIMIT', $settings['TASK_EXECUTION_MEMORY_LIMIT']);
            } else {
                define('TASK_EXECUTION_MEMORY_LIMIT', 512);
            }
        }

        if (!defined('TASK_CLEAN_OLDER_THAN')) {
            if (!empty($settings['TASK_CLEAN_OLDER_THAN'])) {
                define('TASK_CLEAN_OLDER_THAN', $settings['TASK_CLEAN_OLDER_THAN']);
            } else {
                define('TASK_CLEAN_OLDER_THAN', 730);
            }
        }

        if (!defined('WWW_REPOS_DIR_URL')) {
            define('WWW_REPOS_DIR_URL', __SERVER_PROTOCOL__ . '://' . WWW_HOSTNAME . '/repo');
        }

        if (!defined('WWW_MIRRORS_DIR_URL')) {
            define('WWW_MIRRORS_DIR_URL', __SERVER_PROTOCOL__ . '://' . WWW_HOSTNAME . \Controllers\Mirror\Mirror::URL_PATH);
        }

        if (!defined('WWW_USER')) {
            define('WWW_USER', 'www-data');
        }

        /**
         *  Repositories
         */

        // Global settings
        if (!defined('REPO_CONF_FILES_PREFIX')) {
            if (!empty($settings['REPO_CONF_FILES_PREFIX'])) {
                define('REPO_CONF_FILES_PREFIX', $settings['REPO_CONF_FILES_PREFIX']);
            } else {
                define('REPO_CONF_FILES_PREFIX', '');
            }
        }

        if (!defined('REPO_DEDUPLICATION')) {
            if (!empty($settings['REPO_DEDUPLICATION']) and $settings['REPO_DEDUPLICATION'] == 'false') {
                define('REPO_DEDUPLICATION', false);
            } else {
                define('REPO_DEDUPLICATION', true);
            }
        }

        if (!defined('RETENTION')) {
            if (isset($settings['RETENTION']) and $settings['RETENTION'] >= 0) {
                define('RETENTION', (int) $settings['RETENTION']);
            } else {
                define('RETENTION', 3);
            }
        }

        // Mirroring settings
        if (!defined('MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT')) {
            if (!empty($settings['MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT'])) {
                define('MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT', (int) $settings['MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT']);
            } else {
                define('MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT', 300);
            }
        }

        if (!defined('MIRRORING_PACKAGE_DOWNLOAD_RETRIES')) {
            if (!empty($settings['MIRRORING_PACKAGE_DOWNLOAD_RETRIES'])) {
                define('MIRRORING_PACKAGE_DOWNLOAD_RETRIES', (int) $settings['MIRRORING_PACKAGE_DOWNLOAD_RETRIES']);
            } else {
                define('MIRRORING_PACKAGE_DOWNLOAD_RETRIES', 3);
            }
        }

        if (!defined('MIRRORING_PACKAGE_CHECKSUM_FAILURE')) {
            if (!empty($settings['MIRRORING_PACKAGE_CHECKSUM_FAILURE'])) {
                define('MIRRORING_PACKAGE_CHECKSUM_FAILURE', $settings['MIRRORING_PACKAGE_CHECKSUM_FAILURE']);
            } else {
                define('MIRRORING_PACKAGE_CHECKSUM_FAILURE', 'error');
            }
        }

        // RPM
        if (!defined('RPM_REPO')) {
            if (!empty($settings['RPM_REPO'])) {
                define('RPM_REPO', $settings['RPM_REPO']);
            } else {
                define('RPM_REPO', 'false');
            }
        }

        if (!defined('RPM_SIGN_PACKAGES')) {
            if (!empty($settings['RPM_SIGN_PACKAGES'])) {
                define('RPM_SIGN_PACKAGES', $settings['RPM_SIGN_PACKAGES']);
            } else {
                define('RPM_SIGN_PACKAGES', 'false');
            }
        }

        if (!defined('RELEASEVER')) {
            if (!empty($settings['RELEASEVER'])) {
                define('RELEASEVER', $settings['RELEASEVER']);
            } else {
                define('RELEASEVER', '10');
            }
        }

        if (!defined('RPM_DEFAULT_ARCH')) {
            if (!empty($settings['RPM_DEFAULT_ARCH'])) {
                define('RPM_DEFAULT_ARCH', explode(',', $settings['RPM_DEFAULT_ARCH']));
            } else {
                define('RPM_DEFAULT_ARCH', array());
            }
        }

        if (!defined('RPM_MISSING_SIGNATURE')) {
            if (!empty($settings['RPM_MISSING_SIGNATURE'])) {
                define('RPM_MISSING_SIGNATURE', $settings['RPM_MISSING_SIGNATURE']);
            } else {
                define('RPM_MISSING_SIGNATURE', 'error');
            }
        }

        if (!defined('RPM_INVALID_SIGNATURE')) {
            if (!empty($settings['RPM_INVALID_SIGNATURE'])) {
                define('RPM_INVALID_SIGNATURE', $settings['RPM_INVALID_SIGNATURE']);
            } else {
                define('RPM_INVALID_SIGNATURE', 'error');
            }
        }

        if (!defined('RPM_SIGNATURE_FAIL')) {
            if (!empty($settings['RPM_SIGNATURE_FAIL'])) {
                define('RPM_SIGNATURE_FAIL', $settings['RPM_SIGNATURE_FAIL']);
            } else {
                define('RPM_SIGNATURE_FAIL', 'error');
            }
        }

        // DEB
        if (!defined('DEB_REPO')) {
            if (!empty($settings['DEB_REPO'])) {
                define('DEB_REPO', $settings['DEB_REPO']);
            } else {
                define('DEB_REPO', 'false');
            }
        }

        if (!defined('DEB_SIGN_REPO')) {
            if (!empty($settings['DEB_SIGN_REPO'])) {
                define('DEB_SIGN_REPO', $settings['DEB_SIGN_REPO']);
            } else {
                define('DEB_SIGN_REPO', 'false');
            }
        }

        if (!defined('DEB_DEFAULT_ARCH')) {
            if (!empty($settings['DEB_DEFAULT_ARCH'])) {
                define('DEB_DEFAULT_ARCH', explode(',', $settings['DEB_DEFAULT_ARCH']));
            } else {
                define('DEB_DEFAULT_ARCH', array());
            }
        }

        if (!defined('DEB_ALLOW_EMPTY_REPO')) {
            if (!empty($settings['DEB_ALLOW_EMPTY_REPO'])) {
                define('DEB_ALLOW_EMPTY_REPO', $settings['DEB_ALLOW_EMPTY_REPO']);
            } else {
                define('DEB_ALLOW_EMPTY_REPO', 'false');
            }
        }

        if (!defined('DEB_INVALID_SIGNATURE')) {
            if (!empty($settings['DEB_INVALID_SIGNATURE'])) {
                define('DEB_INVALID_SIGNATURE', $settings['DEB_INVALID_SIGNATURE']);
            } else {
                define('DEB_INVALID_SIGNATURE', 'error');
            }
        }

        // ARCH
        if (!defined('ARCH_REPO')) {
            if (!empty($settings['ARCH_REPO'])) {
                define('ARCH_REPO', $settings['ARCH_REPO']);
            } else {
                define('ARCH_REPO', 'false');
            }
        }

        // ALPINE
        if (!defined('ALPINE_REPO')) {
            if (!empty($settings['ALPINE_REPO'])) {
                define('ALPINE_REPO', $settings['ALPINE_REPO']);
            } else {
                define('ALPINE_REPO', 'false');
            }
        }

        // OPENBSD
        if (!defined('OPENBSD_REPO')) {
            if (!empty($settings['OPENBSD_REPO'])) {
                define('OPENBSD_REPO', $settings['OPENBSD_REPO']);
            } else {
                define('OPENBSD_REPO', 'false');
            }
        }

        // FREEBSD
        if (!defined('FREEBSD_REPO')) {
            if (!empty($settings['FREEBSD_REPO'])) {
                define('FREEBSD_REPO', $settings['FREEBSD_REPO']);
            } else {
                define('FREEBSD_REPO', 'false');
            }
        }

        //  GPG signing key
        if (!defined('GPG_SIGNING_KEYID')) {
            if (!empty($settings['GPG_SIGNING_KEYID'])) {
                define('GPG_SIGNING_KEYID', $settings['GPG_SIGNING_KEYID']);
            } else {
                /**
                 *  Define a default key ID
                 */
                define('GPG_SIGNING_KEYID', '');
            }
        }

        // Statistics and metrics
        if (!defined('STATS_ENABLED')) {
            if (!empty($settings['STATS_ENABLED'])) {
                define('STATS_ENABLED', $settings['STATS_ENABLED']);
            } else {
                define('STATS_ENABLED', '');
            }
        }

        if (STATS_ENABLED == 'true') {
            if (!defined('STATS_LOG_PATH')) {
                define('STATS_LOG_PATH', '/var/log/nginx/repomanager_access.log');
            }

            /**
             *  Test if log file is readable
             */
            if (!is_readable(STATS_LOG_PATH)) {
                ++$__LOAD_SETTINGS_ERROR;
                $__LOAD_SETTINGS_MESSAGES[] = [
                    'message' => 'The access log <code>' . STATS_LOG_PATH . '</code>, used for the repositories statistics, is not readable.',
                    'hint' => 'Check that it exists and that <code>www-data</code> can read it, or disable the statistics in <a href="/settings#repositories" class="note-app-link">Settings > Repositories</a>.'
                ];
            }
        }

        /**
         *  Scheduled tasks settings
         */
        if (!defined('SCHEDULED_TASKS_REMINDERS')) {
            if (!empty($settings['SCHEDULED_TASKS_REMINDERS'])) {
                define('SCHEDULED_TASKS_REMINDERS', $settings['SCHEDULED_TASKS_REMINDERS']);
            } else {
                define('SCHEDULED_TASKS_REMINDERS', 'false');
            }
        }

        /**
         *  Hosts and profiles settings
         */
        if (!defined('MANAGE_HOSTS')) {
            if (!empty($settings['MANAGE_HOSTS']) and $settings['MANAGE_HOSTS'] == 'true') {
                define('MANAGE_HOSTS', $settings['MANAGE_HOSTS']);
            } else {
                define('MANAGE_HOSTS', 'false');
            }
        }

        /**
         *  CVE settings
         */
        if (!defined('CVE_SCAN_ENABLED')) {
            if (!empty($settings['CVE_SCAN_ENABLED'])) {
                define('CVE_SCAN_ENABLED', $settings['CVE_SCAN_ENABLED']);
            } else {
                define('CVE_SCAN_ENABLED', 'false');
            }
        }

        if (!defined('CVE_SCAN_DB_REPOSITORY')) {
            if (!empty($settings['CVE_SCAN_DB_REPOSITORY'])) {
                define('CVE_SCAN_DB_REPOSITORY', $settings['CVE_SCAN_DB_REPOSITORY']);
            } else {
                define('CVE_SCAN_DB_REPOSITORY', '');
            }
        }

        if (!defined('CVE_SCAN_NOTIFY')) {
            if (!empty($settings['CVE_SCAN_NOTIFY']) and $settings['CVE_SCAN_NOTIFY'] == 'true') {
                define('CVE_SCAN_NOTIFY', 'true');
            } else {
                define('CVE_SCAN_NOTIFY', 'false');
            }
        }

        if (!defined('CVE_SCAN_NOTIFY_RECIPIENT')) {
            if (!empty($settings['CVE_SCAN_NOTIFY_RECIPIENT'])) {
                define('CVE_SCAN_NOTIFY_RECIPIENT', explode(',', $settings['CVE_SCAN_NOTIFY_RECIPIENT']));
            } else {
                define('CVE_SCAN_NOTIFY_RECIPIENT', array());
            }
        }

        if (!defined('CVE_SCAN_REPORT')) {
            if (!empty($settings['CVE_SCAN_REPORT']) and $settings['CVE_SCAN_REPORT'] == 'true') {
                define('CVE_SCAN_REPORT', 'true');
            } else {
                define('CVE_SCAN_REPORT', 'false');
            }
        }

        if (!defined('CVE_SCAN_REPORT_TIME')) {
            if (!empty($settings['CVE_SCAN_REPORT_TIME']) and preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $settings['CVE_SCAN_REPORT_TIME'])) {
                define('CVE_SCAN_REPORT_TIME', $settings['CVE_SCAN_REPORT_TIME']);
            } else {
                define('CVE_SCAN_REPORT_TIME', '08:00');
            }
        }

        // Daily report, or day of the weekly report
        if (!defined('CVE_SCAN_REPORT_FREQUENCY')) {
            if (!empty($settings['CVE_SCAN_REPORT_FREQUENCY']) and array_key_exists($settings['CVE_SCAN_REPORT_FREQUENCY'], \Controllers\Cve\Scan\Report::FREQUENCIES)) {
                define('CVE_SCAN_REPORT_FREQUENCY', $settings['CVE_SCAN_REPORT_FREQUENCY']);
            } else {
                define('CVE_SCAN_REPORT_FREQUENCY', 'daily');
            }
        }

        /**
         *  OIDC settings
         *  Use the values from the database if they were not already defined from the app.yaml file
         */
        if (!defined('OIDC_ENABLED')) {
            if (!empty($settings['OIDC_ENABLED'])) {
                define('OIDC_ENABLED', $settings['OIDC_ENABLED']);
            } else {
                define('OIDC_ENABLED', 'false');
            }
        }

        if (!defined('SSO_OIDC_ONLY')) {
            if (!empty($settings['SSO_OIDC_ONLY'])) {
                define('SSO_OIDC_ONLY', $settings['SSO_OIDC_ONLY']);
            } else {
                define('SSO_OIDC_ONLY', 'false');
            }
        }

        if (OIDC_ENABLED == 'true') {
            if (!defined('OIDC_PROVIDER_URL')) {
                if (!empty($settings['OIDC_PROVIDER_URL'])) {
                    define('OIDC_PROVIDER_URL', $settings['OIDC_PROVIDER_URL']);
                } else {
                    define('OIDC_PROVIDER_URL', '');
                }
            }

            if (!defined('OIDC_AUTHORIZATION_ENDPOINT')) {
                if (!empty($settings['OIDC_AUTHORIZATION_ENDPOINT'])) {
                    define('OIDC_AUTHORIZATION_ENDPOINT', $settings['OIDC_AUTHORIZATION_ENDPOINT']);
                } else {
                    define('OIDC_AUTHORIZATION_ENDPOINT', '');
                }
            }

            if (!defined('OIDC_TOKEN_ENDPOINT')) {
                if (!empty($settings['OIDC_TOKEN_ENDPOINT'])) {
                    define('OIDC_TOKEN_ENDPOINT', $settings['OIDC_TOKEN_ENDPOINT']);
                } else {
                    define('OIDC_TOKEN_ENDPOINT', '');
                }
            }

            if (!defined('OIDC_USERINFO_ENDPOINT')) {
                if (!empty($settings['OIDC_USERINFO_ENDPOINT'])) {
                    define('OIDC_USERINFO_ENDPOINT', $settings['OIDC_USERINFO_ENDPOINT']);
                } else {
                    define('OIDC_USERINFO_ENDPOINT', '');
                }
            }

            if (!defined('OIDC_SCOPES')) {
                if (!empty($settings['OIDC_SCOPES'])) {
                    define('OIDC_SCOPES', $settings['OIDC_SCOPES']);
                } else {
                    define('OIDC_SCOPES', 'groups,email,profile');
                }
            }

            if (!defined('OIDC_CLIENT_ID')) {
                if (!empty($settings['OIDC_CLIENT_ID'])) {
                    define('OIDC_CLIENT_ID', $settings['OIDC_CLIENT_ID']);
                } else {
                    define('OIDC_CLIENT_ID', '');
                }
            }

            if (!defined('OIDC_CLIENT_SECRET')) {
                if (!empty($settings['OIDC_CLIENT_SECRET'])) {
                    define('OIDC_CLIENT_SECRET', $settings['OIDC_CLIENT_SECRET']);
                } else {
                    define('OIDC_CLIENT_SECRET', '');
                }
            }

            if (!defined('OIDC_USERNAME')) {
                if (!empty($settings['OIDC_USERNAME'])) {
                    define('OIDC_USERNAME', $settings['OIDC_USERNAME']);
                } else {
                    define('OIDC_USERNAME', 'preferred_username');
                }
            }

            if (!defined('OIDC_FIRST_NAME')) {
                if (!empty($settings['OIDC_FIRST_NAME'])) {
                    define('OIDC_FIRST_NAME', $settings['OIDC_FIRST_NAME']);
                } else {
                    define('OIDC_FIRST_NAME', 'given_name');
                }
            }

            if (!defined('OIDC_LAST_NAME')) {
                if (!empty($settings['OIDC_LAST_NAME'])) {
                    define('OIDC_LAST_NAME', $settings['OIDC_LAST_NAME']);
                } else {
                    define('OIDC_LAST_NAME', 'family_name');
                }
            }

            if (!defined('OIDC_EMAIL')) {
                if (!empty($settings['OIDC_EMAIL'])) {
                    define('OIDC_EMAIL', $settings['OIDC_EMAIL']);
                } else {
                    define('OIDC_EMAIL', 'email');
                }
            }

            if (!defined('OIDC_GROUPS')) {
                if (!empty($settings['OIDC_GROUPS'])) {
                    define('OIDC_GROUPS', $settings['OIDC_GROUPS']);
                } else {
                    define('OIDC_GROUPS', 'groups');
                }
            }

            if (!defined('OIDC_GROUP_ADMINISTRATOR')) {
                if (!empty($settings['OIDC_GROUP_ADMINISTRATOR'])) {
                    define('OIDC_GROUP_ADMINISTRATOR', $settings['OIDC_GROUP_ADMINISTRATOR']);
                } else {
                    define('OIDC_GROUP_ADMINISTRATOR', 'administrator');
                }
            }

            if (!defined('OIDC_GROUP_SUPER_ADMINISTRATOR')) {
                if (!empty($settings['OIDC_GROUP_SUPER_ADMINISTRATOR'])) {
                    define('OIDC_GROUP_SUPER_ADMINISTRATOR', $settings['OIDC_GROUP_SUPER_ADMINISTRATOR']);
                } else {
                    define('OIDC_GROUP_SUPER_ADMINISTRATOR', 'super-administrator');
                }
            }

            if (!defined('OIDC_HTTP_PROXY')) {
                if (!empty($settings['OIDC_HTTP_PROXY'])) {
                    define('OIDC_HTTP_PROXY', $settings['OIDC_HTTP_PROXY']);
                } else {
                    define('OIDC_HTTP_PROXY', '');
                }
            }

            if (!defined('OIDC_CERT_PATH')) {
                if (!empty($settings['OIDC_CERT_PATH'])) {
                    define('OIDC_CERT_PATH', $settings['OIDC_CERT_PATH']);
                } else {
                    define('OIDC_CERT_PATH', '');
                }
            }
        }

        if (!defined('__LOAD_SETTINGS_ERROR')) {
            define('__LOAD_SETTINGS_ERROR', $__LOAD_SETTINGS_ERROR);
        }
        if (!defined('__LOAD_SETTINGS_MESSAGES')) {
            define('__LOAD_SETTINGS_MESSAGES', $__LOAD_SETTINGS_MESSAGES);
        }

        unset($myconn, $mysettings);
    }

    /**
     *  Return the error of a setting that has no value: its name, and the section of the settings page where it can be defined
     */
    private static function undefined(string $setting): array
    {
        [$name, $section, $link] = match ($setting) {
            'RELEASEVER' => ['DEFAULT RELEASE VERSION', 'Settings > Package formats', '/settings#package-formats'],
            'GPG_SIGNING_KEYID' => ['GPG KEY ID', 'Settings > Package formats', '/settings#package-formats'],
            'STATS_ENABLED' => ['ENABLE REPOSITORIES STATISTICS', 'Settings > Repositories', '/settings#repositories'],
            default => [str_replace('_', ' ', $setting), 'Settings', '/settings']
        };

        return [
            'message' => 'The <code>' . $name . '</code> setting is not defined.',
            'hint' => 'Check its value in <a href="' . $link . '" class="note-app-link">' . $section . '</a>, then save the settings.'
        ];
    }

    /**
     *  Get user custom settings from app.yaml file
     */
    public static function getYaml()
    {
        $__LOAD_SETTINGS_YAML_ERROR = 0;
        $__LOAD_SETTINGS_YAML_MESSAGES = [];

        /**
         *  Parse app.yaml if exists
         */
        if (file_exists(APP_YAML)) {
            if (!is_file(APP_YAML) or !is_readable(APP_YAML)) {
                ++$__LOAD_SETTINGS_YAML_ERROR;
                $__LOAD_SETTINGS_YAML_MESSAGES[] = [
                    'message' => '<code>' . APP_YAML . '</code> is not readable.',
                    'hint' => 'It must be a file that <code>www-data</code> can read: restart the container to reset its permissions.'
                ];
            } else {
                // An empty file, or a file with only comments, is valid: it does not define any setting
                try {
                    $appYaml = Yaml::parse(file_get_contents(APP_YAML));
                } catch (Exception $e) {
                    ++$__LOAD_SETTINGS_YAML_ERROR;
                    $__LOAD_SETTINGS_YAML_MESSAGES[] = [
                        'message' => '<code>' . APP_YAML . '</code> is not valid.',
                        'hint' => $e->getMessage() . '.'
                    ];
                }
            }
        }

        /**
         *  OIDC settings
         */
        if (!defined('OIDC_ENABLED') and isset($appYaml['oidc']['enabled'])) {
            define('OIDC_ENABLED', $appYaml['oidc']['enabled']);
        }

        if (!defined('SSO_OIDC_ONLY') and isset($appYaml['oidc']['oidc_only'])) {
            define('SSO_OIDC_ONLY', $appYaml['oidc']['oidc_only']);
        }

        if (!defined('OIDC_PROVIDER_URL') and isset($appYaml['oidc']['provider_url'])) {
            define('OIDC_PROVIDER_URL', Validate::string($appYaml['oidc']['provider_url']));
        }

        if (!defined('OIDC_AUTHORIZATION_ENDPOINT') and isset($appYaml['oidc']['authorization_endpoint'])) {
            define('OIDC_AUTHORIZATION_ENDPOINT', Validate::string($appYaml['oidc']['authorization_endpoint']));
        }

        if (!defined('OIDC_TOKEN_ENDPOINT') and isset($appYaml['oidc']['token_endpoint'])) {
            define('OIDC_TOKEN_ENDPOINT', Validate::string($appYaml['oidc']['token_endpoint']));
        }

        if (!defined('OIDC_USERINFO_ENDPOINT') and isset($appYaml['oidc']['userinfo_endpoint'])) {
            define('OIDC_USERINFO_ENDPOINT', Validate::string($appYaml['oidc']['userinfo_endpoint']));
        }

        if (!defined('OIDC_SCOPES') and isset($appYaml['oidc']['scopes'])) {
            define('OIDC_SCOPES', Validate::string($appYaml['oidc']['scopes']));
        }

        if (!defined('OIDC_CLIENT_ID') and isset($appYaml['oidc']['client_id'])) {
            define('OIDC_CLIENT_ID', Validate::string($appYaml['oidc']['client_id']));
        }

        if (!defined('OIDC_CLIENT_SECRET') and isset($appYaml['oidc']['client_secret'])) {
            define('OIDC_CLIENT_SECRET', Validate::string($appYaml['oidc']['client_secret']));
        }

        if (!defined('OIDC_USERNAME') and isset($appYaml['oidc']['username'])) {
            define('OIDC_USERNAME', Validate::string($appYaml['oidc']['username']));
        }

        if (!defined('OIDC_FIRST_NAME') and isset($appYaml['oidc']['first_name'])) {
            define('OIDC_FIRST_NAME', Validate::string($appYaml['oidc']['first_name']));
        }

        if (!defined('OIDC_LAST_NAME') and isset($appYaml['oidc']['last_name'])) {
            define('OIDC_LAST_NAME', Validate::string($appYaml['oidc']['last_name']));
        }

        if (!defined('OIDC_EMAIL') and isset($appYaml['oidc']['email'])) {
            define('OIDC_EMAIL', Validate::string($appYaml['oidc']['email']));
        }

        if (!defined('OIDC_GROUPS') and isset($appYaml['oidc']['groups'])) {
            define('OIDC_GROUPS', Validate::string($appYaml['oidc']['groups']));
        }

        if (!defined('OIDC_GROUP_ADMINISTRATOR') and isset($appYaml['oidc']['group_administrator'])) {
            define('OIDC_GROUP_ADMINISTRATOR', Validate::string($appYaml['oidc']['group_administrator']));
        }

        if (!defined('OIDC_GROUP_SUPER_ADMINISTRATOR') and isset($appYaml['oidc']['group_super_administrator'])) {
            define('OIDC_GROUP_SUPER_ADMINISTRATOR', Validate::string($appYaml['oidc']['group_super_administrator']));
        }

        if (!defined('OIDC_HTTP_PROXY') and isset($appYaml['oidc']['http_proxy'])) {
            define('OIDC_HTTP_PROXY', Validate::string($appYaml['oidc']['http_proxy']));
        }

        if (!defined('OIDC_CERT_PATH') and isset($appYaml['oidc']['cert_path'])) {
            define('OIDC_CERT_PATH', Validate::string($appYaml['oidc']['cert_path']));
        }

        if (!defined('__LOAD_SETTINGS_YAML_ERROR')) {
            define('__LOAD_SETTINGS_YAML_ERROR', $__LOAD_SETTINGS_YAML_ERROR);
        }
        if (!defined('__LOAD_SETTINGS_YAML_MESSAGES')) {
            define('__LOAD_SETTINGS_YAML_MESSAGES', $__LOAD_SETTINGS_YAML_MESSAGES);
        }
    }
}
