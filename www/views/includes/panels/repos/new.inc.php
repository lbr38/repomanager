<?php ob_start(); ?>
       
<form id="task-form" autocomplete="off">
    <div class="task-form-params form-block" repo-id="none" action="create">
        <h6 class="required">PACKAGE TYPE</h6>
        <div class="switch-field">
            <?php
            // Arch Linux, Alpine Linux, OpenBSD and FreeBSD repositories can only be mirrors, selecting these types opens the mirror form (see events/mirror/actions.js)
            $packageTypes = array_merge(RPM_REPO == 'true' ? ['rpm'] : [], DEB_REPO == 'true' ? ['deb'] : []);

            foreach ($packageTypes as $index => $packageType) : ?>
                <input type="radio" id="package-type-<?= $packageType ?>" class="task-param" param-name="package-type" name="package-type" value="<?= $packageType ?>" <?= $index == 0 ? 'checked' : '' ?> />
                <label for="package-type-<?= $packageType ?>"><?= $packageType ?></label>
                <?php
            endforeach;

            if (ARCH_REPO == 'true' and $canCreateMirror) : ?>
                <input type="radio" id="package-type-arch" name="package-type" value="arch" />
                <label for="package-type-arch">arch</label>
                <?php
            endif;

            if (ALPINE_REPO == 'true' and $canCreateMirror) : ?>
                <input type="radio" id="package-type-alpine" name="package-type" value="alpine" />
                <label for="package-type-alpine">alpine</label>
                <?php
            endif;

            if (OPENBSD_REPO == 'true' and $canCreateMirror) : ?>
                <input type="radio" id="package-type-openbsd" name="package-type" value="openbsd" />
                <label for="package-type-openbsd">openbsd</label>
                <?php
            endif;

            if (FREEBSD_REPO == 'true' and $canCreateMirror) : ?>
                <input type="radio" id="package-type-freebsd" name="package-type" value="freebsd" />
                <label for="package-type-freebsd">freebsd</label>
                <?php
            endif ?>
        </div>

        <div class="flex align-item-center column-gap-5 margin-top-20">
            <h6 class="required margin-top-0">REPOSITORY TYPE</h6>
            <a href="https://docs.repomanager.net/latest/usage/repository-types/" target="_blank" rel="noopener noreferrer" title="Curated, local and mirror repositories: see documentation">
                <img src="/assets/icons/question.svg" class="icon-small icon-lowopacity" />
            </a>
        </div>
        <div class="switch-field">
            <input type="radio" id="repo-type_curated" class="task-param" param-name="repo-type" name="repo-type" value="curated" package-type="all" checked />
            <label for="repo-type_curated">Curated</label>
            <input type="radio" id="repo-type_local" class="task-param" param-name="repo-type" name="repo-type" value="local" package-type="all" />
            <label for="repo-type_local">Local</label>
            <?php
            // Mirrors have their own form, selecting this type opens it (see events/mirror/actions.js)
            if ($canCreateMirror) : ?>
                <input type="radio" id="repo-type_mirror" name="repo-type" value="mirror" />
                <label for="repo-type_mirror">Mirror</label>
                <?php
            endif ?>
        </div>
        <p class="note margin-top-10" field-type="curated rpm deb">Built from a source repository: select architectures and packages, sign with Repomanager GPG key.
        <p class="note margin-top-10" field-type="local rpm deb">Empty repository, upload your own packages.</p>

        <div field-type="curated rpm deb">
            <h6 class="required">SOURCE REPOSITORY</h6>
            <p class="note">The repository to get packages from. Want more? <span class="note pointer lowopacity get-panel-btn" panel="repos/sources/list">Add or import a source repository</span>.</p>

            <div field-type="curated rpm">
                <?php
                if (RPM_REPO == 'true') :
                    if (empty($rpmSourcesList)) {
                        echo '<div class="note-warning margin-top-10" field-type="curated rpm"><img src="/assets/icons/warning.svg" /><p>No rpm source repositories available. Please add a source repository first.</p></div>';
                    }

                    if (!empty($rpmSourcesList)) : ?>
                        <select class="task-param" param-name="source" field-type="curated rpm" package-type="rpm">
                            <option value="">Select a source repository</option>
                            <?php
                            foreach ($rpmSourcesList as $source) {
                                $definition = json_decode($source['Definition'], true);
                                $name = $definition['name'];
                                echo '<option value="' . $name . '">' . $name . '</option>';
                            } ?>
                        </select>
                        <?php
                    endif;
                endif ?>
            </div>

            <div field-type="curated deb">
                <?php
                if (DEB_REPO == 'true') :
                    if (empty($debSourcesList)) {
                        echo '<div class="note-warning margin-top-10" field-type="curated deb"><img src="/assets/icons/warning.svg" /><p>No deb source repositories available. Please add a source repository first.</p></div>';
                    }

                    if (!empty($debSourcesList)) : ?>
                        <select class="task-param" param-name="source" field-type="curated deb" package-type="deb">
                            <option value="">Select a source repository</option>
                            <?php
                            foreach ($debSourcesList as $source) {
                                $definition = json_decode($source['Definition'], true);
                                $name = $definition['name'];
                                echo '<option value="' . $name . '">' . $name . '</option>';
                            } ?>
                        </select>
                        <?php
                    endif;
                endif ?>
            </div>
        </div>

        <!-- Fields shown only if a source repository exists for the selected package type, or for a local repository (see task.js) -->
        <div class="form-require-source">
            <div>
                <div field-type="curated rpm deb">
                    <h6>REPOSITORY NAME</h6>
                    <p class="note">Optional. Default will be the source repository name.</p>
                </div>

                <div field-type="local rpm deb">
                    <h6 class="required">REPOSITORY NAME</h6>
                    <p class="note">The name of the local repository.</p>
                </div>
                <input type="text" class="task-param" param-name="alias" package-type="all" />
            </div>

            <div field-type="curated local rpm">
                <h6 class="required">RELEASE VERSION</h6>
                <p class="note">Select or enter the release version.</p>
                <select class="task-param" param-name="releasever" package-type="rpm" multiple></select>
            </div>

            <div field-type="curated local deb">
                <h6 class="required">DISTRIBUTION</h6>
                <p class="note">Select or enter the distribution.</p>
                <select class="task-param" param-name="dist" package-type="deb" multiple></select>

                <h6 class="required">COMPONENT</h6>
                <p class="note">Select or enter the component.</p>
                <select class="task-param" param-name="section" package-type="deb" multiple></select>
            </div>

            <div field-type="curated local rpm deb">
                <div field-type="curated local rpm deb">
                    <h6 class="required">ARCHITECTURE</h6>
                    <div field-type="curated rpm deb">
                        <p class="note">Select the package architecture to sync.</p>
                    </div>
                    <div field-type="local rpm deb">
                        <p class="note">Select the package architecture which will be available in the local repository.</p>
                    </div>

                    <div field-type="curated local rpm">
                        <select class="task-param" param-name="arch" package-type="rpm" multiple>
                            <?php
                            foreach (RPM_ARCHS as $arch) {
                                if (in_array($arch, RPM_DEFAULT_ARCH)) {
                                    echo '<option value="' . $arch . '" selected>' . $arch . '</option>';
                                } else {
                                    echo '<option value="' . $arch . '">' . $arch . '</option>';
                                }
                            } ?>
                        </select>

                        <div field-type="curated rpm">
                            <div id="rpm-multiple-archs-warning" class="hide">
                                <div class="note-warning margin-top-10">
                                    <img src="/assets/icons/warning.svg" />
                                    <p>Several architectures selected: if the source repository provides separate metadata for each architecture, only the <code>comps.xml</code>, <code>modules.yaml</code> and <code>updateinfo.xml.gz</code> files of the first one will be kept. Prefer one architecture per repository.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div field-type="curated local deb">
                        <select class="task-param" param-name="arch" package-type="deb" multiple>
                            <?php
                            foreach (DEB_ARCHS as $arch) {
                                if (in_array($arch, DEB_DEFAULT_ARCH)) {
                                    echo '<option value="' . $arch . '" selected>' . $arch . '</option>';
                                } else {
                                    echo '<option value="' . $arch . '">' . $arch . '</option>';
                                }
                            } ?>
                        </select>
                    </div>
                </div>
            </div>

            <h6>POINT AN ENVIRONMENT</h6>
            <p class="note">Point an environment to the newly created repository.</p>
            <select class="task-param" param-name="env" package-type="all" multiple>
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

            <h6>DESCRIPTION</h6>
            <p class="note">Optional. A description for this repository.</p>
            <input type="text" class="task-param" param-name="description" package-type="all" />

            <h6>TAGS</h6>
            <p class="note">Optional. Add tags to the repository. Tags can be used to filter repositories.</p>
            <select class="task-param" param-name="tags" multiple>
                <?php
                foreach ($tags as $tag) {
                    echo '<option value="' . htmlspecialchars($tag, ENT_QUOTES) . '">' . htmlspecialchars($tag) . '</option>';
                } ?>
            </select>

            <?php
            $retention = null;
            $retentionParamClass = 'task-param';
            include(ROOT . '/views/includes/forms/retention.inc.php');

            // Possibility to add to a group, if there is at least one group
            if (!empty($groups)) : ?>
                <h6>ADD TO GROUP</h6>
                <select class="task-param" param-name="group" package-type="all" >
                    <option value="">Select a group</option>
                    <?php
                    foreach ($groups as $group) {
                        echo '<option value="' . $group['Name'] . '">' . $group['Name'] . '</option>';
                    } ?>
                </select>
                <?php
            endif ?>

            <div field-type="curated rpm deb">
                <h6>GPG PARAMETERS</h6>

                <h6>CHECK GPG SIGNATURES</h6>
                <p class="note">Check GPG signature of repository / packages.</p>
                <label class="onoff-switch-label">
                    <input type="checkbox" class="onoff-switch-input task-param" value="true" param-name="gpg-check" package-type="all" checked />
                    <span class="onoff-switch-slider"></span>
                </label>

                <h6>SIGN WITH GPG</h6>
                <p class="note">Sign repository / packages with GPG.</p>
                <label class="onoff-switch-label" field-type="curated rpm">
                    <input type="checkbox" class="onoff-switch-input task-param type_rpm" value="true" param-name="gpg-sign" package-type="rpm" <?php echo (RPM_SIGN_PACKAGES == "true") ? 'checked' : ''; ?> />
                    <span class="onoff-switch-slider"></span>
                </label>
                <label class="onoff-switch-label" field-type="curated deb">
                    <input type="checkbox" class="onoff-switch-input task-param type_deb" value="true" param-name="gpg-sign" package-type="deb" <?php echo (DEB_SIGN_REPO == "true") ? 'checked' : ''; ?> />
                    <span class="onoff-switch-slider"></span>
                </label>
            </div>

            <div class="flex align-item-center column-gap-5 toggle-btn pointer margin-top-20 mediumopacity" toggle="div#advanced-params">
                <h6 class="margin-top-0">ADVANCED PARAMETERS</h6>
                <img src="/assets/icons/next.svg" class="icon toggle-icon" />
            </div>

            <div id="advanced-params" class="hide">
                <div field-type="curated rpm deb">
                    <h6>KEEP LATEST x VERSIONS OF PACKAGES</h6>
                    <p class="note">Keep only the latest x versions of packages in the repository. Older versions will be ignored.</p>
                    <input type="number" class="task-param" param-name="advanced-params.packages.keep-latest" package-type="all" min="1" placeholder="e.g. 5" />
            
                    <h6>ONLY INCLUDE PACKAGE(S)</h6>
                    <p class="note">Specify packages names to include. All other packages will be ignored from sync.</p>
                    <p class="note">You can use <code>*</code> as a wildcard. e.g <code>nginx_1.24*</code></p>
                    <select class="task-param" param-name="advanced-params.packages.include" package-type="all" multiple></select>

                    <h6>EXCLUDE PACKAGE(S)</h6>
                    <p class="note">Specify packages names to exclude from sync.</p>
                    <p class="note">You can use <code>*</code> as a wildcard. e.g <code>nginx_1.24*</code></p>
                    <select class="task-param" param-name="advanced-params.packages.exclude" package-type="all" multiple></select>
                </div>

                <div field-type="curated local rpm">
                    <h6>METADATA SYNC</h6>
                    <p class="note">Sync additional metadata files from the source repository.</p>

                    <div class="margin-left-15">
                        <div class="flex align-flex-end column-gap-10">
                            <h6>GROUPS</h6>
                            <span class="label-white label-medium">comps.xml</span>
                        </div>
                        <p class="note">Optional. Sync the group metadata from the source repository, if available.</p>
                        <label class="onoff-switch-label justify-self-end">
                            <input type="checkbox" class="onoff-switch-input task-param" value="true" param-name="advanced-params.metadata-sync.comps" package-type="rpm" checked />
                            <span class="onoff-switch-slider"></span>
                        </label>

                        <div class="flex align-flex-end column-gap-10">
                            <h6>MODULES</h6>
                            <span class="label-white label-medium">modules.yaml</span>
                        </div>
                        <p class="note">Optional. Sync the module metadata from the source repository, if available.</p>
                        <label class="onoff-switch-label justify-self-end">
                            <input type="checkbox" class="onoff-switch-input task-param" value="true" param-name="advanced-params.metadata-sync.modules" package-type="rpm" checked />
                            <span class="onoff-switch-slider"></span>
                        </label>

                        <div class="flex align-flex-end column-gap-10">
                            <h6>UPDATE INFORMATION</h6>
                            <span class="label-white label-medium">updateinfo.xml.gz</span>
                        </div>
                        <p class="note">Optional. Sync the update information metadata from the source repository, if available.</p>
                        <label class="onoff-switch-label justify-self-end">
                            <input type="checkbox" class="onoff-switch-input task-param" value="true" param-name="advanced-params.metadata-sync.updateinfo" package-type="rpm" checked />
                            <span class="onoff-switch-slider"></span>
                        </label>
                    </div>
                </div>

                <div field-type="curated local deb">
                    <h6>METADATA CUSTOM FIELDS</h6>

                    <div class="margin-left-15">
                        <h6>ORIGIN</h6>
                        <p class="note">Optional. Configure the <code>Origin</code> value in <code>Release</code> metadata file for this repository.</p>
                        <input type="text" class="task-param" param-name="advanced-params.metadata-custom-fields.origin" package-type="deb" placeholder="e.g. repository > distribution > component" />

                        <h6>LABEL</h6>
                        <p class="note">Optional. Configure the <code>Label</code> value in <code>Release</code> metadata file for this repository.</p>
                        <input type="text" class="task-param" param-name="advanced-params.metadata-custom-fields.label" package-type="deb" placeholder="e.g. deb packages repository" />

                        <h6>DESCRIPTION</h6>
                        <p class="note">Optional. Configure the <code>Description</code> value in <code>Release</code> metadata file for this repository.</p>
                        <input type="text" class="task-param" param-name="advanced-params.metadata-custom-fields.description" package-type="deb" placeholder="e.g. repository > distribution > component" />
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php
    // Define schedule form action (useful for the schedule form)
    $scheduleForm['action'] = 'create';

    // Include schedule task template
    include_once(ROOT . '/views/includes/forms/tasks/schedule.inc.php'); ?>
    
    <br>
    <button class="task-confirm-btn btn-large-red">Execute now</button>
</form>

<script nonce="<?= \Controllers\App\Csp::nonce() ?>">
$(document).ready(function(){
    // Convert select to select2
    myselect2.convert('select.task-param[param-name="releasever"]', 'Select release version', true);
    myselect2.convert('select.task-param[param-name="dist"]', 'Select distribution', true);
    myselect2.convert('select.task-param[param-name="section"]', 'Select component', true);
    myselect2.convert('select.task-param[param-name="arch"]', 'Select architecture', true);
    myselect2.convert('select.task-param[param-name="env"]', 'Select environment(s)', true);
    myselect2.convert('select.task-param[param-name="tags"]', 'Specify tags', true);
    myselect2.convert('select.task-param[param-name="advanced-params.packages.include"]', 'Specify package(s)', true);
    myselect2.convert('select.task-param[param-name="advanced-params.packages.exclude"]', 'Specify package(s)', true);
    myselect2.convert('select.task-param[param-name="schedule-day"]', 'Select day(s)', true);
    myselect2.convert('select.task-param[param-name="schedule-reminder"]', 'Select reminder(s)', true);
    myselect2.convert('select.task-param[param-name="schedule-recipient"]', 'Select or add recipient(s)', true);

    // Show / hide the necessary fields
    newRepoFormPrintFields();
    newRepoFormArchWarning();
});
</script>

<?php
$content = ob_get_clean();
$slidePanelName = 'repos/new';
$slidePanelTitle = 'NEW REPOSITORY';

include(ROOT . '/views/includes/slide-panel.inc.php');
