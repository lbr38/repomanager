<?php

namespace Controllers\App\Structure;

class Directory
{
    /**
     *  How to fix a directory or a file that cannot be written (the permissions are set by 'bin/repomanager -p' when the container starts)
     */
    public const PERMISSIONS_HINT = 'The volume must be writable by <code>www-data</code>: check that it is not mounted read-only, then restart the container to reset its permissions.';

    /**
     *  Create app directories if not exist
     */
    public static function create()
    {
        $__CREATE_DIRS_ERROR = 0;
        $__CREATE_DIRS_MESSAGES = [];
        $failedDirs = [];

        $dirs = [
            DB_DIR,
            //GPGHOME, // perms must be 0700 on this directory
            LOGS_DIR,
            MAIN_LOGS_DIR,
            DB_LOGS_DIR,
            SERVICE_LOGS_DIR,
            WS_REQUESTS_LOGS_DIR,
            TEMP_DIR,
            LOCKS_DIR,
            HOSTS_DIR,
            GROUP_ICONS_DIR,
            DB_UPDATE_DONE_DIR,
            CUSTOM_SOURCES_REPOS_LISTS_DIR . '/rpm',
            CUSTOM_SOURCES_REPOS_LISTS_DIR . '/deb',
            CUSTOM_SOURCES_REPOS_LISTS_DIR . '/arch',
            CUSTOM_SOURCES_REPOS_LISTS_DIR . '/alpine',
            CUSTOM_SOURCES_REPOS_LISTS_DIR . '/openbsd',
            CUSTOM_SOURCES_REPOS_LISTS_DIR . '/freebsd',
        ];

        foreach ($dirs as $dir) {
            if (is_dir($dir)) {
                continue;
            }

            if (!mkdir($dir, 0770, true)) {
                $__CREATE_DIRS_ERROR++;
                $failedDirs[] = '<code>' . $dir . '</code>';
            }
        }

        // Only one message for all the directories, as they have the same cause
        if (!empty($failedDirs)) {
            $__CREATE_DIRS_MESSAGES[] = [
                'message' => 'Some directories could not be created: ' . implode(', ', $failedDirs) . '.',
                'hint' => self::PERMISSIONS_HINT
            ];
        }

        if (!defined('__CREATE_DIRS_ERROR')) {
            define('__CREATE_DIRS_ERROR', $__CREATE_DIRS_ERROR);
        }
        if (!defined('__CREATE_DIRS_MESSAGES')) {
            define('__CREATE_DIRS_MESSAGES', $__CREATE_DIRS_MESSAGES);
        }

        unset($__CREATE_DIRS_ERROR, $__CREATE_DIRS_MESSAGES);
    }
}
