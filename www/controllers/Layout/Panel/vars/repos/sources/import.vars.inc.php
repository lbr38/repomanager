<?php
$listsController = new \Controllers\Repo\Source\Lists();

// Predefined lists (github) and custom lists (made by the user), invalid custom lists included with their errors
$predefinedLists = $listsController->getPredefined();
$customLists = $listsController->getCustom();

// Custom lists that can be imported
$importableCustomLists = array_filter($customLists, function ($list) {
    return empty($list['errors']);
});

// Accent of the custom lists, by package type (same as the source repositories list)
$listAccents = ['deb' => 'red', 'rpm' => 'blue', 'arch' => 'cyan', 'alpine' => 'violet', 'openbsd' => 'yellow', 'freebsd' => 'orange'];

unset($listsController);
