<?php
$taskController = new \Controllers\Task\Task();

/**
 *  The steps, logs and status of the tasks are only available to the users allowed to see the tasks (same permission as the tasks tabs)
 */
if (in_array($action, ['get-log', 'get-log-lines', 'get-task-process-log'])) {
    if (!\Controllers\User\Permission\Task::allowed()) {
        response(HTTP_FORBIDDEN, 'You are not allowed to access the tasks');
    }

    // The user must also be allowed to view the repositories or mirrors targeted by the task
    // The actions below must only use this Id, which is the one that has been checked
    $logTaskId = $_POST['taskId'] ?? $_POST['id'] ?? '';

    try {
        if (!is_numeric($logTaskId)) {
            throw new Exception('Invalid task id');
        }

        $logTaskId = (int) $logTaskId;
        $taskController->checkAllowedToView($logTaskId);
    } catch (Exception $e) {
        response(HTTP_FORBIDDEN, $e->getMessage());
    }
}

/**
 *  Validate and execute a task form
 */
if ($_POST['action'] == 'validate-execute' and !empty($_POST['taskParams'])) {
    try {
        try {
            $taskRawParams = json_decode($_POST['taskParams'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Could not decode task parameters: ' . $e->getMessage());
        }

        // Several tasks are grouped under a parent task, which log page lists them
        $taskId = (new \Controllers\Task\Launcher())->launch($taskRawParams);

        if (isset($taskRawParams[0]['schedule']['scheduled']) and $taskRawParams[0]['schedule']['scheduled'] == 'true') {
            response(HTTP_OK, 'Task' . (count($taskRawParams) > 1 ? 's are scheduled' : ' is scheduled') . ': <a href="/tasks" target="_blank" rel="noopener noreferrer"><b>view</b></a>');
        }

        response(HTTP_OK, 'Task' . (count($taskRawParams) > 1 ? 's are running' : ' is running') . ': <a href="/task/' . $taskId . '" target="_blank" rel="noopener noreferrer"><b>view</b></a>');
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }
}

/**
 *  Validate and schedule a task targeting a dynamic set of repositories (all latest snapshots matching filters)
 */
if ($_POST['action'] == 'validate-execute-target' and !empty($_POST['taskParams'])) {
    try {
        try {
            $taskRawParams = json_decode($_POST['taskParams'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Could not decode task parameters: ' . $e->getMessage());
        }

        // Create the scheduled task, it will not be executed now
        (new \Controllers\Task\Launcher())->launchTarget($taskRawParams);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Task is scheduled: <a href="/tasks" target="_blank" rel="noopener noreferrer"><b>view</b></a>');
}

/**
 *  Return a description of the repositories currently matching a target definition
 */
if ($_POST['action'] == 'count-target-repos' and isset($_POST['target'])) {
    $targetController = new \Controllers\Task\Target();

    try {
        try {
            $target = json_decode($_POST['target'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Could not decode target: ' . $e->getMessage());
        }

        // The user must be allowed to view all the repositories and mirrors the target can match (as when the task is scheduled)
        \Controllers\Task\Target::checkAllowedToView($targetController->validate($target));

        $repos = $targetController->resolve($target);
        $count = count($repos);
        $mirrorsCount = count($targetController->resolveMirrors($target));
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    // Mirrors are only targeted by update and environment tasks
    $mirrorsDescription = $mirrorsCount > 0 ? ' and ' . $mirrorsCount . ' mirror' . ($mirrorsCount == 1 ? '' : 's') . ' (update and environment tasks only)' : '';

    response(HTTP_OK, 'Target: ' . \Controllers\Task\Target::describe($target) . '. ' . $count . ' repositor' . ($count == 1 ? 'y' : 'ies') . $mirrorsDescription . ' currently matching.');
}

/**
 *  Edit a scheduled task
 */
if ($_POST['action'] == 'edit-scheduled-tasks' and !empty($_POST['tasks'])) {
    $scheduledTaskController = new \Controllers\Task\Scheduled();

    try {
        try {
            $tasks = json_decode($_POST['tasks'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Could not decode task parameters: ' . $e->getMessage());
        }

        $scheduledTaskController->edit($tasks);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Task' . (count($tasks) > 1 ? 's have' : ' has') . ' been updated');
}

/**
 *  Disable task execution
 */
if ($_POST['action'] == 'disable' and !empty($_POST['id'])) {
    try {
        $taskController->disable($_POST['id']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Task execution disabled');
}

/**
 *  Enable task execution
 */
if ($_POST['action'] == 'enable' and !empty($_POST['id'])) {
    try {
        $taskController->enable($_POST['id']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Task execution enabled');
}

/**
 *  Delete a scheduled task
 */
if ($_POST['action'] == 'delete' and !empty($_POST['id'])) {
    try {
        $taskController->delete($_POST['id']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Task' . ((is_array($_POST['id']) && count($_POST['id']) > 1) ? 's have' : ' has') . ' been deleted');
}

/**
 *  Relaunch a task
 */
if ($_POST['action'] == 'relaunch' and !empty($_POST['id'])) {
    try {
        $taskId = $taskController->relaunch($_POST['id']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, ['id' => $taskId]);
}

/**
 *  Stop a task
 */
if ($_POST['action'] == 'stop' and !empty($_POST['id'])) {
    try {
        $taskController->stop($_POST['id']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Task' . ((is_array($_POST['id']) && count($_POST['id']) > 1) ? 's have' : ' has') . ' been stopped');
}

/**
 *  Get and return what has changed in the log of a task since it has been displayed: its status, its steps and the status of its sub-tasks
 *  This is the only request needed to follow a running task, called every second by its page (see TaskLog.js)
 */
if ($action == 'get-log' and !empty($_POST['steps'])) {
    try {
        try {
            $displayedSteps = json_decode($_POST['steps'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Could not decode displayed steps: ' . $e->getMessage());
        }

        if (!is_array($displayedSteps)) {
            throw new Exception('Invalid displayed steps');
        }

        // The status is read before the steps: once the task has ended, the steps returned are at least as recent as its end
        $log = [
            'status'           => $taskController->getById($logTaskId)['Status'] ?? '',
            'sub-tasks-status' => json_encode((new \Controllers\Task\Listing())->countStatusByParentId($logTaskId)),
            'steps'            => [],
            'elapsed'          => null
        ];

        if (\Controllers\Task\Step::exists($logTaskId)) {
            $taskStepController = new \Controllers\Task\Step($logTaskId, $log['status'] == 'running');
            $log['steps'] = $taskStepController->refresh($displayedSteps, ($_POST['follow'] ?? '') == 'true');
            $log['elapsed'] = $taskStepController->getElapsed();
        }
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, $log);
}

/**
 *  Get and return lines of a specific task step: its first or last ones, or the next ones before or after a line already displayed
 *  Only the lines matching the search and the filter are returned, with the lines displayed as running which may have ended since
 */
if ($action == 'get-log-lines' and !empty($_POST['step']) and !empty($_POST['position'])) {
    try {
        foreach (['position', 'filter', 'search'] as $param) {
            if (!is_string($_POST[$param] ?? '')) {
                throw new Exception('Invalid ' . $param);
            }
        }

        $taskStepController = new \Controllers\Task\Step($logTaskId);
        $content = $taskStepController->getLines((int) $_POST['step'], $_POST['position'], (int) ($_POST['line'] ?? 0), $_POST['filter'] ?? '', $_POST['search'] ?? '');
        $content['updated'] = $taskStepController->getRunningLines((int) $_POST['step'], (array) ($_POST['running'] ?? []));
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, $content);
}

/**
 *  Get and return the content of a task process log file (for debugging purpose)
 */
if ($action == 'get-task-process-log' and !empty($_POST['id'])) {
    try {
        // The process log is a debug log: only available when the debug log button is displayed (see tasks/log/log-found)
        if (!DEVEL and !\Controllers\App\DebugMode::enabled()) {
            throw new Exception('Debug mode is disabled');
        }

        $logfile = MAIN_LOGS_DIR . '/repomanager-task-' . $logTaskId . '-log.process';

        // Check if the process log file exists
        if (!file_exists($logfile)) {
            throw new Exception('Log file not found');
        }

        // Get the log content
        $content = file_get_contents($logfile);

        // Check if the log content was read successfully
        if ($content === false) {
            response(HTTP_BAD_REQUEST, 'Unable to read log file');
        }
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, \Controllers\Utils\Sanitize::urlCredentials($content));
}

response(HTTP_BAD_REQUEST, 'Invalid action');
