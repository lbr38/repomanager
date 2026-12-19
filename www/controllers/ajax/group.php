<?php
if (empty($_POST['type'])) {
    response(HTTP_BAD_REQUEST, 'Group type is required');
}

if (!in_array($_POST['type'], ['host', 'repo'])) {
    response(HTTP_BAD_REQUEST, 'Invalid group type');
}

if ($_POST['type'] == 'repo') {
    $groupController = new \Controllers\Group\Repo();
}

if ($_POST['type'] == 'host') {
    $groupController = new \Controllers\Group\Host();
}

/**
 *  Create a new group
 */
if ($action == 'new' and !empty($_POST['name'])) {
    try {
        $groupController->new($_POST['name']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Group ' . $_POST['name'] . ' has been created');
}

/**
 *  Delete a group
 */
if ($action == 'delete' and !empty($_POST['id'])) {
    try {
        $groupController->delete($_POST['id']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Group' . (count($_POST['id']) > 1 ? 's' : '') . ' deleted');
}

/**
 *  Edit group
 */
if ($action == 'edit' and !empty($_POST['id']) and !empty($_POST['name'])) {
    $data = [];

    /**
     *  If no data (repo or host) have been specified then it means that the user wants to clean the group, so set $data as an empty array
     */
    if (!empty($_POST['data'])) {
        $data = $_POST['data'];
    }

    try {
        $groupController->edit($_POST['id'], $_POST['name'], $data, $_POST['icon'] ?? null);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Group ' . $_POST['name'] . ' has been edited');
}

/**
 *  Add an image to the groups icons library (common to repositories and hosts groups)
 */
if ($action == 'upload-icon' and !empty($_FILES['icon'])) {
    try {
        $icon = (new \Controllers\Group\Icon())->upload($_FILES['icon'], $_POST['type']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, $icon);
}

/**
 *  Delete an icon from the groups icons library, the groups using it get the default icon back
 */
if ($action == 'delete-icon' and !empty($_POST['icon'])) {
    try {
        (new \Controllers\Group\Icon())->delete($_POST['icon'], $_POST['type']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Icon deleted');
}

/**
 *  Reorder the repositories of a group (drag and drop on the repositories list), the 'Default' group Id is 0
 */
if ($action == 'reorder' and $_POST['type'] == 'repo' and isset($_POST['id']) and !empty($_POST['order'])) {
    if (!is_string($_POST['id']) or !ctype_digit($_POST['id']) or !is_array($_POST['order'])) {
        response(HTTP_BAD_REQUEST, 'Invalid parameters');
    }

    try {
        $groupController->setReposOrder((int) $_POST['id'], $_POST['order']);
    } catch (Exception $e) {
        response(HTTP_BAD_REQUEST, $e->getMessage());
    }

    response(HTTP_OK, 'Repositories order has been saved');
}

response(HTTP_BAD_REQUEST, 'Invalid action');
