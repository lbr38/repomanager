<?php ob_start(); ?>

<form id="mirror-edit-form" autocomplete="off" mirror-id="<?= $mirror['Id'] ?>">
    <div class="form-block form-block-accent-<?= \Controllers\Mirror\Mirror::getAccent($mirror['Package_type']) ?>">
        <p class="label-white"><?= htmlspecialchars(\Controllers\Mirror\Mirror::getFullLabel($mirror)) ?></p>

        <?php
        if (!empty($openbsd)) : ?>
            <h6 class="required">VERSION(S)</h6>
            <p class="note">All versions are mirrored together in the same tree: add the next OpenBSD version before running <code>sysupgrade</code> on clients, remove a version that is no longer used. Snapshots are not supported.</p>
            <select class="mirror-edit-param" param-name="versions" multiple>
                <?php
                foreach ($openbsd['versions']['available'] as $version) {
                    echo '<option value="' . htmlspecialchars($version) . '"' . (in_array($version, $openbsd['versions']['selected']) ? ' selected' : '') . '>' . htmlspecialchars($version) . '</option>';
                } ?>
            </select>

            <h6 class="required">CONTENT</h6>
            <p class="note">Mirrored for each version and architecture. A client tool can only use this mirror if its content is mirrored.</p>
            <select class="mirror-edit-param" param-name="content" multiple>
                <?php
                $contentLabels = [
                    'packages' => 'Packages and their updates (pkg_add)',
                    'syspatch' => 'Binary patches (syspatch)',
                    'sets'     => 'Install sets (sysupgrade, network installs)',
                    'sources'  => 'Sources'
                ];

                foreach (\Controllers\Mirror\Sync\Openbsd::CONTENTS as $contentName) {
                    echo '<option value="' . $contentName . '"' . (in_array($contentName, $openbsd['content']) ? ' selected' : '') . '>' . $contentLabels[$contentName] . '</option>';
                } ?>
            </select>

            <h6 class="required">ARCHITECTURE</h6>
            <p class="note">Platforms, as named by OpenBSD (e.g. amd64, arm64).</p>
            <select class="mirror-edit-param" param-name="arch" multiple>
                <?php
                foreach ($openbsd['archs']['available'] as $arch) {
                    echo '<option value="' . htmlspecialchars($arch) . '"' . (in_array($arch, $openbsd['archs']['selected']) ? ' selected' : '') . '>' . htmlspecialchars($arch) . '</option>';
                } ?>
            </select>

            <p class="note margin-top-5">Used by the next syncs: added content is retrieved, removed content is not part of the new snapshots. Existing snapshots are not modified.</p>
            <?php
        endif;

        if (!empty($freebsd) and $freebsd['flat']) : ?>
            <h6 class="required">REPOSITORIES</h6>
            <p class="note">The repositories of the source repository are at the root of its URL (e.g. <code>pfSense_v2_9_2_amd64-core</code> for pfSense): add the ones of the next version before upgrading clients, remove a repository that is no longer used.</p>
            <select class="mirror-edit-param" param-name="repos" multiple>
                <?php
                foreach ($freebsd['repos']['available'] as $repo) {
                    echo '<option value="' . htmlspecialchars($repo) . '"' . (in_array($repo, $freebsd['repos']['selected']) ? ' selected' : '') . '>' . htmlspecialchars($repo) . '</option>';
                } ?>
            </select>

            <p class="note margin-top-5">Used by the next syncs: added repositories are retrieved, removed ones are not part of the new snapshots. Existing snapshots are not modified.</p>
            <?php
        elseif (!empty($freebsd)) : ?>
            <h6 class="required">VERSION(S)</h6>
            <p class="note">All versions and architectures are mirrored together in the same tree, a directory per ABI (e.g. <code>FreeBSD:15:amd64</code>): add the next FreeBSD version before upgrading clients, remove a version that is no longer used.</p>
            <select class="mirror-edit-param" param-name="versions" multiple>
                <?php
                foreach ($freebsd['versions']['available'] as $version) {
                    echo '<option value="' . htmlspecialchars($version) . '"' . (in_array($version, $freebsd['versions']['selected']) ? ' selected' : '') . '>' . htmlspecialchars($version) . '</option>';
                } ?>
            </select>

            <h6 class="required">REPOSITORIES</h6>
            <p class="note">Mirrored for each version and architecture (e.g. add <code>kmods_quarterly_2</code> and <code>base_release_2</code> for the kernel modules and base system of FreeBSD 15.2 before upgrading clients). A repository that does not exist for a version or an architecture is skipped.</p>
            <select class="mirror-edit-param" param-name="repos" multiple>
                <?php
                foreach ($freebsd['repos']['available'] as $repo) {
                    echo '<option value="' . htmlspecialchars($repo) . '"' . (in_array($repo, $freebsd['repos']['selected']) ? ' selected' : '') . '>' . htmlspecialchars($repo) . '</option>';
                } ?>
            </select>

            <h6 class="required">ARCHITECTURE</h6>
            <p class="note">As in the ABI of clients (e.g. amd64, aarch64).</p>
            <select class="mirror-edit-param" param-name="arch" multiple>
                <?php
                foreach ($freebsd['archs']['available'] as $arch) {
                    echo '<option value="' . htmlspecialchars($arch) . '"' . (in_array($arch, $freebsd['archs']['selected']) ? ' selected' : '') . '>' . htmlspecialchars($arch) . '</option>';
                } ?>
            </select>

            <p class="note margin-top-5">Used by the next syncs: added repositories are retrieved, removed ones are not part of the new snapshots. Existing snapshots are not modified.</p>
            <?php
        endif ?>

        <?php
        $retention = $mirror['Retention'] ?? null;
        $retentionParamClass = 'mirror-edit-param';
        include(ROOT . '/views/includes/forms/retention.inc.php'); ?>

        <p class="note margin-top-5">At least one unused snapshot is always kept, as clients may still be reading it.</p>
    </div>

    <br>
    <button type="submit" class="btn-large-red">Edit</button>
</form>

<script nonce="<?= \Controllers\App\Csp::nonce() ?>">
$(document).ready(function(){
    myselect2.convert('#mirror-edit-form select.mirror-edit-param[param-name="versions"]', 'Select or type version(s)', true);
    myselect2.convert('#mirror-edit-form select.mirror-edit-param[param-name="content"]', 'Select content(s)');
    myselect2.convert('#mirror-edit-form select.mirror-edit-param[param-name="repos"]', 'Select or type repository(ies)', true);
    myselect2.convert('#mirror-edit-form select.mirror-edit-param[param-name="arch"]', 'Select or type architecture(s)', true);
});
</script>

<?php
$content = ob_get_clean();
$slidePanelName = 'mirrors/edit';
$slidePanelTitle = 'EDIT MIRROR PROPERTIES';

include(ROOT . '/views/includes/slide-panel.inc.php');
