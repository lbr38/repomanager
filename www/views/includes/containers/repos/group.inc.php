<?php
use \Controllers\User\Permission\Repo as RepoPermission; ?>

<div class="repos-list-group veil-on-reload" group-id="<?= $groupId ?>" group="<?= $group['name'] ?>">
    <div class="group-header">
        <div class="flex align-item-center column-gap-10">
            <?= \Controllers\Group\Icon::html($group['icon'], 'group-header-icon') ?>
            <span class="group-header-name hide-repo-group pointer" group-id="<?= $groupId ?>" state="visible" title="Collapse group <?= $group['name'] ?>"><?= $group['name'] ?></span>
            <span class="label-count"><?= $group['count'] ?></span>
        </div>

        <div class="flex align-item-center column-gap-15 row-gap-15">
            <div class="select-all-btn repos-list-group-select-latest-btns btn-fit-tr align-item-center column-gap-8 pointer hide" group-id="<?= $groupId ?>">
                <span>Select latest snapshots</span>
                <input type="checkbox" group-id="<?= $groupId ?>" aria-hidden="true" tabindex="-1">
            </div>

            <div class="select-all-btn repos-list-select-all-btns btn-fit-tr align-item-center column-gap-8 pointer hide" group-id="<?= $groupId ?>">
                <span>Select all snapshots</span>
                <input type="checkbox" group-id="<?= $groupId ?>" aria-hidden="true" tabindex="-1">
            </div>
        </div>
    </div>

    <div class="group-content">
        <?php
        // Group items: repositories and mirrors, identified by the key of their card (repo-id attribute)
        $groupItems = [];

        foreach ($group['repos'] as $repoId) {
            // Find the repo in the $repos array using array_filter
            $groupRepo = array_filter($repos, function ($repo) use ($repoId) {
                return $repo['repoId'] == $repoId;
            });

            // If the repo is not found, skip to the next one
            if (empty($groupRepo)) {
                continue;
            }

            // Get the first element of the array (there should be only one element since repoId is unique)
            $groupRepo = array_values($groupRepo)[0];

            $groupItems[] = ['type' => 'repo', 'key' => $groupRepo['repoId'], 'name' => $groupRepo['Name'], 'data' => $groupRepo];
        }

        foreach ($group['mirrors'] ?? [] as $groupMirror) {
            $groupItems[] = ['type' => 'mirror', 'key' => 'mirror-' . $groupMirror['Id'], 'name' => $groupMirror['Name'], 'data' => $groupMirror];
        }

        // Default order: by name. The sort is stable: repositories sharing the same name keep their order (release version, distribution...)
        usort($groupItems, function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });

        // Then the order set by drag and drop, common to all users. The items not placed yet (e.g. new repositories) come last, in the default order
        $positions = array_flip($reposOrder[$groupId] ?? []);

        usort($groupItems, function ($a, $b) use ($positions) {
            return ($positions[$a['key']] ?? PHP_INT_MAX) <=> ($positions[$b['key']] ?? PHP_INT_MAX);
        });

        // The repositories can be moved by the users allowed to reorder them, if they view the whole group and it has at least two of them
        // (Move button of repo.inc.php and mirror.inc.php)
        $sortable = (RepoPermission::allowedAction('reorder') and RepoPermission::allowedToViewGroup($groupId) and count($groupItems) > 1);

        if (empty($groupItems)) : ?>
            <div class="empty-state">
                <p class="empty-state-title">No repository yet!</p>
            </div>
            <?php
        else : ?>
            <!-- 2 columns grid, 1 column in row by row mode. In expand mode, the last repository spans the full width when it is alone on its row (see .repos-grid-expand) -->
            <div class="repos-grid grid <?= $userPreferences['repositories']['list']['row-by-row'] ? '' : 'grid-rfr-1-2' ?> <?= $userPreferences['repositories']['list']['expand'] ? 'repos-grid-expand' : '' ?> row-gap-30 column-gap-30">
                <?php
                foreach ($groupItems as $groupItem) {
                    if ($groupItem['type'] == 'repo') {
                        $repo = $groupItem['data'];
                        include(ROOT . '/views/includes/containers/repos/repo.inc.php');
                    }

                    if ($groupItem['type'] == 'mirror') {
                        $mirror = $groupItem['data'];
                        include(ROOT . '/views/includes/containers/repos/mirror.inc.php');
                    }
                } ?>
            </div>
            <?php
        endif ?>
    </div>
</div>
