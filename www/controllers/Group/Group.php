<?php

namespace Controllers\Group;

use Exception;
use Controllers\Repo\Repo;
use Controllers\Host\Host;
use Controllers\Utils\Validate;
use Controllers\History\Save as History;
use Controllers\History\Details;
use Controllers\User\Permission\Repo as RepoPermission;
use Controllers\User\Permission\Host as HostPermission;

class Group
{
    private $type;
    private $model;

    public function __construct(string $type)
    {
        $this->type = $type;
        $this->model = new \Models\Group\Group($type);
    }

    /**
     *  Return false if group does not exist
     */
    public function getIdByName(string $name): int
    {
        // Check if group exists
        if (!$this->exists($name)) {
            throw new Exception('Group $name does not exist');
        }

        return $this->model->getIdByName($name);
    }

    /**
     *  Return the group's name from its ID
     */
    public function getNameById(int $id): string
    {
        // Check if group exists
        if (!$this->existsId($id)) {
            throw new Exception('Group Id $id does not exist');
        }

        return $this->model->getNameById($id);
    }

    /**
     *  Return true if the group's ID exists in the database
     */
    public function existsId(int $groupId): bool
    {
        return $this->model->existsId($groupId);
    }

    /**
     *  Check if the group exists in the database by its name
     */
    public function exists(string $name): bool
    {
        return $this->model->exists($name);
    }

    /**
     *  Return true if the user is allowed to create, edit or delete groups of the specified type ('repo' or 'host')
     */
    public static function allowedToEdit(string $type): bool
    {
        if ($type == 'repo') {
            return RepoPermission::allowedAction('edit-groups');
        }

        if ($type == 'host') {
            return HostPermission::allowedAction('edit-groups');
        }

        return false;
    }

    /**
     *  Throw an exception if the user is not allowed to create, edit or delete groups of this type
     */
    private function checkEditPermission(): void
    {
        if (!self::allowedToEdit($this->type)) {
            throw new Exception('You are not allowed to perform this action');
        }
    }

    /**
     *  Create a new group
     */
    public function new(string $name): void
    {
        $this->checkEditPermission();

        $name = Validate::string($name);

        // Check that the group name does not contain invalid characters
        if (!Validate::alphaNumericHyphen($name, ['.', ' ', '(', ')', '+'])) {
            throw new Exception('Group ' . $name . ' contains invalid characters');
        }

        // Group name cannot be 'Default'
        if (strtolower($name) === 'default') {
            throw new Exception('Default is a reserved group name');
        }

        // Check if group name already exists
        if ($this->exists($name) === true) {
            throw new Exception('Group name ' . $name . ' already exists');
        }

        // Add the new group to the database
        $this->model->add($name);

        if ($this->type == 'repo') {
            History::set('Create <span class="label-white">' . $name . '</span> repository group', category: 'group');
        }

        if ($this->type == 'host') {
            History::set('Create <span class="label-white">' . $name . '</span> host group', category: 'group');
        }
    }

    /**
     *  Edit a group
     *  $icon: icon of the group from the icons library, empty for the default icon, null to keep the current icon
     */
    public function edit(int $id, string $name, array $data, mixed $icon = null): void
    {
        $this->checkEditPermission();

        // Check if group exists
        if (!$this->existsId($id)) {
            throw new Exception('Group does not exist');
        }

        // Check if group name is valid
        if (!Validate::alphaNumericHyphen($name, ['.', ' '])) {
            throw new Exception('Group name ' . $name . ' contains invalid characters');
        }

        // Check that the icon exists in the icons library
        if ($icon !== null and $icon !== '' and !Icon::exists($icon)) {
            throw new Exception('Icon does not exist, it may have been deleted');
        }

        // Current name, members and icon, for history
        $before = ['name' => $this->getNameById($id), 'members' => $this->membersLabels($id), 'icon' => $this->iconLabel($this->model->getIconById($id))];

        // Edit group name
        $this->updateName($id, $name);

        // Edit group icon
        if ($icon !== null) {
            $this->model->updateIcon($id, $icon === '' ? null : $icon);
        }

        // If group type is 'repo', members can be repositories (Id) or mirrors ('mirror-<Id>')
        if ($this->type == 'repo') {
            $reposId = [];
            $mirrorsId = [];

            foreach ($data as $memberId) {
                if (str_starts_with($memberId, 'mirror-')) {
                    $mirrorsId[] = substr($memberId, strlen('mirror-'));
                    continue;
                }

                $reposId[] = $memberId;
            }

            $repoController = new Repo();
            $repoController->addReposIdToGroup($id, $reposId);

            $mirrorController = new \Controllers\Mirror\Mirror();
            $mirrorController->setGroupMembers($id, $mirrorsId);
        }

        // If group type is 'host'
        if ($this->type == 'host') {
            $hostController = new Host();
            $hostController->addHostsIdToGroup($id, $data);
        }

        // Add history, with the changes of name, members and icon
        $changes = Details::diff($before, ['name' => $name, 'members' => $this->membersLabels($id), 'icon' => $this->iconLabel($this->model->getIconById($id))], [
            'name'    => 'Name',
            'members' => $this->type == 'repo' ? 'Repositories' : 'Hosts',
            'icon'    => 'Icon'
        ]);

        if ($this->type == 'repo') {
            History::set('Repository group <span class="label-white">' . $name . '</span> edited', category: 'group', changes: $changes);
        }

        if ($this->type == 'host') {
            History::set('Host group <span class="label-white">' . $name . '</span> edited', category: 'group', changes: $changes);
        }

        unset($repoController, $hostController, $mirrorController);
    }

    /**
     *  Return the label of the icon of a group, for history
     */
    private function iconLabel(?string $icon): string
    {
        if (empty($icon)) {
            return 'Default';
        }

        return 'Custom icon #' . substr($icon, 0, 8);
    }

    /**
     *  Return the labels of the members of a group (repositories and mirrors, or hosts), for history
     */
    private function membersLabels(int $id): array
    {
        $labels = [];

        if ($this->type == 'host') {
            foreach ($this->getHostsMembers($id) as $host) {
                $labels[] = $host['Hostname'];
            }

            return $labels;
        }

        foreach ($this->getReposMembers($id) as $repo) {
            if ($repo['Package_type'] == 'deb') {
                $labels[] = $repo['Name'] . ' ❯ ' . $repo['Dist'] . ' ❯ ' . $repo['Section'];
            } else {
                $labels[] = $repo['Name'] . ' ❯ ' . $repo['Releasever'];
            }
        }

        $mirrorController = new \Controllers\Mirror\Mirror();

        foreach ($mirrorController->getGroupsIds() as $mirrorId => $groupId) {
            if ($groupId != $id) {
                continue;
            }

            $mirror = $mirrorController->getById((int) $mirrorId);

            if (!empty($mirror)) {
                $labels[] = 'mirror ' . \Controllers\Mirror\Mirror::getLabel($mirror['Name'], $mirror['Releasever'] ?? '');
            }
        }

        return $labels;
    }

    /**
     *  Delete one or more groups
     */
    public function delete(array $groups): void
    {
        $this->checkEditPermission();

        foreach ($groups as $id) {
            // Check if group exists
            if (!$this->existsId($id)) {
                throw new Exception('Group with id #' . $id . ' does not exist');
            }

            // Retrieve group name, for history
            $name = $this->getNameById($id);

            // Delete group in database
            $this->model->delete($id);

            // Mirrors members of the group go back to the 'Default' group, and the order of its repositories is deleted
            if ($this->type == 'repo') {
                (new \Controllers\Mirror\Mirror())->removeGroupMembers($id);
                $this->model->deleteReposOrder($id);
            }

            if ($this->type == 'repo') {
                History::set('Delete repository group <span class="label-white">' . $name . '</span>', category: 'group');
            }

            if ($this->type == 'host') {
                History::set('Delete host group <span class="label-white">' . $name . '</span>', category: 'group');
            }
        }
    }

    /**
     *  Return information for all groups in the database
     *  Except the default group
     */
    public function listAll($withDefault = false): array
    {
        $groups = $this->model->listAll();

        // Add default group 'Default' to the end of the list
        if ($withDefault === true) {
            $groups[] = [
                'Id' => 0,
                'Name' => 'Default'
            ];
        }

        return $groups;
    }

    /**
     *  Remove repositories that no longer exist from groups
     */
    public function cleanRepos(): void
    {
        $this->model->cleanRepos();
    }

    /**
     *  Update group name in database
     */
    private function updateName(int $id, string $name): void
    {
        $this->model->updateName($id, $name);
    }

    /**
     *  Return the list of repos in a group
     */
    public function getReposMembers(int $id): array
    {
        return $this->model->getReposMembers($id);
    }

    /**
     *  Return the list of group Ids the specified repo is member of
     */
    public function getRepoGroupsIds(int $repoId): array
    {
        return $this->model->getRepoGroupsIds($repoId);
    }

    /**
     *  Return the group Ids of all the repos member of a group, as an array repo Id => list of group Ids
     */
    public function getReposGroupsIds(): array
    {
        return $this->model->getReposGroupsIds();
    }

    /**
     *  Return the list of repos not in any group
     */
    public function getReposNotMembers(): array
    {
        return $this->model->getReposNotMembers();
    }

    /**
     *  Return the repositories and mirrors member of a group, by the key of their card on the repositories list:
     *  repository Id, or mirror Id prefixed with 'mirror-'
     *  Group Id 0 is the 'Default' group: the repositories and mirrors member of no group
     */
    private function getReposMembersKeys(int $id): array
    {
        $keys = [];
        $mirrorController = new \Controllers\Mirror\Mirror();
        $mirrorsGroupsIds = $mirrorController->getGroupsIds();

        foreach ($id == 0 ? $this->getReposNotMembers() : $this->getReposMembers($id) as $repo) {
            $keys[] = (string) $repo['repoId'];
        }

        foreach ($mirrorController->get() as $mirror) {
            if (($mirrorsGroupsIds[$mirror['Id']] ?? 0) == $id) {
                $keys[] = 'mirror-' . $mirror['Id'];
            }
        }

        return $keys;
    }

    /**
     *  Return the order of the repositories of each group, as an array group Id => list of keys (see getReposMembersKeys())
     *  The order is common to all users, the repositories that have not been placed yet are printed last
     */
    public function getReposOrder(): array
    {
        $reposOrder = [];

        foreach ($this->model->getReposOrder() as $id => $order) {
            $order = json_decode($order, true);

            // An invalid order is ignored, the group is printed in the default order
            if (is_array($order)) {
                $reposOrder[$id] = array_values(array_unique(array_filter($order, 'is_string')));
            }
        }

        return $reposOrder;
    }

    /**
     *  Set the order of the repositories of a group, moved by drag and drop on the repositories list
     *  $order holds the keys of the cards in their new order (see getReposMembersKeys())
     */
    public function setReposOrder(int $id, array $order): void
    {
        // The user must view the whole group, otherwise they would move repositories they do not see
        if (!RepoPermission::allowedAction('reorder') or !RepoPermission::allowedToViewGroup($id)) {
            throw new Exception('You are not allowed to perform this action');
        }

        // Group Id 0 is the 'Default' group, which is not stored in database
        if ($id != 0 and !$this->existsId($id)) {
            throw new Exception('Group does not exist');
        }

        foreach ($order as $key) {
            if (!is_string($key) or !preg_match('/^(mirror-)?[0-9]+$/', $key)) {
                throw new Exception('Invalid repository Id');
            }
        }

        // Ignore the repositories that are no longer member of the group (removed meanwhile), the ones added meanwhile are printed last
        $reposOrder = array_values(array_intersect(array_unique($order), $this->getReposMembersKeys($id)));

        if (empty($reposOrder) or $reposOrder === ($this->getReposOrder()[$id] ?? [])) {
            return;
        }

        $this->model->setReposOrder($id, json_encode($reposOrder, JSON_THROW_ON_ERROR));

        History::set('Repository group <span class="label-white">' . ($id == 0 ? 'Default' : $this->getNameById($id)) . '</span> reordered', category: 'group');

        // Print the new order to all users
        (new \Controllers\Layout\ContainerReload())->reload('repos/list');
    }

    /**
     *  Return the list of hosts in a group
     */
    public function getHostsMembers(int $id): array
    {
        return $this->model->getHostsMembers($id);
    }

    /**
     *  Return the list of hosts not in any group
     */
    public function getHostsNotMembers(): array
    {
        return $this->model->getHostsNotMembers();
    }
}
