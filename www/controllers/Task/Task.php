<?php

namespace Controllers\Task;

use Controllers\User\Permission\Task as TaskPermission;
use Controllers\Task\Form\Param\Schedule;
use Controllers\History\Save as History;
use Controllers\Task\Log\SubStep;
use Controllers\Task\Log\Step;
use Controllers\Utils\Convert;
use Controllers\Utils\Cron;
use Controllers\Repo\Repo;
use Controllers\Process;
use JsonException;
use Exception;
use Error;
use DateTime;

class Task
{
    private $id;
    private $status;
    private $error;
    private $type;
    private $date;
    private $time;
    private $timeStart;
    protected $model;
    private $profileController;
    private $layoutContainerReloadController;

    public function __construct()
    {
        $this->model = new \Models\Task\Task();
        $this->profileController = new \Controllers\Profile();
        $this->layoutContainerReloadController = new \Controllers\Layout\ContainerReload();
    }

    public function getId()
    {
        return $this->id;
    }

    public function getDate()
    {
        return $this->date;
    }

    public function getTime()
    {
        return $this->time;
    }

    public function getType()
    {
        return $this->type;
    }

    public function getStatus()
    {
        return $this->status;
    }

    public function getError()
    {
        return $this->error;
    }

    public function getDuration()
    {
        return microtime(true) - $this->timeStart;
    }

    public function setId(int $id)
    {
        $this->id = $id;
    }

    public function setDate(string $date)
    {
        $this->date = $date;
    }

    public function setTime(string $time)
    {
        $this->time = $time;
    }

    public function setType(string $type)
    {
        $this->type = $type;
    }

    public function setStatus(string $status)
    {
        $this->status = $status;
    }

    public function setError(string $error)
    {
        $this->error = $error;
    }

    /**
     *  Get task details by Id
     */
    public function getById(int $id): array
    {
        return $this->model->getById($id);
    }

    /**
     *  Update date in database
     */
    public function updateDate(int $id, string $date): void
    {
        $this->model->updateDate($id, $date);
    }

    /**
     *  Update time in database
     */
    public function updateTime(int $id, string $time): void
    {
        $this->model->updateTime($id, $time);
    }

    /**
     *  Update raw_params in database
     */
    public function updateRawParams(int $id, string $rawParams): void
    {
        $this->model->updateRawParams($id, $rawParams);
    }

    /**
     *  Update status in database
     */
    public function updateStatus(int $id, string $status): void
    {
        $this->model->updateStatus($id, $status);
    }

    /**
     *  Update status in database only if the task currently has the expected status
     *  Return true if the status has been updated
     */
    public function updateStatusIf(int $id, string $from, string $to): bool
    {
        return $this->model->updateStatusIf($id, $from, $to);
    }

    /**
     *  Update duration in database
     */
    public function updateDuration(int $id, string $duration): void
    {
        $this->model->updateDuration($id, $duration);
    }

    /**
     *  Return last done task Id
     *  Can return null if no task is found (e.g. brand new installation with no task)
     */
    public function getLastTaskId(string $status = ''): int|null
    {
        return $this->model->getLastTaskId($status);
    }

    /**
     *  Get last scheduled task (last 7 days)
     */
    public function getLastScheduledTask()
    {
        return $this->model->getLastScheduledTask();
    }

    /**
     *  Get next scheduled task
     */
    public function getNextScheduledTask()
    {
        return $this->model->getNextScheduledTask();
    }

    /**
     *  Return true if a task is running
     */
    public function somethingRunning()
    {
        return $this->model->somethingRunning();
    }

    /**
     *  Return repository from task Id
     *  Return string if $string is true, otherwise return an array with the repository details
     */
    public function getRepo(int $id, $string = true): string|array
    {
        try {
            // Retrieve task informations
            $taskInfo = $this->getById($id);

            try {
                $taskRawParams = json_decode($taskInfo['Raw_params'], true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new Exception('could not decode task parameters: ' . $e->getMessage());
            }
        } catch (Exception $e) {
            return 'Error retrieving repository: ' . strtolower($e->getMessage());
        }

        return $this->getRepoFromParams($taskRawParams, $string);
    }

    /**
     *  Return repository from task parameters
     *  Return string if $string is true, otherwise return an array with the repository details
     */
    public function getRepoFromParams(array $taskRawParams, $string = true): string|array
    {
        $repoController = new Repo();

        try {
            /**
             *  Case of a mirror task, the mirror details are in the database, or in the repo-info stored when the task
             *  was created (mirror to create, or mirror deleted since)
             */
            if (($taskRawParams['domain'] ?? '') == 'mirror') {
                unset($repoController);

                // A task grouping sub-tasks targets the mirrors of its sub-tasks
                if (!empty($taskRawParams['tasks'])) {
                    $labels = [];

                    foreach ($taskRawParams['tasks'] as $subTaskParams) {
                        $labels[] = $this->getRepoFromParams($subTaskParams);
                    }

                    $labels = array_unique($labels);
                    $description = count($labels) == 1 ? $labels[0] : count($labels) . ' mirrors';

                    if ($string) {
                        return $description;
                    }

                    return [
                        'type' => 'group',
                        'name' => $description
                    ];
                }

                $info = $taskRawParams['repo-info'] ?? [];

                // A task created without the stored details (e.g. by an older version): a mirror to create is described by its parameters
                if (empty($info) and ($taskRawParams['action'] ?? '') == 'create') {
                    $info = [
                        'name' => !empty($taskRawParams['name']) ? $taskRawParams['name'] : ($taskRawParams['source'] ?? ''),
                        'package-type' => $taskRawParams['package-type'] ?? '',
                        'releasever' => \Controllers\Mirror\Mirror::getReleaseverParam($taskRawParams['package-type'] ?? '', $taskRawParams)
                    ];
                }

                $mirror = [
                    'Name' => $info['name'] ?? '',
                    'Releasever' => in_array($info['package-type'] ?? '', \Controllers\Mirror\Mirror::RELEASEVER_TYPES) ? ($info['releasever'] ?? '') : '',
                    'Package_type' => $info['package-type'] ?? ''
                ];

                if (!empty($taskRawParams['mirror-id']) and is_numeric($taskRawParams['mirror-id'])) {
                    $mirrorInfo = (new \Controllers\Mirror\Mirror())->getById((int) $taskRawParams['mirror-id']);

                    if (!empty($mirrorInfo)) {
                        $mirror = $mirrorInfo;
                    }
                }

                // The mirror has been deleted and its details were not stored in the task: only its Id is known
                if (empty($mirror['Name']) and !empty($taskRawParams['mirror-id']) and is_numeric($taskRawParams['mirror-id'])) {
                    $mirror = [
                        'Name' => 'Deleted mirror #' . $taskRawParams['mirror-id'],
                        'Releasever' => '',
                        'Package_type' => ''
                    ];
                }

                if (empty($mirror['Name'])) {
                    throw new Exception('unknown mirror');
                }

                $label = \Controllers\Mirror\Mirror::getLabel($mirror['Name'], $mirror['Releasever']);

                if ($string) {
                    return $label;
                }

                return [
                    'type' => $mirror['Package_type'],
                    'name' => $label
                ];
            }

            // Case where the task groups sub-tasks, the repositories are the ones of its sub-tasks
            if (!empty($taskRawParams['tasks'])) {
                unset($repoController);

                $description = count($taskRawParams['tasks']) . ' repositories';

                if ($string) {
                    return $description;
                }

                return [
                    'type' => 'group',
                    'name' => $description
                ];
            }

            // Case where the task targets a dynamic set of repositories, there is no fixed repository
            if (Target::isDynamic($taskRawParams)) {
                unset($repoController);

                $description = Target::describe($taskRawParams['target']);

                if ($string) {
                    return $description;
                }

                return [
                    'type' => 'target',
                    'name' => $description
                ];
            }

            try {
                if (!empty($taskRawParams['source-snap-id'])) {
                    if (is_numeric($taskRawParams['source-snap-id'])) {
                        $repoController->getAllById('', $taskRawParams['source-snap-id'], '');
                    }
                } else if (!empty($taskRawParams['repo-id'])) {
                    if (is_numeric($taskRawParams['repo-id'])) {
                        // Also load the targeted snapshot if any (e.g. snapshot to update), to retrieve its date
                        $snapId = (!empty($taskRawParams['snap-id']) and is_numeric($taskRawParams['snap-id'])) ? $taskRawParams['snap-id'] : '';
                        $repoController->getAllById($taskRawParams['repo-id'], $snapId, '');
                    }
                } else if (!empty($taskRawParams['snap-id'])) {
                    if (is_numeric($taskRawParams['snap-id'])) {
                        $repoController->getAllById('', $taskRawParams['snap-id'], '');
                    }
                }
            } catch (Exception $e) {
                // Repository has been deleted, its details are retrieved from the task parameters below
            }

            // Repository details from the database, or from the info stored in the task parameters (repository to create, or deleted since)
            $repoInfo = $repoController->getTaskInfo();

            // Current date and time of the targeted snapshot, only when they come from the database (the snapshot still exists)
            $snapshotDate = $repoInfo['date'] ?? '';
            $snapshotTime = $repoInfo['time'] ?? '';

            if (empty($repoInfo['name']) and !empty($taskRawParams['repo-info'])) {
                $repoInfo = $taskRawParams['repo-info'];
            }

            if (!empty($repoInfo['name'])) {
                $name = $repoInfo['name'];

                if (($repoInfo['package-type'] ?? '') == 'deb') {
                    $dist       = $repoInfo['dist'] ?? '';
                    $component  = $repoInfo['section'] ?? '';
                }
                if (($repoInfo['package-type'] ?? '') == 'rpm') {
                    $releasever = $repoInfo['releasever'] ?? '';
                }
            }

            unset($repoController);

            if (!empty($dist) and !empty($component)) {
                $repo = [
                    'type' => 'deb',
                    'name' => $name,
                    'dist' => $dist,
                    'component' => $component,
                    'label' => $name . ' ❯ ' . $dist . ' ❯ ' . $component,
                    'snapshot-date' => $snapshotDate,
                    'snapshot-time' => $snapshotTime
                ];

                if ($string) {
                    return $repo['label'];
                }
            }

            if (!empty($releasever)) {
                $repo = [
                    'type' => 'rpm',
                    'name' => $name,
                    'releasever' => $releasever,
                    'label' => $name . ' ❯ ' . $releasever,
                    'snapshot-date' => $snapshotDate,
                    'snapshot-time' => $snapshotTime
                ];

                if ($string) {
                    return $repo['label'];
                }
            }

            if (empty($repo)) {
                throw new Exception('unknown repository');
            }

            return $repo;
        } catch (Exception $e) {
            return 'Error retrieving repository: ' . strtolower($e->getMessage());
        }
    }

    /**
     *  Add a new task in database
     *  @param array $params
     *  @param int|null $parentTaskId Id of the task that generated this task, if any (e.g. a scheduled task targeting a group of repositories)
     *  @param bool $started Insert an immediate task as already running, so that it never goes through the queue (a parent task, which only dispatches sub-tasks)
     */
    private function new(array $params, int|null $parentTaskId = null, bool $started = false): int
    {
        /**
         *  Default values
         *  By default the task is immediate and is queued
         */
        $type = 'immediate';
        $status = 'queued';
        $date = null;
        $time = null;

        /**
         *  If task is scheduled then overwrite the type and status
         *  Task is not queued immediately, it will be queued at the scheduled time (when the service will launch the task)
         */
        if ($params['schedule']['scheduled'] == 'true') {
            $type = 'scheduled';
            $status = 'scheduled';
        } elseif ($started) {
            $status = 'running';
            $date = date('Y-m-d');
            $time = date('H:i:s');
        }

        // Clean the schedule parameters (remove unnecessary parameters depending on the schedule type)
        $params = Schedule::clean($params);

        try {
            $paramsJson = json_encode($params, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Could not encode task parameters: ' . $e->getMessage());
        }

        /**
         *  A sub-task is attributed to the user who launched its parent task, as it may be created
         *  by the service (scheduled parent task) where no user is authenticated
         */
        if (!empty($parentTaskId)) {
            $launchedBy = $this->getById($parentTaskId)['Launched_by'] ?? null;
        } else {
            $launchedBy = (new \Controllers\User\User())->getCurrentUsername();
        }

        /**
         *  Add the task in database
         */
        $taskId = $this->model->new($type, $paramsJson, $status, $parentTaskId, $launchedBy, $date, $time);

        return $taskId;
    }

    /**
     *  Execute one or more tasks
     *  @param int|null $parentTaskId Id of the task that generated these tasks, if any (e.g. a scheduled task targeting a group of repositories)
     *  @param bool $dispatch Start the queued tasks right away, the caller does it otherwise (e.g. once for many scheduled tasks)
     */
    public function execute(array $tasksParams, int|null $parentTaskId = null, bool $dispatch = true): int|array
    {
        $tasks = [];
        $tasksToExecute = [];

        // Some parameters describe several tasks at once, so they are first split into individual tasks
        $tasksParams = $this->splitParams($tasksParams);

        /**
         *  An action targeting several repositories generates as many tasks, which are grouped under
         *  a parent task so that they are listed, followed and reported as a single operation
         */
        if (count($tasksParams) > 1 and empty($parentTaskId)) {
            $parentTaskParams = [
                'action'   => $tasksParams[0]['action'],
                'schedule' => $tasksParams[0]['schedule'],

                // Kept so that a scheduled parent task can create its sub-tasks when it runs
                'tasks'    => $tasksParams
            ];

            // Mirrors tasks are identified by their domain
            if (!empty($tasksParams[0]['domain'])) {
                $parentTaskParams['domain'] = $tasksParams[0]['domain'];
            }

            /**
             *  An immediate parent task stays running as long as one of its sub-tasks is. It is inserted as
             *  running, as a queued task without sub-task yet could be started by the queue as a task of its own.
             */
            $parentTaskId = $this->new($parentTaskParams, null, true);

            /**
             *  A scheduled parent task only creates its sub-tasks when it reaches its execution time,
             *  so there is nothing left to do for now
             */
            if ($tasksParams[0]['schedule']['scheduled'] == 'true') {
                return $parentTaskId;
            }
        }

        /**
         *  Sub-tasks are created while holding the queue lock, so that none of them can be started (and close
         *  the parent task when it ends) while the remaining ones are still being created
         */
        $lock = !empty($parentTaskId) ? Queue::lock() : null;

        try {
            foreach ($tasksParams as $taskParams) {
                // Generate a new task containing all the parameters needed to execute the task retrieve its Id
                $taskId = $this->new($taskParams, $parentTaskId);

                // Execute the task now if it is not scheduled
                if ($taskParams['schedule']['scheduled'] != 'true') {
                    $tasksToExecute[] = $taskId;
                }

                // Add task Id to the list of executed tasks
                $tasks[] = $taskId;
            }
        } finally {
            $lock?->release();
        }

        // Start the queued tasks for which a slot is available, the others are started as slots are freed
        if ($dispatch and !empty($tasksToExecute)) {
            (new Queue())->dispatch();
        }

        // The parent task is the entry point of the whole operation
        if (!empty($parentTaskId)) {
            return $parentTaskId;
        }

        // Return the Id of the executed task or an array with all the executed tasks Id
        if (count($tasks) == 1) {
            return $tasks[0];
        } else {
            return $tasks;
        }
    }

    /**
     *  Split the parameters describing several tasks at once into individual task parameters
     *  A new repository can target multiple releasever (rpm) or multiple dist/section (deb), and
     *  each of them is a task of its own
     */
    private function splitParams(array $tasksParams): array
    {
        $params = [];

        foreach ($tasksParams as $taskParams) {
            // Mirrors creation is never split, a mirror contains all its distributions / components / archs
            if ($taskParams['action'] != 'create' or ($taskParams['domain'] ?? '') == 'mirror') {
                $params[] = $taskParams;
                continue;
            }

            if ($taskParams['package-type'] == 'rpm') {
                foreach ($taskParams['releasever'] as $releasever) {
                    $params[] = array_merge($taskParams, ['releasever' => $releasever]);
                }
            }

            if ($taskParams['package-type'] == 'deb') {
                foreach ($taskParams['dist'] as $dist) {
                    foreach ($taskParams['section'] as $section) {
                        $params[] = array_merge($taskParams, ['dist' => $dist, 'section' => $section]);
                    }
                }
            }
        }

        // Store the details of the targeted repository or mirror in each task
        return array_map(function (array $taskParams): array {
            return ($taskParams['domain'] ?? '') == 'mirror' ? $this->addMirrorInfo($taskParams) : $this->addRepoInfo($taskParams);
        }, $params);
    }

    /**
     *  Store the details of the mirror targeted by a task in its parameters (repo-info, same format as repositories),
     *  so that the task can still be described once the mirror has been deleted
     */
    private function addMirrorInfo(array $taskParams): array
    {
        // A grouping task has no mirror of its own
        if (!empty($taskParams['tasks'])) {
            return $taskParams;
        }

        // The mirror to create is described by the task parameters, the other actions target an existing mirror
        if ($taskParams['action'] == 'create') {
            // If no name has been given, the source repository name is used
            if (empty($taskParams['name'])) {
                $taskParams['name'] = $taskParams['source'] ?? '';
            }

            $mirror = [
                'Name'         => $taskParams['name'] ?? '',
                'Package_type' => $taskParams['package-type'] ?? '',
                'Releasever'   => \Controllers\Mirror\Mirror::getReleaseverParam($taskParams['package-type'] ?? '', $taskParams),
                'Source'       => $taskParams['source'] ?? ''
            ];
        } else {
            if (empty($taskParams['mirror-id']) or !is_numeric($taskParams['mirror-id'])) {
                return $taskParams;
            }

            $mirror = (new \Controllers\Mirror\Mirror())->getById((int) $taskParams['mirror-id']);

            // Mirror may already be deleted (e.g. a scheduled task executed afterwards), keep the stored info
            if (empty($mirror)) {
                return $taskParams;
            }
        }

        $taskParams['repo-info'] = array_filter([
            'name'         => $mirror['Name'],
            'package-type' => $mirror['Package_type'],
            'releasever'   => in_array($mirror['Package_type'], \Controllers\Mirror\Mirror::RELEASEVER_TYPES) ? $mirror['Releasever'] : '',
            'source'       => $mirror['Source']
        ]);

        return $taskParams;
    }

    /**
     *  Store the details of the repository targeted by a task in its parameters (repo-info),
     *  so that the task can still be described once the repository has been deleted
     */
    private function addRepoInfo(array $taskParams): array
    {
        // Grouping and dynamic tasks have no repository of their own
        if (!empty($taskParams['tasks']) or Target::isDynamic($taskParams)) {
            return $taskParams;
        }

        // The repository to create is described by the task parameters, its name is the alias if set, otherwise the source repository name
        if ($taskParams['action'] == 'create') {
            $taskParams['repo-info'] = array_filter([
                'name'         => !empty($taskParams['alias']) ? $taskParams['alias'] : $taskParams['source'],
                'package-type' => $taskParams['package-type'],
                'releasever'   => $taskParams['package-type'] == 'rpm' ? $taskParams['releasever'] : '',
                'dist'         => $taskParams['package-type'] == 'deb' ? $taskParams['dist'] : '',
                'section'      => $taskParams['package-type'] == 'deb' ? $taskParams['section'] : '',
                'source'       => $taskParams['source'],
                'arch'         => $taskParams['arch'] ?? []
            ]);

            return $taskParams;
        }

        $repoController = new Repo();

        try {
            if (!empty($taskParams['snap-id']) and is_numeric($taskParams['snap-id'])) {
                $repoController->getAllById(null, $taskParams['snap-id']);
            } elseif (!empty($taskParams['repo-id']) and is_numeric($taskParams['repo-id'])) {
                $repoController->getAllById($taskParams['repo-id']);
            }
        } catch (Exception $e) {
            // Repository has been deleted, the stored info is kept below
        }

        $info = $repoController->getTaskInfo();

        // Repository may already be deleted (e.g. a scheduled task executed afterwards), keep the stored info
        if (!empty($info['name'])) {
            $taskParams['repo-info'] = $info;

            // Some tasks only specify a snapshot: its repository must still be known once the snapshot has been deleted
            if (empty($taskParams['repo-id'])) {
                $taskParams['repo-id'] = strval($repoController->getRepoId());
            }
        }

        return $taskParams;
    }

    /**
     *  Close the parent task of a sub-task that has just ended
     *  A parent task has no execution of its own, it only dispatches sub-tasks, so it is closed as
     *  soon as none of them is left running, with a status summarizing their results
     */
    public function closeParent(int $parentTaskId): void
    {
        $taskListingController = new Listing();

        $parentTask = $this->getById($parentTaskId);

        // Nothing to do if the parent task has already been closed
        if (empty($parentTask) or $parentTask['Status'] != 'running') {
            return;
        }

        $summary = $taskListingController->getSubTasksSummary($parentTaskId);

        // The parent task can only be closed once its last sub-task has ended
        if (empty($summary) or $summary['ongoing'] > 0) {
            return;
        }

        // Total duration of the parent task, from the moment it dispatched its sub-tasks
        $duration = Convert::microtimeToHuman(time() - strtotime($parentTask['Date'] . ' ' . $parentTask['Time']));

        /**
         *  Several sub-tasks can end at the same time and all reach this point, so the closing of the
         *  parent task acts as a lock: only the one that actually closed it sends the notification
         */
        if (!$this->model->closeIfRunning($parentTaskId, $summary['status'], $duration)) {
            return;
        }

        $taskNotifyController = new Notify();
        $taskNotifyController->result($parentTaskId, $summary);

        // Update layout containers states
        $this->layoutContainerReloadController->reload('tasks/tasks');
        $this->layoutContainerReloadController->reload('tasks/log');
    }

    /**
     *  Return true if task exists in database
     */
    public function exists(int $id): bool
    {
        return $this->model->exists($id);
    }

    /**
     *  Check that the user is allowed to view the repositories or mirrors targeted by a task, before showing it or acting on it
     *  See \Controllers\User\Permission\Task::allowedToView()
     */
    public function checkAllowedToView(int $id): void
    {
        $task = $this->getById($id);

        try {
            $params = json_decode($task['Raw_params'] ?? '', true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $params = null;
        }

        if (!TaskPermission::allowedToView(is_array($params) ? $params : null, $task['Launched_by'] ?? null)) {
            throw new Exception('You are not allowed to access task #' . $id);
        }
    }

    /**
     *  Return true if the task has generated sub-tasks
     */
    public function isParent(int $id): bool
    {
        return $this->model->isParent($id);
    }

    /**
     *  Relaunch a task
     */
    public function relaunch(int $id): int
    {
        if (!TaskPermission::allowedAction('relaunch')) {
            throw new Exception('You are not allowed to relaunch a task');
        }

        // Check if task exists
        if (!$this->exists($id)) {
            throw new Exception('Task #' . $id . ' does not exist');
        }

        // The user must be allowed to view the repositories or mirrors targeted by the task, as when launching it
        $this->checkAllowedToView($id);

        if ($this->isParent($id)) {
            throw new Exception('Task #' . $id . ' is a parent task and cannot be relaunched, relaunch its sub-tasks instead');
        }

        // Only the latest attempt of a task can be relaunched, so that a task has at most one relaunch
        $relaunchTaskId = $this->getRelaunchTaskId($id);

        if (!empty($relaunchTaskId)) {
            throw new Exception('Task #' . $id . ' has already been relaunched by task #' . $relaunchTaskId);
        }

        $task = $this->getById($id);

        // First, create the new task in database, linked to the task it relaunches and to its parent task
        $newTaskId = $this->model->relaunch($id, (new \Controllers\User\User())->getCurrentUsername());

        /**
         *  The parent task of a relaunched sub-task may already be closed: it is reopened so that it
         *  is closed again, with an updated summary and notification, once the relaunch has ended
         */
        if (!empty($task['Parent_task_id'])) {
            $this->updateStatus($task['Parent_task_id'], 'running');
        }

        // If a temporary directory was used for the previous task, then rename it to be used for the new task
        if (file_exists(REPOS_DIR . '/temporary-task-' . $id) and is_dir(REPOS_DIR . '/temporary-task-' . $id)) {
            if (!rename(REPOS_DIR . '/temporary-task-' . $id, REPOS_DIR . '/temporary-task-' . $newTaskId)) {
                throw new Exception('Could not rename temporary directory ' . REPOS_DIR . '/temporary-task-' . $id . ' to ' . REPOS_DIR . '/temporary-task-' . $newTaskId);
            }
        }

        // Execute task as soon as a slot is available
        (new Queue())->dispatch();

        $this->layoutContainerReloadController->reload('tasks/log');
        $this->layoutContainerReloadController->reload('tasks/tasks');

        return $newTaskId;
    }

    /**
     *  Return the Id of the task that relaunched the task $id, or null if it has not been relaunched
     */
    public function getRelaunchTaskId(int $id): int|null
    {
        return $this->model->getRelaunchTaskId($id);
    }

    /**
     *  Duplicate a task in database from its Id and return the new task Id
     */
    public function duplicate(int $id, string $status): int
    {
        return $this->model->duplicate($id, $status);
    }

    /**
     *  Stop a task based on the specified task Id
     */
    public function stop(int $taskId): void
    {
        $this->stopTask($taskId, false);
    }

    /**
     *  Stop a task
     *  @param bool $fromParent The task is a sub-task stopped by its parent task, which closes itself and frees the queue once all its sub-tasks are stopped
     */
    private function stopTask(int $taskId, bool $fromParent): void
    {
        if (!TaskPermission::allowedAction('stop')) {
            throw new Exception('You are not allowed to stop a task');
        }

        // Check if task exists
        if (!$this->exists($taskId)) {
            throw new Exception('Task #' . $taskId . ' does not exist');
        }

        // The user must be allowed to view the repositories or mirrors targeted by the task (already checked on the parent task)
        if (!$fromParent) {
            $this->checkAllowedToView($taskId);
        }

        // Get task details
        $taskInfo = $this->getById($taskId);

        // Check if task is running or waiting to be run
        if ($taskInfo['Status'] != 'running' and $taskInfo['Status'] != 'queued') {
            throw new Exception('Task #' . $taskId . ' is not running');
        }

        /**
         *  A task still waiting in the queue has no process and no log to stop
         *  It is stopped only if it is still queued at this very moment: otherwise it has just been started by
         *  the queue, and is stopped below as a running task
         */
        if ($taskInfo['Status'] == 'queued') {
            if ($this->model->updateStatusIf($taskId, 'queued', 'stopped')) {
                // Update layout containers states
                $this->layoutContainerReloadController->reload('tasks/tasks');
                $this->layoutContainerReloadController->reload('tasks/log');

                // Save history
                History::set('Stopped task #' . $taskId, category: 'task');

                $this->afterStop($taskInfo, $fromParent);

                return;
            }

            $taskInfo = $this->getById($taskId);

            if (($taskInfo['Status'] ?? '') != 'running') {
                throw new Exception('Task #' . $taskId . ' is not running');
            }
        }

        $taskListingController = new Listing();
        $subTasks = $taskListingController->getByParentId($taskId);

        /**
         *  A parent task has no process and no log of its own, so stopping it means stopping the
         *  sub-tasks it launched. They cannot close it once killed, so it is closed here.
         */
        if (!empty($subTasks)) {
            /**
             *  The sub-tasks still waiting in the queue are stopped first, so that none of them is started while
             *  the running ones are being stopped
             */
            foreach ($subTasks as $subTask) {
                if ($subTask['Status'] == 'queued') {
                    $this->model->updateStatusIf((int) $subTask['Id'], 'queued', 'stopped');
                }
            }

            // Then the running sub-tasks are stopped, including those that have just been started by the queue
            foreach ($taskListingController->getByParentId($taskId) as $subTask) {
                if ($subTask['Status'] == 'running') {
                    $this->stopTask((int) $subTask['Id'], true);
                }
            }

            $this->updateStatus($taskId, 'stopped');

            // Update layout containers states
            $this->layoutContainerReloadController->reload('tasks/tasks');
            $this->layoutContainerReloadController->reload('tasks/log');

            // Save history
            History::set('Stopped task #' . $taskId, category: 'task');

            $this->afterStop($taskInfo, $fromParent);

            return;
        }

        $killError = $this->killProcesses($taskId);

        // Update task in database, set status to 'stopped'
        $this->updateStatus($taskId, 'stopped');

        // A killed rebuild task cannot reset the snapshot rebuild state itself
        $this->resetRebuild($taskInfo);

        // Set latest step and substep as stopped, the task may have been stopped before writing any log step
        try {
            (new Step($taskId))->stopped();
            (new SubStep($taskId))->stopped();
        } catch (Exception | Error $e) {
            // Nothing to mark as stopped in the task log
        }

        // Update layout containers states
        $this->layoutContainerReloadController->reload('header/menu');
        $this->layoutContainerReloadController->reload('repos/kpi');
        $this->layoutContainerReloadController->reload('repos/list');
        $this->layoutContainerReloadController->reload('tasks/tasks');
        $this->layoutContainerReloadController->reload('tasks/log');

        // Save history
        History::set('Stopped task #' . $taskId, category: 'task');

        $this->afterStop($taskInfo, $fromParent);

        if (!empty($killError)) {
            throw new Exception($killError);
        }
    }

    /**
     *  Once a task is stopped, close its parent task if it was its last ongoing sub-task, and give the slots
     *  freed to the next queued tasks
     */
    private function afterStop(array $taskInfo, bool $fromParent): void
    {
        // A sub-task stopped by its parent task leaves it to the parent task
        if ($fromParent) {
            return;
        }

        if (!empty($taskInfo['Parent_task_id'])) {
            $this->closeParent((int) $taskInfo['Parent_task_id']);
        }

        (new Queue())->dispatch();
    }

    /**
     *  Mark a running task as failed when its process could not end it (uncaught error, crash, killed process...)
     *  Return false if the task was not running anymore
     */
    public function abort(int $taskId, string $error): bool
    {
        // Only the process of the task or this method can end a running task, never both
        if (!$this->model->updateStatusIf($taskId, 'running', 'error')) {
            return false;
        }

        $taskInfo = $this->getById($taskId);

        // The task may have failed before writing any log step
        try {
            (new SubStep($taskId))->error($error);
            (new Step($taskId))->error();
        } catch (Exception | Error $e) {
            // Nothing to mark as failed in the task log
        }

        // A task that failed this way could not reset the snapshot rebuild state itself
        $this->resetRebuild($taskInfo);

        (new \Controllers\Log\Log())->log('error', 'Task', 'Task #' . $taskId . ' has been marked as failed', $error);

        if (!empty($taskInfo['Parent_task_id'])) {
            $this->closeParent((int) $taskInfo['Parent_task_id']);
        }

        // Update layout containers states
        $this->layoutContainerReloadController->reload('header/menu');
        $this->layoutContainerReloadController->reload('header/general-log-messages');
        $this->layoutContainerReloadController->reload('repos/list');
        $this->layoutContainerReloadController->reload('tasks/tasks');
        $this->layoutContainerReloadController->reload('tasks/log');

        return true;
    }

    /**
     *  Reset the rebuild state of the snapshot of a rebuild task that has not ended by itself, which would
     *  otherwise stay 'running' forever and block any further rebuild or package upload on the snapshot
     */
    private function resetRebuild(array $taskInfo): void
    {
        $taskRawParams = json_decode($taskInfo['Raw_params'] ?? '', true);

        if (!empty($taskRawParams['action']) and $taskRawParams['action'] == 'rebuild' and !empty($taskRawParams['snap-id']) and is_numeric($taskRawParams['snap-id'])) {
            $repoSnapshotController = new \Controllers\Repo\Snapshot\Snapshot();
            $repoSnapshotController->updateRebuild((int) $taskRawParams['snap-id'], 'needed');
        }
    }

    /**
     *  Return the PID of the repomanager.task-run process of the specified task, or null if it is not running
     *  The process title is set by Queue::claim() before the task is marked as running
     */
    public static function getProcessPid(int $id): int|null
    {
        $process = new Process('/usr/bin/pgrep -f -x "repomanager[.]task-run[.]' . $id . '"');
        $process->execute();
        $output = $process->getOutput();
        $process->close();

        // pgrep exits with 1 when no process matches
        if ($process->getExitCode() != 0 or !ctype_digit($output)) {
            return null;
        }

        return (int) $output;
    }

    /**
     *  Return true if repomanager.task-run process is running for the specified task ID
     */
    public static function processRunning(int $id): bool
    {
        return self::getProcessPid($id) !== null;
    }

    /**
     *  Return the PIDs of the direct children of the specified PID
     */
    private function getChildPids(int $pid): array
    {
        $process = new Process('/usr/bin/pgrep -P ' . $pid);
        $process->execute();
        $output = $process->getOutput();
        $process->close();

        // pgrep exits with 1 when no process matches
        if ($process->getExitCode() != 0) {
            return [];
        }

        return array_map('intval', array_filter(explode(PHP_EOL, $output), 'ctype_digit'));
    }

    /**
     *  Suspend the specified process, then its descendants, and return all their PIDs
     *  A suspended process cannot start new children, so the whole tree is caught before being killed.
     *  Signal numbers are used because the pcntl extension (SIGSTOP constant) is not loaded in php-fpm.
     */
    private function suspendProcessTree(int $pid): array
    {
        // The process has already ended (19 = SIGSTOP)
        if (!posix_kill($pid, 19)) {
            return [];
        }

        $pids = [$pid];

        foreach ($this->getChildPids($pid) as $childPid) {
            $pids = array_merge($pids, $this->suspendProcessTree($childPid));
        }

        return $pids;
    }

    /**
     *  Kill the process of the specified task and all its descendants (every command run by the task is one of them)
     *  Return the kill errors, if any
     */
    private function killProcesses(int $taskId): string
    {
        $pid = self::getProcessPid($taskId);
        $error = '';

        if ($pid === null) {
            return $error;
        }

        foreach ($this->suspendProcessTree($pid) as $processPid) {
            // Ignore processes that have ended in the meantime (9 = SIGKILL, 3 = ESRCH)
            if (!posix_kill($processPid, 9) and posix_get_last_error() != 3) {
                $error .= 'Could not kill PID ' . $processPid . ': ' . posix_strerror(posix_get_last_error()) . '<br>';
            }
        }

        return $error;
    }

    /**
     *  Enable a recurrent task
     */
    public function enable(array $tasksId): void
    {
        if (!TaskPermission::allowedAction('enable')) {
            throw new Exception('You are not allowed to enable a task');
        }

        foreach ($tasksId as $id) {
            // Check if task exists
            if (!$this->exists($id)) {
                throw new Exception('Task #' . $id . ' does not exist');
            }

            // The user must be allowed to view the repositories or mirrors targeted by the task
            $this->checkAllowedToView($id);

            // Get task details
            $task = $this->getById($id);

            try {
                $taskRawParams = json_decode($task['Raw_params'], true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new Exception('Could not decode task #' . $id . ' JSON parameters: ' . $e->getMessage());
            }

            // Check if task is a scheduled task
            if ($taskRawParams['schedule']['scheduled'] != 'true') {
                throw new Exception('Task #' . $id . ' is not a scheduled task and cannot be enabled');
            }

            // Do nothing if task is already enabled
            if ($task['Status'] == 'scheduled') {
                continue;
            }

            // Only a disabled task can be enabled, a task already executed cannot
            if ($task['Status'] != 'disabled') {
                $this->refuseExecuted($id, 'enabled');
            }

            // Enable task
            $this->model->enable($id);
        }
    }

    /**
     *  Disable a recurrent task
     */
    public function disable(array $tasksId): void
    {
        if (!TaskPermission::allowedAction('disable')) {
            throw new Exception('You are not allowed to disable a task');
        }

        foreach ($tasksId as $id) {
            // Check if task exists
            if (!$this->exists($id)) {
                throw new Exception('Task #' . $id . ' does not exist');
            }

            // The user must be allowed to view the repositories or mirrors targeted by the task
            $this->checkAllowedToView($id);

            // Get task details
            $task = $this->getById($id);

            try {
                $taskRawParams = json_decode($task['Raw_params'], true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new Exception('Could not decode task #' . $id . ' JSON parameters: ' . $e->getMessage());
            }

            // Check if task is a scheduled task
            if ($taskRawParams['schedule']['scheduled'] != 'true') {
                throw new Exception('Task #' . $id . ' is not a scheduled task and cannot be disabled');
            }

            // Do nothing if task is already disabled
            if ($task['Status'] == 'disabled') {
                continue;
            }

            // Only a task waiting for its execution can be disabled, a task already executed cannot
            if ($task['Status'] != 'scheduled') {
                $this->refuseExecuted($id, 'disabled');
            }

            // Disable task
            $this->model->disable($id);
        }
    }

    /**
     *  Refuse to enable or disable a scheduled task already executed
     *  A recurring task is scheduled again under a new Id at each execution: point to its next occurrence
     */
    private function refuseExecuted(int $id, string $action): void
    {
        $message = 'Task #' . $id . ' has already been executed and cannot be ' . $action;
        $nextId = $this->model->getNextOccurrence($id);

        if (!empty($nextId)) {
            $message .= ', its next occurrence is task #' . $nextId;
        }

        throw new Exception($message);
    }

    /**
     *  Delete one or more tasks
     */
    public function delete(array $tasksId): void
    {
        if (!TaskPermission::allowedAction('delete')) {
            throw new Exception('You are not allowed to delete a task');
        }

        foreach ($tasksId as $id) {
            // Check if task exists
            if (!$this->exists($id)) {
                throw new Exception('Task #' . $id . ' does not exist');
            }

            // The user must be allowed to view the repositories or mirrors targeted by the task
            $this->checkAllowedToView($id);

            // Get task details
            $task = $this->getById($id);

            try {
                $taskRawParams = json_decode($task['Raw_params'], true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new Exception('Could not decode task #' . $id . ' JSON parameters: ' . $e->getMessage());
            }

            // Check if task is a scheduled task or a queued task, only these types of tasks can be deleted
            if ($taskRawParams['schedule']['scheduled'] != 'true' and $task['Status'] != 'queued') {
                throw new Exception('Task #' . $id . ' is not a scheduled task and cannot be deleted');
            }

            /**
             *  A queued task is deleted only if it is still queued at this very moment, it may have just been
             *  started by the queue. Its parent task is closed if it was its last ongoing sub-task.
             */
            if ($task['Status'] == 'queued') {
                if (!$this->model->deleteIfStatus($id, 'queued')) {
                    throw new Exception('Task #' . $id . ' has just been started and cannot be deleted anymore');
                }

                if (!empty($task['Parent_task_id'])) {
                    $this->closeParent((int) $task['Parent_task_id']);
                }

                // The task may have been one of the next tasks to start
                (new Queue())->dispatch();

                continue;
            }

            // Delete task
            $this->model->delete($id);
        }
    }

    /**
     *  Return an array with the day and time left before the task is executed
     */
    public function getDayTimeLeft(int $taskId): array
    {
        $dateNow = new DateTime(DATE_YMD);
        $timeNow = new DateTime(date('H:i'));

        $schedule = [
            'date' => '',
            'time' => '',
            'left' => [
                'days' => '',
                'time' => ''
            ],
        ];

        /**
         *  Retrieve task details
         */
        $task = $this->getById($taskId);
        $taskRawParams = json_decode($task['Raw_params'], true);

        /**
         *  Case it is a unique task
         */
        if ($taskRawParams['schedule']['schedule-type'] == 'unique') {
            $taskDate = new DateTime($taskRawParams['schedule']['schedule-date']);
            $taskTime = new DateTime($taskRawParams['schedule']['schedule-time']);

            $schedule['date'] = $taskDate->format('Y-m-d');
            $schedule['time'] = $taskTime->format('H:i');
        }

        /**
         *  Case it is a recurring task
         */
        if ($taskRawParams['schedule']['schedule-type'] == 'recurring') {
            /**
             *  Hourly
             */
            if ($taskRawParams['schedule']['schedule-frequency'] == 'hourly') {
                $nextScheduledTaskTime = date('H:00', strtotime(date('H:i') . ' + 1hour '));
                $taskTime = new DateTime($nextScheduledTaskTime);

                if ($nextScheduledTaskTime == '00:00') {
                    $taskDate = $dateNow;
                    $taskDate = $taskDate->modify('+1 day');
                } else {
                    $taskDate = $dateNow;
                }

                $schedule['date'] = $taskDate->format('Y-m-d');
                $schedule['time'] = $taskTime->format('H:i');
            }

            /**
             *  Daily
             */
            if ($taskRawParams['schedule']['schedule-frequency'] == 'daily') {
                $nextScheduledTaskTime = $taskRawParams['schedule']['schedule-time'];

                /**
                 *  If next scheduled task time is less than current time then it means that it has already been executed today, so
                 *  it will be scheduled for tomorrow
                 */
                if (str_replace(':', '', $taskRawParams['schedule']['schedule-time']) < $timeNow->format('Hi')) {
                    $nextScheduledTaskDate = new DateTime('tomorrow');
                } else {
                    $nextScheduledTaskDate = new DateTime(DATE_YMD);
                }

                $taskDate = new DateTime($nextScheduledTaskDate->format('Y-m-d'));
                $taskTime = new DateTime($nextScheduledTaskTime);

                $schedule['date'] = $taskDate->format('Y-m-d');
                $schedule['time'] = $taskTime->format('H:i');
            }

            /**
             *  Weekly
             */
            if ($taskRawParams['schedule']['schedule-frequency'] == 'weekly') {
                $nextScheduledTaskTime = $taskRawParams['schedule']['schedule-time'];

                /**
                 *  Get today day name, this will be the start day
                 */
                $dateLoop = new DateTime(DATE_YMD);

                /**
                 *  Give it 7 tries to find the next scheduled task day
                 */
                for ($i = 0; $i < 7; $i++) {
                    /**
                     *  If the current day of the loop is in the scheduled days, then break the loop because we found the next scheduled task day
                     */
                    if (in_array(strtolower($dateLoop->format('l')), $taskRawParams['schedule']['schedule-day'])) {
                        /**
                         *  If there is actually a scheduled task today, then check if the scheduled time is greater than the current time
                         */
                        if ($dateLoop->format('l') == $dateNow->format('l')) {
                            /**
                             *  If the scheduled time is greater than the current time, then the task will be executed today at the scheduled time
                             */
                            if (explode(':', $taskRawParams['schedule']['schedule-time'])[0] > $timeNow->format('H')) {
                                $nextScheduledTaskDate = new DateTime(DATE_YMD);
                            /**
                             *  If the scheduled time is less than the current time, then the task will be executed another day
                             */
                            } else {
                                /**
                                 *  If there is more than one scheduled day, then the task will be executed the next scheduled day
                                 */
                                if (count($taskRawParams['schedule']['schedule-day']) > 1) {
                                    $dateLoop = $dateLoop->modify('+1 day');
                                    continue;
                                }

                                /**
                                 *  If there is only one scheduled day and it is the same day as today, then the task will be executed next week
                                 */
                                $nextScheduledTaskDate = new DateTime(date('Y-m-d', strtotime('next ' . $dateLoop->format('l'))));
                            }
                        } else {
                            // e.g: strtotime('next monday')
                            $nextScheduledTaskDate = new Datetime(date('Y-m-d', strtotime('next ' . $dateLoop->format('l'))));
                        }

                        break;
                    }

                    $dateLoop = $dateLoop->modify('+1 day');
                }

                $taskDate = new DateTime($nextScheduledTaskDate->format('Y-m-d'));
                $taskTime = new DateTime($nextScheduledTaskTime);

                $schedule['date'] = $taskDate->format('Y-m-d');
                $schedule['time'] = $taskTime->format('H:i');
            }

            /**
             *  Monthly
             */
            if ($taskRawParams['schedule']['schedule-frequency'] == 'monthly') {
                $nextScheduledTaskTime = $taskRawParams['schedule']['schedule-time'];

                /**
                 *  Determine day position
                 *  e.g. 1st monday of the month, last friday of the month, ...
                 */

                /**
                 *  First, define a DateTime object with the current date or whatever
                 *  Then modify the date to get the first/second/third/last monday/tuesday/... of the month and retrieve the date
                 */
                $dateObject = new DateTime(DATE_YMD);
                $nextScheduledTaskDate = $dateObject->modify($taskRawParams['schedule']['schedule-monthly-day-position'] . ' ' . $taskRawParams['schedule']['schedule-monthly-day'] . ' of this month')->format('Y-m-d');

                /**
                 *  Check if the scheduled task date is in the past, or if it's today but the scheduled time has passed
                 */
                $scheduledDateTime = new DateTime($nextScheduledTaskDate . ' ' . $taskRawParams['schedule']['schedule-time']);
                $currentDateTime = new DateTime(DATE_YMD . ' ' . date('H:i:s'));

                if ($scheduledDateTime <= $currentDateTime) {
                    // Reset the date object and get the next month's occurrence
                    $dateObject = new DateTime(DATE_YMD);
                    $nextScheduledTaskDate = $dateObject->modify($taskRawParams['schedule']['schedule-monthly-day-position'] . ' ' . $taskRawParams['schedule']['schedule-monthly-day'] . ' of next month')->format('Y-m-d');
                }

                $taskDate = new DateTime($nextScheduledTaskDate);
                $taskTime = new DateTime($nextScheduledTaskTime);

                $schedule['date'] = $taskDate->format('Y-m-d');
                $schedule['time'] = $taskTime->format('H:i');
            }

            /**
             *  Cron
             */
            if ($taskRawParams['schedule']['schedule-frequency'] == 'cron') {
                try {
                    $nextOccurrence = Cron::nextOccurrence(
                        $taskRawParams['schedule']['schedule-cron'] ?? '',
                        new DateTime(date('Y-m-d H:i'))
                    );

                    if (!empty($nextOccurrence)) {
                        $taskDate = new DateTime($nextOccurrence->format('Y-m-d'));
                        $taskTime = new DateTime($nextOccurrence->format('H:i'));

                        $schedule['date'] = $taskDate->format('Y-m-d');
                        $schedule['time'] = $taskTime->format('H:i');
                    }
                } catch (Exception $e) {
                    $schedule['date'] = '';
                    $schedule['time'] = '';
                }
            }
        }

        /**
         *  Calculate number of days left
         */
        if (!isset($taskDate) || !isset($taskTime)) {
            return $schedule;
        }

        $schedule['left']['days'] = $taskDate->diff($dateNow)->days;

        /**
         *  Calculate time left
         *  If there is less than 1 hour left, then display only minutes
         *  Otherwise display hours and minutes
         */
        if ($taskTime->diff($timeNow)->h == 0) {
            $schedule['left']['time'] = $taskTime->diff($timeNow)->format('%im');
        } else {
            $schedule['left']['time'] = $taskTime->diff($timeNow)->format('%hh%im');
        }

        unset($task, $taskRawParams, $dateNow, $timeNow, $taskDate, $taskTime, $nextScheduledTaskTime, $nextScheduledTaskDate);

        return $schedule;
    }

    /**
     *  Return tasks older than a specific date
     */
    private function getOlderThan(string $date): array
    {
        return $this->model->getOlderThan($date);
    }

    /**
     *  Clean older tasks from database
     */
    public function clean(): void
    {
        /**
         *  Get the list of tasks older than X days
         */
        $tasks = $this->getOlderThan(date('Y-m-d', strtotime('-' . TASK_CLEAN_OLDER_THAN . ' days')));

        /**
         *  Delete tasks and their logs
         */
        foreach ($tasks as $task) {
            // Old task logs were stored in a txt file
            if (!empty($task['Logfile']) and file_exists(MAIN_LOGS_DIR . '/' . $task['Logfile'])) {
                if (!unlink(MAIN_LOGS_DIR . '/' . $task['Logfile'])) {
                    throw new Exception('Could not delete task log file ' . MAIN_LOGS_DIR . '/' . $task['Logfile']);
                }
            }

            // New task logs are stored in a database file
            $files = [
                MAIN_LOGS_DIR . '/repomanager-task-' . $task['Id'] . '-log.db',
                MAIN_LOGS_DIR . '/repomanager-task-' . $task['Id'] . '-log.db-shm',
                MAIN_LOGS_DIR . '/repomanager-task-' . $task['Id'] . '-log.db-wal',
                MAIN_LOGS_DIR . '/repomanager-task-' . $task['Id'] . '-log.process'
            ];

            foreach ($files as $file) {
                if (file_exists($file)) {
                    if (!unlink($file)) {
                        throw new Exception('Could not delete task log file ' . $file);
                    }
                }
            }

            // Delete task from database
            $this->model->delete($task['Id']);
        }

        unset($tasks, $files);
    }

    /**
     *  Get latest task status for a snapshot Id
     */
    public function getLatestStatus(string $snapId): array
    {
        return $this->model->getLatestStatus($snapId);
    }

    /**
     *  Generate a human readable literal action from the technical action name
     */
    public static function generateLiteralAction(array $task): array
    {
        // Try to decode the task parameters
        try {
            $taskRawParams = json_decode($task['Raw_params'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            return [
                'title' => 'Error: could not decode task #' . $task['Id'] . ' JSON parameters: ' . $e->getMessage(),
                'icon' => 'error.svg'
            ];
        }

        // Default values
        $title = ucfirst($taskRawParams['action']);
        $icon = 'rocket.svg';

        if ($taskRawParams['action'] == 'create') {
            $repoType = $taskRawParams['repo-type'] ?? ($taskRawParams['tasks'][0]['repo-type'] ?? null);

            $title = match ($repoType) {
                'local' => 'New local repository',
                'curated' => 'New curated repository',
                default => 'New repository',
            };
            $icon = 'plus.svg';
        }

        if ($taskRawParams['action'] == 'update') {
            $title = 'Update repository';
            $icon = 'update.svg';
        }
        if ($taskRawParams['action'] == 'env') {
            $title = 'Point an environment';
            $icon = 'link.svg';
        }
        if ($taskRawParams['action'] == 'removeEnv') {
            $title = 'Remove an environment';
            $icon = 'delete.svg';
        }
        if ($taskRawParams['action'] == 'rebuild') {
            $title = 'Rebuild repository metadata';
            $icon = 'update.svg';
        }
        if ($taskRawParams['action'] == 'rename') {
            $title = 'Rename repository';
            $icon = 'edit.svg';
        }
        if ($taskRawParams['action'] == 'duplicate') {
            $title = 'Duplicate repository';
            $icon = 'duplicate.svg';
        }
        if ($taskRawParams['action'] == 'delete') {
            $title = 'Delete snapshot';
            $icon = 'delete.svg';
        }

        // Mirrors tasks
        if (($taskRawParams['domain'] ?? '') == 'mirror') {
            if ($taskRawParams['action'] == 'create') {
                $title = 'New mirror';
            }
            if ($taskRawParams['action'] == 'update') {
                $title = 'Sync mirror';
            }
            if ($taskRawParams['action'] == 'env') {
                $title = 'Point an environment (mirror)';
            }
            if ($taskRawParams['action'] == 'removeEnv') {
                $title = 'Remove an environment (mirror)';
            }
            if ($taskRawParams['action'] == 'delete') {
                // A task grouping sub-tasks does not target a snapshot itself, its sub-tasks do
                $deleteSnapshot = !empty($taskRawParams['mirror-snap-id']) || !empty($taskRawParams['tasks'][0]['mirror-snap-id']);
                $title = $deleteSnapshot ? 'Delete snapshot (mirror)' : 'Delete mirror';
            }
        }

        // If task is running, override icon
        if ($task['Status'] === 'running') {
            $icon = 'loading.svg';
        }

        return [
            'title' => $title,
            'icon' => $icon
        ];
    }
}
