<?php ob_start(); ?>

<div class="slide-panel-container" slide-panel="repos/sources/new">
    <div class="slide-panel">

        <img src="/assets/icons/close.svg" class="slide-panel-close-btn float-right lowopacity" slide-panel="repos/sources/new" title="Close" />

        <div class="slide-panel-reloadable-div" slide-panel="repos/sources/new">
            <h3>ADD SOURCE REPOSITORY</h3>

            <?php
            // Only repository types enabled in settings are available (Arch Linux, Alpine Linux, OpenBSD and FreeBSD source repositories are only used by mirrors)
            $sourceTypes = \Controllers\Task\Form\Param\PackageType::enabled();

            if (empty($sourceTypes)) : ?>
                <div class="note-warning margin-top-10"><img src="/assets/icons/warning.svg" /><p>No repository type is enabled. Enable rpm, deb, arch, alpine, openbsd or freebsd repositories in settings first.</p></div>
                <?php
            else : ?>
                <form id="add-source-repo-form" autocomplete="off">
                    <h6 class="required">REPOSITORY TYPE</h6>
                    <div class="switch-field">
                        <?php
                        foreach ($sourceTypes as $index => $sourceType) : ?>
                            <input type="radio" id="repoType_<?= $sourceType ?>" name="addSourceRepoType" value="<?= $sourceType ?>" <?= $index == 0 ? 'checked' : '' ?> />
                            <label for="repoType_<?= $sourceType ?>"><?= $sourceType ?></label>
                            <?php
                        endforeach ?>
                    </div>

                    <h6 class="required">NAME</h6>
                    <p class="note">Must be unique with no spaces or special characters (hyphen and underscore allowed)</p>
                    <input type="text" name="addSourceName" placeholder="e.g. nginx" required />

                    <h6 class="required">URL</h6>
                    <?php
                    // URL note and example, per repository type
                    $urlNotes = [
                        'rpm'     => ['URL to the root of the repository.', 'https://dl.fedoraproject.org/pub/epel/$releasever/Everything/$basearch'],
                        'deb'     => ['URL to the root of the repository.', 'https://nginx.org/packages/debian'],
                        'arch'    => ['The <code>Server</code> URL of a pacman mirrorlist.', 'https://geo.mirror.pkgbuild.com/$repo/os/$arch'],
                        'alpine'  => ['A repository URL from <code>/etc/apk/repositories</code>.', 'https://dl-cdn.alpinelinux.org/alpine/$branch/$repo'],
                        'openbsd' => ['The root of an OpenBSD mirror, as in <code>/etc/installurl</code>.', 'https://cdn.openbsd.org/pub/OpenBSD'],
                        'freebsd' => ['The root of a pkg mirror, containing one directory per ABI (e.g. <code>FreeBSD:15:amd64</code>).', 'https://pkg.freebsd.org']
                    ];

                    foreach ($sourceTypes as $index => $sourceType) : ?>
                        <p class="note source-url-note<?= $index == 0 ? '' : ' hide' ?>" source-type="<?= $sourceType ?>" placeholder-example="e.g. <?= $urlNotes[$sourceType][1] ?>"><?= $urlNotes[$sourceType][0] ?></p>
                        <?php
                    endforeach ?>

                    <p class="note">Variables are supported, see <a href="https://docs.repomanager.net/configuration/source-repositories/#add-a-source-repository-manually" class="note-link" target="_blank" rel="noopener noreferrer">Add a source repository manually</a>.</p>
                    <input type="text" name="addSourceUrl" placeholder="e.g. <?= $urlNotes[$sourceTypes[0]][1] ?>" required />

                    <br><br>
                    <button type="submit" class="btn-small-green" title="Add source repository">Add</button>
                </form>
                <?php
            endif ?>
        </div>
    </div>
</div>