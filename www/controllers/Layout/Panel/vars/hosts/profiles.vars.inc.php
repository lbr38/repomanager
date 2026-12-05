<?php
// Same permission as the button displaying this panel (see hosts/list container)
if (!\Controllers\User\Permission\Host::allowedAction('edit-profiles')) {
    throw new Exception('You are not allowed to access this panel');
}

$myprofile = new \Controllers\Profile();
$myrepoListing = new \Controllers\Repo\Listing();
$hostListingController = new \Controllers\Host\Listing();

// Get all profiles names
$profiles = $myprofile->list();

// Selectables packages in the list of packages to exclude
$listPackages = $myprofile->getPackages();

// Get all services names
$services = $myprofile->getServices();

// Retrieve all active repos names
$reposList = $myrepoListing->listNameOnly(true);

unset($myrepoListing);
