<?php
use Controllers\User\Permission\Repo as RepoPermission;

// If the user does not have permission to edit repository groups, prevent access to this panel
if (!RepoPermission::allowedAction('edit-groups')) {
    throw new Exception('You are not allowed to access this panel');
}

$myrepo = new \Controllers\Repo\Repo();
$mygroup = new \Controllers\Group\Repo();

/**
 *  Get repos groups list
 */
$repoGroupsList = $mygroup->listAll();

/**
 *  Mirrors can be members of groups too, as an array mirror Id => group Id
 */
$mirrorController = new \Controllers\Mirror\Mirror();
$mirrorsList = $mirrorController->get();
$mirrorsGroupsIds = $mirrorController->getGroupsIds();
unset($mirrorController);

/**
 *  Icons library, common to repositories and hosts groups, and the groups using each icon
 */
$groupIconController = new \Controllers\Group\Icon();
$groupIcons = $groupIconController->list();
$groupIconsUsage = $groupIconController->usage();
unset($groupIconController);
