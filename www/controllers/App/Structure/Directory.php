<?php

namespace Controllers\App\Structure;

class Directory
{
    /**
     *  Create app directories if not exist
     */
    public static function create()
    {
        $__CREATE_DIRS_ERROR = 0;
        $__CREATE_DIRS_MESSAGES = [];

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
                $__CREATE_DIRS_MESSAGES[] = 'Cannot create directory: ' . $dir;
            }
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
