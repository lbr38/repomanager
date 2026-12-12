<?php
use Controllers\Repo\Repo;
use Controllers\User\Permission\Repo as RepoPermission;
use Controllers\Environment;

$environmentController = new Environment();
$repoEnvController = new \Controllers\Repo\Environment();

// Check that action and repos params have been sent
if (empty($item['repos'])) {
    throw new Exception('Task repositories required');
}

// Retrieve the repositories
try {
    $repos = json_decode($item['repos'], true, 512, JSON_THROW_ON_ERROR);
} catch (Exception $e) {
    throw new Exception('Could not decode the repositories');
}

// Repositories base URL, based on the URL used by the user's browser
$reposUrl = htmlspecialchars(__SERVER_URL__ . '/repo', ENT_QUOTES, 'UTF-8');

// Prepare the commands output
ob_start();

foreach ($repos as $repo) {
    $repoController = new Repo();

    // Check that the Ids are numeric
    if (!is_numeric($repo['repo-id'])) {
        throw new Exception('Repository Id #' . $repo['repo-id'] . ' is invalid');
    }
    if (!is_numeric($repo['snap-id'])) {
        throw new Exception('Snapshot Id #' . $repo['snap-id'] . ' is invalid');
    }

    // Check that the Ids exist in the database (the repository must also be visible to the user)
    if (!$repoController->existsId($repo['repo-id']) or !RepoPermission::allowedToView((int) $repo['repo-id'])) {
        throw new Exception('Repository Id #' . $repo['repo-id'] . ' does not exist');
    }
    if (!$repoController->existsSnapId($repo['snap-id'])) {
        throw new Exception('Snapshot Id #' . $repo['snap-id'] . ' does not exist');
    }

    // Retrieve all repo data from the Ids
    $repoController->getAllById($repo['repo-id'], $repo['snap-id']);

    // Retrieve the package type of the repo
    $packageType = $repoController->getPackageType();
    $packagesTypes[] = $packageType;

    // An unsigned snapshot cannot be verified by clients: the Repomanager GPG key is not needed and the repository must be trusted
    $signed = $repoController->getSigned() == 'true' ? 'true' : 'false';

    // Environments of the repository and the snapshot they point to, to warn if the selected environment does not point to this snapshot
    $repoEnvs = [];

    foreach ($repoController->getSnapshots($repoController->getRepoId()) as $repoSnapshot) {
        foreach ($repoEnvController->getBySnapId((int) $repoSnapshot['Id']) as $repoEnv) {
            $repoEnvs[$repoEnv] = ['id' => $repoSnapshot['Id'], 'date' => \Controllers\Repo\Snapshot\Snapshot::getLabel($repoSnapshot['Date'], $repoSnapshot['Time'])];
        }
    } ?>

    <div class="form-block form-block-accent-<?= $packageType == 'deb' ? 'red' : 'blue' ?> repository-install-block" snap-ids="<?= $repoController->getSnapId() ?>" envs="<?= htmlspecialchars(json_encode($repoEnvs), ENT_QUOTES) ?>">
    <div class="flex align-item-center justify-space-between">
        <div class="flex align-item-center">
            <?php
            if ($packageType == 'deb') {
                echo '<p class="label-white">' . $repoController->getName() . ' ❯ ' . $repoController->getDist() . ' ❯ ' . $repoController->getSection() . '</p>⸺';
                $labelColor = 'red';
            }
            if ($packageType == 'rpm') {
                echo '<p class="label-white">' . $repoController->getName() . ' ❯ ' . $repoController->getReleasever() . '</p>⸺';
                $labelColor = 'blue';
            } ?>

            <p class="label-white"><?= $repoController->getSnapshotLabel() ?></p>
            <p class="repository-install-env"></p>
        </div>
    </div>

    <div class="install-env-warning hide">
        <div class="note-warning margin-top-10">
            <img src="/assets/icons/warning.svg" />
            <p></p>
        </div>
    </div>

    <h6>INSTALLATION</h6>
    <p class="note margin-bottom-5">Copy and paste the following commands in the shell of the target host.</p>

    <?php
    if ($signed == 'false') : ?>
        <div class="note-warning margin-top-10 margin-bottom-15">
            <img src="/assets/icons/warning.svg" />
            <p>This snapshot is not signed: the repository is trusted as is and packages signatures are not checked on the target host. Rebuild the snapshot with GPG signature to enable signature checking.</p>
        </div>
        <?php
    endif;

    if ($packageType == 'deb') :
        // Get snapshot Id as a random string to use it as a unique identifier for the radio buttons
        $snapId = $repoController->getSnapId(); ?>

        <div class="switch-field margin-bottom-10">
            <input type="radio" id="<?= $snapId ?>-legacy" class="config-format" name="<?= $snapId ?>-config-format" snapshot-id="<?= $snapId ?>" value="legacy" checked />
            <label for="<?= $snapId ?>-legacy">Legacy format</label>
            <input type="radio" id="<?= $snapId ?>-deb822" class="config-format" name="<?= $snapId ?>-config-format" snapshot-id="<?= $snapId ?>" value="deb822" />
            <label for="<?= $snapId ?>-deb822">deb822 format</label>
        </div>

        <div class="legacy-format-container" snapshot-id="<?= $snapId ?>">
            <?php
            if ($signed == 'true') : ?>
                <pre class="codeblock margin-top-10 margin-bottom-10 copy">curl -sS <?= $reposUrl ?>/gpgkeys/repomanager.asc -o /etc/apt/trusted.gpg.d/<?= __SERVER_HOST__ ?>.asc</pre>
                <?php
            endif ?>
            <pre class="repository-install-commands codeblock margin-top-10 margin-bottom-10 copy" url="<?= $reposUrl ?>" hostname="<?= __SERVER_HOST__ ?>" prefix="<?= REPO_CONF_FILES_PREFIX ?>" package-type="deb" signed="<?= $signed ?>" name="<?= $repoController->getName() ?>" dist="<?= $repoController->getDist() ?>" component="<?= $repoController->getSection() ?>"></pre>
        </div>

        <div class="deb822-format-container hide" snapshot-id="<?= $snapId ?>">
            <?php
            // The key is served ASCII-armored: it is kept as is, apt requires the .asc extension for ASCII-armored keys
            if ($signed == 'true') : ?>
                <pre class="codeblock margin-top-10 margin-bottom-10 copy">curl -sS <?= $reposUrl ?>/gpgkeys/repomanager.asc -o /etc/apt/keyrings/<?= __SERVER_HOST__ ?>.asc</pre>
                <?php
            endif ?>
            <pre class="repository-install-commands codeblock margin-top-10 margin-bottom-10 copy" url="<?= $reposUrl ?>" hostname="<?= __SERVER_HOST__ ?>" prefix="<?= REPO_CONF_FILES_PREFIX ?>" package-type="deb-alt" signed="<?= $signed ?>" name="<?= $repoController->getName() ?>" dist="<?= $repoController->getDist() ?>" component="<?= $repoController->getSection() ?>"></pre>
        </div>
        <?php
    endif;

    if ($packageType == 'rpm') : ?>
        <pre class="repository-install-commands codeblock margin-top-10 margin-bottom-10 copy" url="<?= $reposUrl ?>" hostname="<?= __SERVER_HOST__ ?>" prefix="<?= REPO_CONF_FILES_PREFIX ?>" package-type="rpm" signed="<?= $signed ?>" name="<?= $repoController->getName() ?>" releasever="<?= $repoController->getReleasever() ?>"></pre>
        <?php
    endif; ?>

    </div>
    <?php
}

$commands = ob_get_clean();