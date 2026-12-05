<div class="flex align-item-center">
    <p class="label-white">
        <?php
        if ($repoController->getPackageType() == 'rpm') {
            echo $repoController->getName() . ' ❯ ' . $repoController->getReleasever();
        }
        if ($repoController->getPackageType() == 'deb') {
            echo $repoController->getName() . ' ❯ ' . $repoController->getDist() . ' ❯ ' . $repoController->getSection();
        } ?>
    </p>

    <p>⸺<span class="label-red"><?= DATE_DMY ?></span></p>
</div>

<?php
// Only one snapshot per day: a same day update replaces the snapshot of the current day instead of creating a new one
if ($repoController->getType() == 'curated') :
    $updateRepoSnapshotController = new \Controllers\Repo\Snapshot\Snapshot();

    // An update applies to the latest snapshot: updating an older snapshot would replace the snapshot of the current day
    if (!empty($updateRepoSnapshotController->getOtherTodaySnapId($repoController->getRepoId(), (int) $snapId))) : ?>
        <div class="note-warning">
            <img src="/assets/icons/warning.svg" />
            <p>A snapshot of the <b><?= DATE_DMY ?></b> already exists: this snapshot cannot be updated today, as the update would replace it (only one snapshot per day). Update the latest snapshot instead.</p>
        </div>
        <?php
    elseif ($repoController->getDate() == DATE_YMD) :
        $updateProtectedEnvs = $updateRepoSnapshotController->getProtectedEnvs((int) $snapId);

        if (!empty($updateProtectedEnvs)) : ?>
            <div class="note-warning">
                <img src="/assets/icons/warning.svg" />
                <p>This snapshot is used by <?= \Controllers\Environment::nameList($updateProtectedEnvs, 'protected') ?> and cannot be updated today, as the update would replace it.</p>
            </div>
            <?php
        else : ?>
            <div class="note-info">
                <img src="/assets/icons/info.svg" />
                <p>If executed today, this update will replace the snapshot of the <b><?= $repoController->getDateFormatted() ?></b> (only one snapshot per day).</p>
            </div>
            <?php
        endif;
    endif;
endif;

// A local repository update creates a new snapshot from the selected one: it cannot replace the snapshot of the current day
if ($repoController->getType() == 'local') :
    $updateRepoSnapshotController = new \Controllers\Repo\Snapshot\Snapshot();

    if ($updateRepoSnapshotController->hasTodaySnapshot($repoController->getRepoId())) : ?>
        <div class="note-warning">
            <img src="/assets/icons/warning.svg" />
            <p>A snapshot of the <b><?= DATE_DMY ?></b> already exists: this local repository cannot be updated today (only one snapshot per day).</p>
        </div>
        <?php
    endif;
endif ?>

<h6 class="required">ARCHITECTURE</h6>
<p class="note">Select the package architecture to sync.</p>

<select class="task-param" param-name="arch" multiple>
    <option value="">Select architecture...</option>
    <?php
    if ($repoController->getPackageType() == 'rpm') :
        foreach (RPM_ARCHS as $arch) {
            if (in_array($arch, $repoController->getArch())) {
                echo '<option value="' . $arch . '" selected>' . $arch . '</option>';
            } else {
                echo '<option value="' . $arch . '">' . $arch . '</option>';
            }
        }
    endif;

    if ($repoController->getPackageType() == 'deb') :
        foreach (DEB_ARCHS as $arch) {
            if (in_array($arch, $repoController->getArch())) {
                echo '<option value="' . $arch . '" selected>' . $arch . '</option>';
            } else {
                echo '<option value="' . $arch . '">' . $arch . '</option>';
            }
        }
    endif; ?>
</select>

<h6>POINT AN ENVIRONMENT</h6>
<p class="note">Select one or multiple environments to point to the new snapshot.</p>
<select id="update-repo-target-env-select-<?= $repoController->getSnapId() ?>" class="task-param" param-name="env" multiple>
    <option value=""></option>
    <?php
    // Protected environments cannot be pointed, they are not listed
    foreach (\Controllers\Environment::getPointable() as $env) {
        if ($env['Name'] == DEFAULT_ENV) {
            echo '<option value="' . $env['Name'] . '" selected>' . $env['Name'] . '</option>';
        } else {
            echo '<option value="' . $env['Name'] . '">' . $env['Name'] . '</option>';
        }
    } ?>
</select>
<?= \Controllers\Environment::protectedNote() ?>

<h6>GPG PARAMETERS</h6>

<?php
if ($repoController->getType() == 'curated') : ?>
    <h6>CHECK GPG SIGNATURES</h6>
    <p class="note">Check GPG signature of repository / packages.</p>
    <label class="onoff-switch-label">
        <input type="checkbox" param-name="gpg-check" class="onoff-switch-input task-param" value="true" checked />
        <span class="onoff-switch-slider"></span>
    </label>
    <?php
endif ?>

<h6>SIGN WITH GPG</h6>
<p class="note">Sign repository / packages with GPG. Pre-selected according to the current snapshot signature.</p>
<label class="onoff-switch-label">
    <?php
    if ($repoController->getPackageType() == 'rpm') : ?>
        <input type="checkbox" param-name="gpg-sign" class="onoff-switch-input task-param type_rpm" value="true" <?php echo ($repoController->getSigned() == 'true') ? 'checked' : ''; ?>>
        <?php
    endif;

    if ($repoController->getPackageType() == 'deb') : ?>
        <input type="checkbox" param-name="gpg-sign" class="onoff-switch-input task-param type_deb" value="true" <?php echo ($repoController->getSigned() == 'true') ? 'checked' : ''; ?>>
        <?php
    endif ?>
    <span class="onoff-switch-slider"></span>
</label>

<?php
if ($repoController->getType() == 'curated' or ($repoController->getType() == 'local' and $repoController->getPackageType() == 'deb')) : ?>
    <div class="flex align-item-center column-gap-5 toggle-btn pointer margin-top-20 mediumopacity" toggle="div#advanced-params-<?= $repoController->getSnapId() ?>">
        <h6 class="margin-top-0">ADVANCED PARAMETERS</h6>
        <img src="/assets/icons/next.svg" class="icon toggle-icon" />
    </div>

    <div id="advanced-params-<?= $repoController->getSnapId() ?>" class="hide">
        <?php
        if ($repoController->getType() == 'curated') : ?>
            <h6>KEEP LATEST x VERSIONS OF PACKAGES</h6>
            <p class="note">Keep only the latest x versions of packages in the repository. Older versions will be ignored.</p>
            <input type="number" class="task-param" param-name="advanced-params.packages.keep-latest" package-type="all" min="1" placeholder="e.g. 5" value="<?= $repoController->getAdvancedParams()['packages']['keep-latest'] ?? '' ?>" />

            <h6>ONLY INCLUDE PACKAGE(S)</h6>
            <p class="note">Specify packages names to include. All other packages will be ignored from sync.</p>
            <p class="note">You can use <code>*</code> as a wildcard. e.g <code>nginx_1.24*</code></p>
            <select class="task-param" param-name="advanced-params.packages.include" multiple>
                <?php
                if (!empty($repoController->getAdvancedParams()['packages']['include'])) {
                    foreach ($repoController->getAdvancedParams()['packages']['include'] as $package) {
                        echo '<option value="' . $package . '" selected>' . $package . '</option>';
                    }
                } ?>
            </select>

            <h6>EXCLUDE PACKAGE(S)</h6>
            <p class="note">Specify packages names to exclude from sync.</p>
            <p class="note">You can use <code>*</code> as a wildcard. e.g <code>nginx_1.24*</code></p>
            <select class="task-param" param-name="advanced-params.packages.exclude" multiple>
                <?php
                if (!empty($repoController->getAdvancedParams()['packages']['exclude'])) {
                    foreach ($repoController->getAdvancedParams()['packages']['exclude'] as $package) {
                        echo '<option value="' . $package . '" selected>' . $package . '</option>';
                    }
                } ?>
            </select>
            <?php
        endif;

        if ($repoController->getPackageType() == 'rpm') : ?>
            <h6>METADATA SYNC</h6>
            <p class="note">Sync additional metadata files from the source repository.</p>

            <div class="margin-left-15">
                <div class="flex align-flex-end column-gap-10">
                    <h6>GROUPS</h6>
                    <span class="label-white label-medium">comps.xml</span>
                </div>
                <p class="note">Optional. Sync the group metadata from the source repository, if available.</p>
                <label class="onoff-switch-label justify-self-end">
                    <input type="checkbox" param-name="advanced-params.metadata-sync.comps" class="onoff-switch-input task-param" value="true" <?php echo ($repoController->getAdvancedParams()['metadata-sync']['comps'] ?? 'true') == 'true' ? 'checked' : ''; ?>>
                    <span class="onoff-switch-slider"></span>
                </label>

                <div class="flex align-flex-end column-gap-10">
                    <h6>MODULES</h6>
                    <span class="label-white label-medium">modules.yaml</span>
                </div>
                <p class="note">Optional. Sync the module metadata from the source repository, if available.</p>
                <label class="onoff-switch-label justify-self-end">
                    <input type="checkbox" param-name="advanced-params.metadata-sync.modules" class="onoff-switch-input task-param" value="true" <?php echo ($repoController->getAdvancedParams()['metadata-sync']['modules'] ?? 'true') == 'true' ? 'checked' : ''; ?>>
                    <span class="onoff-switch-slider"></span>
                </label>

                <div class="flex align-flex-end column-gap-10">
                    <h6>UPDATE INFORMATION</h6>
                    <span class="label-white label-medium">updateinfo.xml.gz</span>
                </div>
                <p class="note">Optional. Sync the update information metadata from the source repository, if available.</p>
                <label class="onoff-switch-label justify-self-end">
                    <input type="checkbox" param-name="advanced-params.metadata-sync.updateinfo" class="onoff-switch-input task-param" value="true" <?php echo ($repoController->getAdvancedParams()['metadata-sync']['updateinfo'] ?? 'true') == 'true' ? 'checked' : ''; ?>>
                    <span class="onoff-switch-slider"></span>
                </label>
            </div>
            <?php
        endif;

        if ($repoController->getPackageType() == 'deb') : ?>
            <h6>METADATA CUSTOM FIELDS</h6>

            <div class="margin-left-15">
                <h6>ORIGIN</h6>
                <p class="note">Optional. Configure the <code>Origin</code> value in <code>Release</code> metadata file for this repository.</p>
                <input type="text" class="task-param" param-name="advanced-params.metadata-custom-fields.origin" value="<?= $repoController->getAdvancedParams()['metadata-custom-fields']['origin'] ?? '' ?>" placeholder="e.g. repository > distribution > component" />

                <h6>LABEL</h6>
                <p class="note">Optional. Configure the <code>Label</code> value in <code>Release</code> metadata file for this repository.</p>
                <input type="text" class="task-param" param-name="advanced-params.metadata-custom-fields.label" value="<?= $repoController->getAdvancedParams()['metadata-custom-fields']['label'] ?? '' ?>" placeholder="e.g. deb packages repository" />

                <h6>DESCRIPTION</h6>
                <p class="note">Optional. Configure the <code>Description</code> value in <code>Release</code> metadata file for this repository.</p>
                <input type="text" class="task-param" param-name="advanced-params.metadata-custom-fields.description" value="<?= $repoController->getAdvancedParams()['metadata-custom-fields']['description'] ?? '' ?>" placeholder="e.g. repository > distribution > component" />
            </div>
            <?php
        endif ?>
    </div>
    <?php
endif ?>

<?php
// Define schedule form action (useful for the schedule form)
$scheduleForm['action'] = 'update'; ?>

<script nonce="<?= \Controllers\App\Csp::nonce() ?>">
$(document).ready(function(){
    myselect2.convert('#update-repo-target-env-select-<?= $repoController->getSnapId() ?>');
    myselect2.convert('select.task-param[param-name="arch"]', 'Select architecture(s)', true);
    myselect2.convert('select.task-param[param-name="advanced-params.packages.include"]', 'Specify package(s)', true);
    myselect2.convert('select.task-param[param-name="advanced-params.packages.exclude"]', 'Specify package(s)', true);
});
</script>