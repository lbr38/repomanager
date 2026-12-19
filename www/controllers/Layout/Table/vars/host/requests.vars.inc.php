<?php
$hostRequestController = new \Controllers\Host\Request();
$reloadableTableOffset = 0;

$id = __ACTUAL_URI__[2];

/**
 *  Retrieve offset from cookie if exists
 */
if (!empty($_COOKIE['tables/host/requests/offset']) and is_numeric($_COOKIE['tables/host/requests/offset'])) {
    $reloadableTableOffset = $_COOKIE['tables/host/requests/offset'];
}

/**
 *  Get list of requests sent to the host, with offset
 */
$reloadableTableContent = $hostRequestController->getByHostId($id, $reloadableTableOffset);

/**
 *  Count all requests sent to the host, for the pagination
 */
$reloadableTableTotalItems = $hostRequestController->countByHostId($id);

/**
 *  Count total pages for the pagination
 */
$reloadableTableTotalPages = ceil($reloadableTableTotalItems / 10);

/**
 *  Calculate current page number
 */
$reloadableTableCurrentPage = ceil($reloadableTableOffset / 10) + 1;
