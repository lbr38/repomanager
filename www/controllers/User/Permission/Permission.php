<?php

namespace Controllers\User\Permission;

use Exception;
use JsonException;

class Permission extends \Controllers\User\User
{
    private $permissionModel;
    private $defaultPermissions = [
        'repositories' => [
            'allowed-actions' => [],
            'view' => [
                // 'all',
                'groups' => [],
                'repos' => [],
                'mirrors' => []
            ],
        ],
        'mirrors' => [
            'allowed-actions' => [],
        ],
        'tasks' => [
            'allowed-actions' => [],
        ],
        'hosts' => [
            'allowed-actions' => [],
        ],
    ];

    public function __construct()
    {
        parent::__construct();
        $this->permissionModel = new \Models\User\Permission();
    }

    /**
     *  Get user permissions
     */
    public function get(int $id) : array
    {
        $permissions = $this->permissionModel->get($id);

        /**
         *  If permissions are empty, create default permissions and return them
         */
        if (empty($permissions)) {
            try {
                $this->permissionModel->set($id, json_encode($this->defaultPermissions, JSON_THROW_ON_ERROR));
            } catch (JsonException $e) {
                throw new Exception('Error setting default permissions: ' . $e->getMessage());
            }

            return $this->defaultPermissions;
        }

        /**
         *  Decode permissions (JSON) and return them
         */
        try {
            $permissions = json_decode($permissions, true, 512, JSON_THROW_ON_ERROR);
        } catch (Exception $e) {
            throw new Exception('error decoding permissions: ' . $e->getMessage());
        }

        /**
         *  Merge with default permissions if some keys are missing
         */
        $permissions = array_merge_recursive($this->defaultPermissions, $permissions);

        return $permissions;
    }

    /**
     *  Get default permissions definition
     */
    public function getDefault() : array
    {
        return $this->defaultPermissions;
    }

    /**
     *  Set user permissions
     */
    public function set(int $id, array $reposView, array $reposActions, array $mirrorsActions, array $tasksActions, array $hostsActions) : void
    {
        if (!IS_ADMIN) {
            throw new Exception('You are not allowed to execute this action.');
        }

        $permissions = $this->defaultPermissions;

        /**
         *  Check if user exists
         */
        if (!$this->existsId($id)) {
            throw new Exception('User does not exist.');
        }

        /**
         *  Check that user is not an administrator
         */
        $role = $this->getRoleById($id);

        if ($role == '1' || $role == '2') {
            throw new Exception('You are not allowed to set permissions for an administrator or super-administrator.');
        }

        /**
         *  Set permissions for repositories view
         */
        foreach (array_filter($reposView) as $repoOrGroup) {
            /**
             *  If 'all' is selected, then set view permission to 'all' and ignore other entries
             */
            if (in_array('all', $reposView)) {
                $permissions['repositories']['view'][] = 'all';
                break;
            }

            /**
             *  If entry starts with 'group-', then it's a group
             */
            if (strpos($repoOrGroup, 'group-') === 0) {
                // Get group ID
                $groupId = str_replace('group-', '', $repoOrGroup);

                // Check that group ID is valid
                if (!is_numeric($groupId)) {
                    throw new Exception('Invalid group Id: ' . $groupId);
                }

                // Add group Id key to permissions
                $permissions['repositories']['view']['groups'][] = $groupId;
            }

            /**
             *  If entry starts with 'repo-', then it's an individual repository
             */
            if (strpos($repoOrGroup, 'repo-') === 0) {
                // Get repository Id
                $repoId = str_replace('repo-', '', $repoOrGroup);

                // Check that repository Id is valid
                if (!is_numeric($repoId)) {
                    throw new Exception('Invalid repository Id: ' . $repoId);
                }

                // Add repository Id key to permissions
                $permissions['repositories']['view']['repos'][] = $repoId;
            }

            /**
             *  If entry starts with 'mirror-', then it's an individual mirror
             */
            if (strpos($repoOrGroup, 'mirror-') === 0) {
                $mirrorId = str_replace('mirror-', '', $repoOrGroup);

                if (!is_numeric($mirrorId)) {
                    throw new Exception('Invalid mirror Id: ' . $mirrorId);
                }

                $permissions['repositories']['view']['mirrors'][] = $mirrorId;
            }
        }

        /**
         *  Set permissions for repositories actions
         */
        if (!empty($reposActions)) {
            foreach (array_filter($reposActions) as $action) {
                // Check that action is valid
                if (!in_array($action, ['create', 'update', 'duplicate', 'rebuild', 'rename', 'edit', 'delete', 'env', 'removeEnv', 'browse', 'edit-source', 'edit-groups', 'reorder', 'upload-package', 'delete-package', 'view-stats'])) {
                    throw new Exception('Invalid action: ' . $action);
                }

                // Add action to allowed actions
                $permissions['repositories']['allowed-actions'][] = $action;
            }
        }

        /**
         *  Set permissions for mirrors actions
         */
        if (!empty($mirrorsActions)) {
            foreach (array_filter($mirrorsActions) as $action) {
                // Check that action is valid
                if (!in_array($action, ['create', 'update', 'edit', 'delete', 'env', 'removeEnv'])) {
                    throw new Exception('Invalid action: ' . $action);
                }

                // Add action to allowed actions
                $permissions['mirrors']['allowed-actions'][] = $action;
            }
        }

        /**
         *  Set permissions for tasks actions
         */
        if (!empty($tasksActions)) {
            foreach (array_filter($tasksActions) as $action) {
                // Check that action is valid
                if (!in_array($action, ['relaunch', 'delete', 'enable', 'disable', 'stop'])) {
                    throw new Exception('Invalid action: ' . $action);
                }

                // Add action to allowed actions
                $permissions['tasks']['allowed-actions'][] = $action;
            }
        }

        /**
         *  Set permissions for hosts actions
         */
        if (!empty($hostsActions)) {
            foreach (array_filter($hostsActions) as $action) {
                // Check that action is valid
                if (!in_array($action, ['register', 'request-general-infos', 'request-packages-infos', 'update-packages', 'reset', 'delete', 'edit', 'edit-profiles', 'edit-groups', 'edit-settings'])) {
                    throw new Exception('Invalid action: ' . $action);
                }

                // Add action to allowed actions
                $permissions['hosts']['allowed-actions'][] = $action;
            }
        }

        /**
         *  Encode permissions to JSON
         */
        try {
            $permissions = json_encode($permissions, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Error encoding permissions: ' . $e->getMessage());
        }

        // Permissions before the change, for history
        $before = $this->get($id);

        /**
         *  Set permissions in database
         */
        $this->permissionModel->set($id, $permissions);

        $changes = \Controllers\History\Details::diff($this->historyPermissions($before), $this->historyPermissions(json_decode($permissions, true)), [
            'view'    => 'Visible repositories',
            'repos'   => 'Repositories actions',
            'mirrors' => 'Mirrors actions',
            'tasks'   => 'Tasks actions',
            'hosts'   => 'Hosts actions'
        ]);

        if (!empty($changes)) {
            \Controllers\History\Save::set('Edited permissions of user <span class="label-white">' . $this->getUsernameById($id) . '</span>', category: 'user', changes: $changes);
        }
    }

    /**
     *  Return user permissions as they are displayed in the history: visible repositories (by name) and allowed actions
     */
    private function historyPermissions(array $permissions): array
    {
        $view = [];
        $viewPermissions = $permissions['repositories']['view'] ?? [];

        if (in_array('all', $viewPermissions, true)) {
            $view[] = 'All repositories';
        } else {
            foreach (array_unique($viewPermissions['groups'] ?? []) as $groupId) {
                try {
                    $view[] = 'group ' . (new \Controllers\Group\Repo())->getNameById((int) $groupId);
                } catch (Exception $e) {
                    $view[] = 'group #' . $groupId;
                }
            }

            foreach (array_unique($viewPermissions['repos'] ?? []) as $repoId) {
                $repoController = new \Controllers\Repo\Repo();

                if (!$repoController->existsId((string) $repoId)) {
                    $view[] = 'repository #' . $repoId;
                    continue;
                }

                $repoController->getAllById((int) $repoId);
                $view[] = $repoController->getLabel();
            }

            foreach (array_unique($viewPermissions['mirrors'] ?? []) as $mirrorId) {
                $mirror = (new \Controllers\Mirror\Mirror())->getById((int) $mirrorId);
                $view[] = !empty($mirror) ? 'mirror ' . \Controllers\Mirror\Mirror::getLabel($mirror['Name'], $mirror['Releasever'] ?? '') : 'mirror #' . $mirrorId;
            }
        }

        return [
            'view'    => $view,
            'repos'   => array_values(array_unique($permissions['repositories']['allowed-actions'] ?? [])),
            'mirrors' => array_values(array_unique($permissions['mirrors']['allowed-actions'] ?? [])),
            'tasks'   => array_values(array_unique($permissions['tasks']['allowed-actions'] ?? [])),
            'hosts'   => array_values(array_unique($permissions['hosts']['allowed-actions'] ?? []))
        ];
    }

    /**
     *  Delete user permissions
     */
    public function delete(int $id) : void
    {
        $this->permissionModel->delete($id);
    }
}
