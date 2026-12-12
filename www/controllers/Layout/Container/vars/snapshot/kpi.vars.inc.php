<?php
use \Controllers\Filesystem\Directory;
use \Controllers\Filesystem\File;
use \Controllers\Utils\Convert;
use \Controllers\User\Permission\Repo as RepoPermission;

/**
 *  Return the previous (older) and next (more recent) snapshots of the specified snapshot, as [previous, next]
 *  Each one is null or an array with the snapshot page URL and its formatted date
 */
$getAdjacentSnapshots = function (array $snapshots, int $snapId, string $baseUrl): array {
    usort($snapshots, fn ($a, $b) => strcmp($a['Date'] . ' ' . $a['Time'], $b['Date'] . ' ' . $b['Time']));

    $index = array_search($snapId, array_map('intval', array_column($snapshots, 'Id')), true);

    if ($index === false) {
        return [null, null];
    }

    $adjacent = [];

    foreach ([$index - 1, $index + 1] as $i) {
        if (!isset($snapshots[$i])) {
            $adjacent[] = null;
            continue;
        }

        $adjacent[] = [
            'url'  => $baseUrl . $snapshots[$i]['Id'],
            'date' => \Controllers\Repo\Snapshot\Snapshot::getLabel($snapshots[$i]['Date'], $snapshots[$i]['Time'])
        ];
    }

    return $adjacent;
};

// Mirror snapshot (/snapshot/mirror/<id>): read-only, its content is an exact copy of the source repository
$isMirror = (__ACTUAL_URI__[2] ?? '') == 'mirror';

if ($isMirror) {
    $mirrorBrowse = (new \Controllers\Mirror\Snapshot())->getBrowseInfo(__ACTUAL_URI__[3] ?? '');
    $repository = $mirrorBrowse['label'];
    $accent = $mirrorBrowse['accent'];
    $dateFormatted = $mirrorBrowse['date'];
    $repoSize = Convert::sizeToHuman($mirrorBrowse['size']);
    $packagesCount = $mirrorBrowse['packagesCount'];
    $rebuild = null;

    // Navigation: mirror page and previous / next snapshots of the mirror
    $repoUrl = '/repository/mirror/' . $mirrorBrowse['mirror']['Id'];
    [$previousSnapshot, $nextSnapshot] = $getAdjacentSnapshots((new \Controllers\Mirror\Snapshot())->getByMirrorId($mirrorBrowse['mirror']['Id']), $mirrorBrowse['snapshot']['Id'], '/snapshot/mirror/');

    unset($mirrorBrowse);
    return;
}

$repoController = new \Controllers\Repo\Repo();
$repoSnapshotController = new \Controllers\Repo\Snapshot\Snapshot();

if (empty(__ACTUAL_URI__[2])) {
    throw new Exception('no repository snapshot ID specified.');
}

if (!is_numeric(__ACTUAL_URI__[2])) {
    throw new Exception('invalid repository snapshot ID.');
}

$snapId = __ACTUAL_URI__[2];

// Check if the snapshot exists
if (!$repoSnapshotController->exists($snapId)) {
    throw new Exception('repository snapshot #' . $snapId . ' does not exist.');
}

// Retrieve repository infos from DB
$repoController->getAllById(null, $snapId, null);

// Check that the user is allowed to view the repository
if (!RepoPermission::allowedToView($repoController->getRepoId())) {
    throw new Exception('repository snapshot #' . $snapId . ' does not exist.');
}

// Define repository name
if ($repoController->getPackageType() == 'rpm') {
    $repository = $repoController->getName() . ' ❯ ' . $repoController->getReleasever();
}
if ($repoController->getPackageType() == 'deb') {
    $repository = $repoController->getName() . ' ❯ ' . $repoController->getDist() . ' ❯ ' . $repoController->getSection();
}

// Define snapshot path
$snapshotPath = $repoController->getSnapshotPath();

// Retrieve repo size and packages count
if ($repoController->getPackageType() == 'rpm') {
    $repoSize = Directory::getSize($snapshotPath);
    $packagesCount = count(File::findRecursive($snapshotPath, [], ['rpm']));
}
if ($repoController->getPackageType() == 'deb') {
    $repoSize = Directory::getSize($snapshotPath);
    $packagesCount = count(File::findRecursive($snapshotPath, [], ['deb']));
}

// Convert repo size in the most suitable byte format
$repoSize = Convert::sizeToHuman($repoSize);

// Retrieve snapshot rebuild status
$rebuild = $repoController->getRebuild();

// Snapshot date and time (same format as mirror snapshots)
$dateFormatted = $repoController->getSnapshotLabel();

// Environments pointing to this snapshot
$snapshotEnvs = (new \Controllers\Repo\Environment())->getBySnapId($snapId);

// Navigation: repository page and previous / next snapshots of the repository
$repoUrl = '/repository/' . $repoController->getRepoId();
[$previousSnapshot, $nextSnapshot] = $getAdjacentSnapshots($repoController->getSnapshots($repoController->getRepoId()), $snapId, '/snapshot/');

unset($repoSnapshotController);
