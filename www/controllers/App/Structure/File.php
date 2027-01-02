<?php

namespace Controllers\App\Structure;

use Exception;

class File
{
    /**
     *  Create app files if not exist
     */
    public static function create()
    {
        $__CREATE_FILES_ERROR = 0;
        $__CREATE_FILES_MESSAGES = [];

        /**
         *  Generate GPG key and configuration if not exists
         */
        try {
            $mygpg = new \Controllers\Gpg();
            $mygpg->init();
        } catch (Exception $e) {
            $__CREATE_FILES_ERROR++;
            $__CREATE_FILES_MESSAGES[] = [
                'message' => 'The GPG keys could not be initialized: <code>' . htmlspecialchars($e->getMessage()) . '</code>',
                'hint' => Directory::PERMISSIONS_HINT
            ];
        }

        if (!defined('__CREATE_FILES_ERROR')) {
            define('__CREATE_FILES_ERROR', $__CREATE_FILES_ERROR);
        }
        if (!defined('__CREATE_FILES_MESSAGES')) {
            define('__CREATE_FILES_MESSAGES', $__CREATE_FILES_MESSAGES);
        }

        unset($__CREATE_FILES_ERROR, $__CREATE_FILES_MESSAGES, $mygpg);
    }
}
