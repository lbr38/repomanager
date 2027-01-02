<?php
use \Controllers\Layout\Table\Render as TableRender;
use \Controllers\Exception\TaskNotExecutedYet;
use \Controllers\Task\Step as TaskStep;
use \Controllers\Task\Target;
use \Controllers\Utils\Convert;

$taskController = new \Controllers\Task\Task();
$taskListingController = new \Controllers\Task\Listing();
$repoController = new \Controllers\Repo\Repo();
$legacyLog = false;
$output = '';
$taskNotExecutedYet = false;
$taskFound = true;

// Get the log file of the task
try {
    /**
     *  If a task Id is provided in the URL, use it
     *  Otherwise, get the latest task Id
     */
    if (!empty(__ACTUAL_URI__[2]) and (is_numeric(__ACTUAL_URI__[2]))) {
        $taskId = __ACTUAL_URI__[2];
    } else {
        // Retrieve latest task Id
        $taskId = $taskController->getLastTaskId();
    }

    // If no task Id has been found, throw an exception. It can happen on brand new installations with no task yet.
    if (empty($taskId)) {
        throw new Exception('No task found');
    }

    // Check if task exists
    if (!$taskController->exists($taskId)) {
        throw new Exception('Task #' . $taskId . ' not found');
    }

    // Check that the user is allowed to view the repositories or mirrors targeted by the task
    $taskController->checkAllowedToView((int) $taskId);

    // Get task info
    $taskInfo = $taskController->getById($taskId);

    // Check if the task is a parent task
    $isParent = $taskController->isParent($taskId);

    // Number of sub-tasks by status, the page is reloaded when it changes (see TaskLog.js)
    $subTasksStatus = json_encode($taskListingController->countStatusByParentId($taskId));

    // Id of the task that relaunched this task, if any
    $relaunchTaskId = $taskController->getRelaunchTaskId($taskId);

    // If the task has a log file (old format)
    if (!empty($taskInfo['Logfile']) and file_exists(MAIN_LOGS_DIR . '/' . $taskInfo['Logfile'])) {
        $logfile = $taskInfo['Logfile'];
        $output = file_get_contents(MAIN_LOGS_DIR . '/' . $logfile);
        $legacyLog = true;

    // If the task has a json log in database (new format)
    } else {
        // Get raw params from the task
        try {
            $rawParams = json_decode($taskInfo['Raw_params'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Error while reading log: could not get task params from task #' . $taskId . ': ' . $e->getMessage());
        }

        // A task grouping sub-tasks may not have created them yet
        $isParent = ($isParent or !empty($rawParams['tasks']) or Target::isDynamic($rawParams));

        $repoId = null;
        $snapId = null;
        $steps = '';

        // Get the steps of the task, its running step is unfolded unless the user has paused the follow of the tasks
        if (TaskStep::exists($taskId)) {
            $taskStepController = new TaskStep($taskId, $taskInfo['Status'] == 'running');
            $steps = $taskStepController->getSteps($taskInfo['Status'] == 'running' and ($_COOKIE['autoscroll'] ?? '') != 'false');
            $taskElapsed = $taskStepController->getElapsed();
        }

        /**
         *  The task itself has no step if it only dispatches sub-tasks (e.g. a scheduled task targeting
         *  a group of repositories). In that case, display the list of sub-tasks it launched.
         */
        $childTasks = empty($steps) ? $taskListingController->getByParentId($taskId) : [];

        // A scheduled task has no log until it has been executed at least once
        if (empty($steps) and empty($childTasks) and in_array($taskInfo['Status'], ['scheduled', 'disabled'])) {
            throw new TaskNotExecutedYet();
        }

        if (!empty($childTasks)) {
            // Used to display the real status of the parent task, based on its sub-tasks status
            $subTasksSummary = $taskListingController->getSubTasksSummary($taskId);
            $taskElapsed = !empty($taskInfo['Date']) ? time() - strtotime($taskInfo['Date'] . ' ' . $taskInfo['Time']) : null;

            ob_start();
            TableRender::render('tasks/list-children');
            $output .= ob_get_clean();

        // The sub-tasks are still being created
        } elseif (empty($steps) and $isParent) {
            ob_start();
            include(ROOT . '/views/includes/containers/tasks/log/no-step.inc.php');
            $output .= ob_get_clean();
        } else {
            if (empty($rawParams['action'])) {
                throw new Exception('No action found in the task');
            }

            $taskTemplate = $rawParams['action'];

            // Mirrors tasks have their own template, the mirror info is retrieved from the raw params or the database
            if (($rawParams['domain'] ?? '') == 'mirror') {
                $taskTemplate = 'mirror';

            // If the action is create, the repository info is in the raw params
            } elseif ($rawParams['action'] == 'create') {
                $repoController->setType($rawParams['repo-type']);

                if (!empty($rawParams['source'])) {
                    $repoController->setSource($rawParams['source']);
                }
                if (!empty($rawParams['alias'])) {
                    $repoController->setName($rawParams['alias']);
                } else {
                    $repoController->setName($rawParams['source']);
                }
                if (!empty($rawParams['dist'])) {
                    $repoController->setDist($rawParams['dist']);
                }
                if (!empty($rawParams['section'])) {
                    $repoController->setSection($rawParams['section']);
                }
                if (!empty($rawParams['releasever'])) {
                    $repoController->setReleasever($rawParams['releasever']);
                }
                if (!empty($rawParams['arch'])) {
                    $repoController->setArch($rawParams['arch']);
                }
                if (!empty($rawParams['package-type'])) {
                    $repoController->setPackageType($rawParams['package-type']);
                }
                if (!empty($rawParams['description'])) {
                    $repoController->setDescription($rawParams['description']);
                }
                if (!empty($rawParams['tags'])) {
                    $repoController->setTags($rawParams['tags']);
                }
                if (!empty($rawParams['group'])) {
                    $repoController->setGroup($rawParams['group']);
                }

                // The tasks created by the previous versions may have booleans, or not have these parameters
                $gpgCheck = $rawParams['gpg-check'] ?? '';
                $gpgSign = $rawParams['gpg-sign'] ?? '';
                $repoController->setGpgCheck(is_bool($gpgCheck) ? Convert::toString($gpgCheck) : $gpgCheck);
                $repoController->setGpgSign(is_bool($gpgSign) ? Convert::toString($gpgSign) : $gpgSign);

            // Otherwise, we get the repository info from the database
            } else {
                if (!empty($rawParams['repo-id'])) {
                    $repoId = $rawParams['repo-id'];
                }
                if (!empty($rawParams['snap-id'])) {
                    $snapId = $rawParams['snap-id'];
                }

                // The repository may have been deleted since, use the info stored in the task parameters
                try {
                    $repoController->getAllById($repoId, $snapId);
                } catch (Exception $e) {
                }

                if (empty($repoController->getTaskInfo()['name'])) {
                    if (empty($rawParams['repo-info'])) {
                        throw new Exception('The repository targeted by this task has been deleted');
                    }

                    $repoController->setFromTaskInfo($rawParams['repo-info']);
                }
            }

            // Include table template for the task
            ob_start();
            include_once(ROOT . '/views/templates/tasks/' . $taskTemplate . '.inc.php');
            $output .= ob_get_clean();

            // Steps of the task, or a message if it has none yet (e.g. task waiting to be run)
            if (!empty($steps)) {
                $output .= '<div class="steps-container" task-id="' . $taskId . '">' . $steps . '</div>';
            } else {
                ob_start();
                include(ROOT . '/views/includes/containers/tasks/log/no-step.inc.php');
                $output .= ob_get_clean();
            }
        }
    }
} catch (TaskNotExecutedYet) {
    $taskNotExecutedYet = true;
} catch (Exception $e) {
    $taskFound = false;
    $taskErrorMessage = $e->getMessage();
}

unset($taskController, $taskListingController, $repoController);
