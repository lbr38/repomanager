<?php

namespace Controllers\Task\Form\Param;

use Exception;

class Snapshot
{
    public static function checkId(mixed $id) : void
    {
        $myrepo = new \Controllers\Repo\Repo();

        // The Id comes from the task form: it can be empty or of any type
        if (empty($id)) {
            throw new Exception('Snapshot id must be specified');
        }

        if (!is_numeric($id)) {
            throw new Exception('Snapshot id must be numeric');
        }

        if (!$myrepo->existsSnapId((string) $id)) {
            throw new Exception('Specified snapshot does not exist');
        }

        unset($myrepo);
    }
}
