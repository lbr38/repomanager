<?php

namespace Controllers\User\Permission;

class Task
{
    /**
     *  Check if the user has any permission on tasks
     */
    public static function allowed(): bool
    {
        // Admins are allowed to do everything
        if (IS_ADMIN) {
            return true;
        }

        if (isset(USER_PERMISSIONS['tasks']['allowed-actions']) && !empty(USER_PERMISSIONS['tasks']['allowed-actions'])) {
            return true;
        }

        return false;
    }

    /**
     *  Check if the user is allowed to view the repositories and mirrors targeted by a task, from its parameters
     *  A task the user is not allowed to view is listed without its details, its log is not available and no action can be performed on it
     *  When none of the targets of the task exists anymore, the permission cannot be checked: only the user who launched the task can view it
     *  @param array|null $params The task parameters, null if they could not be decoded
     *  @param string|null $launchedBy The user who launched the task, null if unknown (tasks launched before version 6.2.0)
     */
    public static function allowedToView(array|null $params, string|null $launchedBy = null): bool
    {
        // Admins are allowed to view everything, as the users allowed to view all repositories
        if (IS_ADMIN or in_array('all', USER_PERMISSIONS['repositories']['view'] ?? [])) {
            return true;
        }

        // The targets of the task are unknown
        if ($params === null) {
            return false;
        }

        return self::allowedToViewTargets($params) ?? self::launchedByUser($launchedBy);
    }

    /**
     *  Check if the user is allowed to view all the repositories and mirrors targeted by a task that still exist
     *  Ids that do not exist anymore are ignored (e.g. a snapshot deleted by the task, its repository still exists)
     *  Returns null if none of the targets exists anymore
     */
    private static function allowedToViewTargets(array $params): bool|null
    {
        // Set to true once a target that still exists has been checked
        $allowed = null;

        try {
            // Kept between the calls: each new controller opens a connection to the database, and a search can check thousands of tasks
            static $groupController = new \Controllers\Group\Repo();
            static $mirrorController = new \Controllers\Mirror\Mirror();
            static $repoController = new \Controllers\Repo\Repo();
            static $snapshotController = new \Controllers\Repo\Snapshot\Snapshot();
            static $envController = new \Controllers\Repo\Environment();

            // A task grouping sub-tasks: all the targets of its sub-tasks that still exist must be visible
            if (isset($params['tasks'])) {
                if (!is_array($params['tasks'])) {
                    return false;
                }

                foreach ($params['tasks'] as $subTaskParams) {
                    $subTaskAllowed = is_array($subTaskParams) ? self::allowedToViewTargets($subTaskParams) : false;

                    if ($subTaskAllowed === false) {
                        return false;
                    }

                    $allowed = $subTaskAllowed ?? $allowed;
                }
            }

            // A task targeting a dynamic set of repositories
            if (!empty($params['target'])) {
                if (!is_array($params['target']) or !\Controllers\Task\Target::allowedToView($params['target'])) {
                    return false;
                }

                $allowed = true;
            }

            /**
             *  A task creating a repository or a mirror: the group it is created in must be visible
             *  Group Id 0 is the fictitious 'Default' group, holding the repositories and mirrors that do not belong to any group
             *  A mirror task stores the group Id, a repository task stores the group name (a group that does not exist anymore throws an exception)
             *  A task grouping sub-tasks has no group of its own
             */
            if (($params['action'] ?? '') == 'create' and empty($params['tasks'])) {
                $groupId = 0;

                if (!empty($params['group'])) {
                    $groupId = ($params['domain'] ?? '') == 'mirror' ? (int) $params['group'] : $groupController->getIdByName($params['group']);
                }

                if (!in_array($groupId, USER_PERMISSIONS['repositories']['view']['groups'] ?? [])) {
                    return false;
                }

                $allowed = true;
            }

            // A mirror task
            if (!empty($params['mirror-id'])) {
                $mirror = $mirrorController->getById((int) $params['mirror-id']);

                if (!empty($mirror)) {
                    if (!Repo::allowedToViewMirror((int) $mirror['Id'])) {
                        return false;
                    }

                    $allowed = true;
                }
            }

            // A repository task: each Id is resolved to its repository, as when the task is executed
            if (!empty($params['repo-id']) and $repoController->existsId((string) $params['repo-id'])) {
                if (!Repo::allowedToView((int) $params['repo-id'])) {
                    return false;
                }

                $allowed = true;
            }

            foreach (['snap-id', 'source-snap-id'] as $param) {
                if (!empty($params[$param])) {
                    $snapshot = $snapshotController->getById((int) $params[$param]);

                    if (!empty($snapshot)) {
                        if (!Repo::allowedToView((int) $snapshot['Id_repo'])) {
                            return false;
                        }

                        $allowed = true;
                    }
                }
            }

            if (!empty($params['env-id']) and $envController->exists((int) $params['env-id'])) {
                $envRepoController = new \Controllers\Repo\Repo();
                $envRepoController->getAllById(null, null, $params['env-id']);

                if (!Repo::allowedToView($envRepoController->getRepoId())) {
                    return false;
                }

                $allowed = true;
            }
        } catch (\Throwable $e) {
            // The targets of the task could not be retrieved
            return false;
        }

        return $allowed;
    }

    /**
     *  Check if the user is allowed to get a task from the API
     *  Users can always get the tasks they launched, to follow them until they end
     *  The other tasks require the same permissions as the tasks page: a permission on tasks, and being allowed to view the targets of the task
     *  @param array $task The task, as stored in database
     */
    public static function allowedToRead(array $task): bool
    {
        // Admins are allowed to view everything
        if (IS_ADMIN) {
            return true;
        }

        if (self::launchedByUser($task['Launched_by'] ?? null)) {
            return true;
        }

        if (!self::allowed()) {
            return false;
        }

        $params = json_decode($task['Raw_params'] ?? '', true);

        return self::allowedToView(is_array($params) ? $params : null);
    }

    /**
     *  Remove from the parameters of a task the sub-tasks the user is not allowed to view (e.g. on a deleted repository), before returning it by the API
     *  @param array $task The task, as stored in database, that the user is allowed to get (see allowedToRead())
     */
    public static function withoutHiddenSubTasks(array $task): array
    {
        $params = json_decode($task['Raw_params'] ?? '', true);

        // Nothing to hide to the admins and to the user who launched the task (see allowedToRead())
        if (IS_ADMIN or !is_array($params['tasks'] ?? null) or self::launchedByUser($task['Launched_by'] ?? null)) {
            return $task;
        }

        $subTasks = array_filter($params['tasks'], fn (mixed $subTaskParams): bool => self::allowedToView(is_array($subTaskParams) ? $subTaskParams : null));

        if (count($subTasks) < count($params['tasks'])) {
            $params['tasks'] = array_values($subTasks);
            $task['Raw_params'] = json_encode($params);
        }

        return $task;
    }

    /**
     *  Check if a task has been launched by the user
     *  @param string|null $launchedBy The user who launched the task, null if unknown
     */
    private static function launchedByUser(string|null $launchedBy): bool
    {
        static $userController = new \Controllers\User\User();

        return !empty($launchedBy) and $launchedBy === $userController->getCurrentUsername();
    }

    /**
     *  Check if the user is allowed to perform a specific action on tasks
     */
    public static function allowedAction(string $action): bool
    {
        // Admins are allowed to do everything
        if (IS_ADMIN) {
            return true;
        }

        if (isset(USER_PERMISSIONS['tasks']['allowed-actions']) && in_array($action, USER_PERMISSIONS['tasks']['allowed-actions'])) {
            return true;
        }

        return false;
    }
}
