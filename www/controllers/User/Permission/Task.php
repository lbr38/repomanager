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
     *  Ids that do not exist anymore (e.g. a snapshot deleted by the task) target nothing and are ignored
     *  @param array|null $params The task parameters, null if they could not be decoded
     */
    public static function allowedToView(array|null $params): bool
    {
        // Admins are allowed to view everything, as the users allowed to view all repositories
        if (IS_ADMIN or in_array('all', USER_PERMISSIONS['repositories']['view'] ?? [])) {
            return true;
        }

        // The targets of the task are unknown
        if ($params === null) {
            return false;
        }

        try {
            // A task grouping sub-tasks: all its sub-tasks must be visible
            if (isset($params['tasks'])) {
                if (!is_array($params['tasks'])) {
                    return false;
                }

                foreach ($params['tasks'] as $subTaskParams) {
                    if (!is_array($subTaskParams) or !self::allowedToView($subTaskParams)) {
                        return false;
                    }
                }
            }

            // A task targeting a dynamic set of repositories
            if (!empty($params['target']) and (!is_array($params['target']) or !\Controllers\Task\Target::allowedToView($params['target']))) {
                return false;
            }

            /**
             *  A task creating a repository or a mirror: the group it is created in must be visible
             *  Group Id 0 is the fictitious 'Default' group, holding the repositories and mirrors that do not belong to any group
             *  A mirror task stores the group Id, a repository task stores the group name (a group that does not exist anymore throws an exception)
             */
            if (($params['action'] ?? '') == 'create') {
                $groupId = 0;

                if (!empty($params['group'])) {
                    $groupId = ($params['domain'] ?? '') == 'mirror' ? (int) $params['group'] : (new \Controllers\Group\Repo())->getIdByName($params['group']);
                }

                if (!in_array($groupId, USER_PERMISSIONS['repositories']['view']['groups'] ?? [])) {
                    return false;
                }
            }

            // A mirror task
            if (!empty($params['mirror-id'])) {
                $mirror = (new \Controllers\Mirror\Mirror())->getById((int) $params['mirror-id']);

                if (!empty($mirror) and !Repo::allowedToViewMirror((int) $mirror['Id'])) {
                    return false;
                }
            }

            // A repository task: each Id is resolved to its repository, as when the task is executed
            if (!empty($params['repo-id']) and (new \Controllers\Repo\Repo())->existsId((string) $params['repo-id']) and !Repo::allowedToView((int) $params['repo-id'])) {
                return false;
            }

            foreach (['snap-id', 'source-snap-id'] as $param) {
                if (!empty($params[$param])) {
                    $snapshot = (new \Controllers\Repo\Snapshot\Snapshot())->getById((int) $params[$param]);

                    if (!empty($snapshot) and !Repo::allowedToView((int) $snapshot['Id_repo'])) {
                        return false;
                    }
                }
            }

            if (!empty($params['env-id']) and (new \Controllers\Repo\Environment())->exists((int) $params['env-id'])) {
                $repoController = new \Controllers\Repo\Repo();
                $repoController->getAllById(null, null, $params['env-id']);

                if (!Repo::allowedToView($repoController->getRepoId())) {
                    return false;
                }
            }
        } catch (\Throwable $e) {
            // The targets of the task could not be retrieved
            return false;
        }

        return true;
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

        if (!empty($task['Launched_by']) and $task['Launched_by'] === (new \Controllers\User\User())->getCurrentUsername()) {
            return true;
        }

        if (!self::allowed()) {
            return false;
        }

        $params = json_decode($task['Raw_params'] ?? '', true);

        return self::allowedToView(is_array($params) ? $params : null);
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
