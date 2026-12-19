<?php ob_start(); ?>

<p class="note">Create and manage configuration profiles for your hosts, including:<br>
- The repositories the host will have access to<br>
- Packages to exclude from updates<br>
- Services to restart after updates<br>
</p>

<h6>CREATE A NEW PROFILE</h6>
<form id="create-new-profile-form" autocomplete="off">
    <input id="profile-name" type="text" placeholder="Profile name" />
    <button type="submit" class="btn-small-green margin-top-5" title="Create">Create</button>
</form>

<?php
if (!empty($profiles)) :
    echo '<h6 class="margin-top-30 margin-bottom-5">CURRENT PROFILES</h6>';

    foreach ($profiles as $profile) :
        $packageExclude         = explode(',', $profile['Package_exclude']);
        $packageExcludeMajor    = explode(',', $profile['Package_exclude_major']);
        $serviceRestart         = explode(',', $profile['Service_restart']);
        $serviceReload          = explode(',', $profile['Service_reload']);
        $profileReposMembersIds = $myprofile->reposMembersIdList($profile['Id']);

        /**
         *  Retrieve hosts count using this profile
         */
        $hostsCount = count($hostListingController->getByProfile($profile['Name']));

        if ($hostsCount <= 1) {
            $hostsCount = $hostsCount . ' host';
        } else {
            $hostsCount = $hostsCount . ' hosts';
        } ?>

        <div>
            <div class="table-container bck-blue-alt grid-fr-2-1 justify-space-between profile-config-btn pointer" profile-id="<?= $profile['Id'] ?>" title="<?= $profile['Name'] ?> configuration">
                <div>
                    <p><?= $profile['Name'] ?></p>
                    <p class="lowopacity-cst" title="<?= $hostsCount ?> using this profile"><?= $hostsCount ?> using this profile</p>
                </div>

                <div class="flex column-gap-15 justify-end">
                    <img src="/assets/icons/duplicate.svg" class="profile-duplicate-btn icon-lowopacity" profile-id="<?= $profile['Id'] ?>" title="Duplicate <?= $profile['Name'] ?> profile configuration" />
                    <input type="checkbox" class="child-checkbox lowopacity" checkbox-id="profile" checkbox-data-attribute="profile-id" profile-id="<?= $profile['Id'] ?>" title="Select profile" />
                </div>
            </div>

            <div class="profile-config-div hide margin-bottom-5 details-div" profile-id="<?= $profile['Id'] ?>">
                <form class="profile-config-form" profile-id="<?= $profile['Id'] ?>" autocomplete="off">
                    <h6 class="required margin-top-0">NAME</h6>
                    <input type="text" name="profile-name" value="<?= $profile['Name'] ?>" />

                    <h6>REPOSITORIES</h6>
                    <p class="note">Specify which repositories the host will have access to.</p>
                    <select name="profile-repos" multiple>
                        <?php
                        /**
                         *  For each repo, we check if it's already present in the profile, if so it will be displayed as selected in the dropdown list, if not it will be available in the dropdown list
                         */
                        foreach ($reposList as $repo) :
                            if (in_array($repo['Id'], $profileReposMembersIds)) {
                                if ($repo['Package_type'] == 'rpm') {
                                    echo '<option value="' . $repo['Id'] . '" selected>' . $repo['Name'] . ' ❯ ' . $repo['Releasever'] . '</option>';
                                }
                                if ($repo['Package_type'] == 'deb') {
                                    echo '<option value="' . $repo['Id'] . '" selected>' . $repo['Name'] . ' ❯ ' . $repo['Dist'] . ' ❯ ' . $repo['Section'] . '</option>';
                                }
                            } else {
                                if ($repo['Package_type'] == 'rpm') {
                                    echo '<option value="' . $repo['Id'] . '">' . $repo['Name'] . ' ❯ ' . $repo['Releasever'] . '</option>';
                                }
                                if ($repo['Package_type'] == 'deb') {
                                    echo '<option value="' . $repo['Id'] . '">' . $repo['Name'] . ' ❯ ' . $repo['Dist'] . ' ❯ ' . $repo['Section'] . '</option>';
                                }
                            }
                        endforeach ?>
                    </select>

                    <h6>PACKAGE EXCLUSION</h6>
                    
                    <h6>EXCLUDE MAJOR VERSION</h6>
                    <p class="note">Specify which packages the host should exclude from updates if the update is a major version change. The pattern must match the whole package name, you can use <code>*</code> as a wildcard.<br>For example: <code>mysql*</code></p>
                    <select name="profile-exclude-major" multiple>
                        <?php
                        /**
                         *  For each package in this list, if it appears in $packageExcludeMajor then we display it as selected "selected"
                         */
                        foreach ($listPackages as $package) {
                            if (in_array($package, $packageExcludeMajor)) {
                                echo '<option value="' . $package . '" selected>' . $package . '</option>';
                            } else {
                                echo '<option value="' . $package . '">' . $package . '</option>';
                            }

                            /**
                             *  Do the same thing for this same package followed by a wildcard (ex: apache*)
                             */
                            if (in_array($package . '*', $packageExcludeMajor)) {
                                echo '<option value="' . $package . '*" selected>' . $package . '*</option>';
                            } else {
                                echo '<option value="' . $package . '*">' . $package . '*</option>';
                            }

                            /**
                             *  Legacy wildcard (ex: apache.*), only displayed if already selected
                             */
                            if (in_array($package . '.*', $packageExcludeMajor)) {
                                echo '<option value="' . $package . '.*" selected>' . $package . '.*</option>';
                            }
                        } ?>
                    </select>
                    
                    <h6>ALWAYS EXCLUDE</h6>
                    <p class="note">Specify which packages the host should exclude from updates (no matter the version). The pattern must match the whole package name, you can use <code>*</code> as a wildcard.<br>For example: <code>mysql*</code></p>
                    <select name="profile-exclude" multiple>
                        <?php
                        foreach ($listPackages as $package) {
                            if (in_array($package, $packageExclude)) {
                                echo '<option value="' . $package . '" selected>' . $package . '</option>';
                            } else {
                                echo '<option value="' . $package . '">' . $package . '</option>';
                            }

                            /**
                             *  Do the same thing for this same package followed by a wildcard (ex: apache*)
                             */
                            if (in_array($package . '*', $packageExclude)) {
                                echo '<option value="' . $package . '*" selected>' . $package . '*</option>';
                            } else {
                                echo '<option value="' . $package . '*">' . $package . '*</option>';
                            }

                            /**
                             *  Legacy wildcard (ex: apache.*), only displayed if already selected
                             */
                            if (in_array($package . '.*', $packageExclude)) {
                                echo '<option value="' . $package . '.*" selected>' . $package . '.*</option>';
                            }
                        } ?>
                    </select>

                    <h6>RELOAD SERVICES</h6>
                    <p class="note">Specify what services the host should reload after updates.</p>
                    <p class="note">You can conditionally reload a service from a package update by using the following syntax: <code>service_name:package_name</code></p>
                    <p class="note">e.g: reload httpd if any php package is updated: <code>httpd:php*</code></p>

                    <?php
                    /**
                     *  List of selectable services in the list of services to reload
                     *  Made from the list of pre-defined services in the database and merged with the list of services to reload configured for this profile (sometimes it can have some services with conditionnal package which are not saved in database, so we need to merge them to be able to display them in the dropdown list)
                     *  array_unique: Remove duplicates entries
                     *  array_filter: Remove empty values (in case $serviceReload is empty)
                     */
                    $servicesToReload = array_filter(array_unique(array_merge($services, $serviceReload))); ?>

                    <select name="profile-service-reload" multiple>
                        <?php
                        foreach ($servicesToReload as $service) {
                            if (in_array($service, $serviceReload)) {
                                echo '<option value="' . $service . '" selected>' . $service . '</option>';
                            } else {
                                echo '<option value="' . $service . '">' . $service . '</option>';
                            }
                        } ?>
                    </select>

                    <h6>RESTART SERVICES</h6>
                    <p class="note">Specify what services the host should restart after updates.</p>
                    <p class="note">You can conditionally restart a service from a package update by using the following syntax: <code>service_name:package_name</code></p>
                    <p class="note">e.g: restart httpd if any php package is updated: <code>httpd:php*</code></p>

                    <?php
                    /**
                     *  List of selectable services in the list of services to restart
                     *  Made from the list of pre-defined services in the database and merged with the list of services to restart configured for this profile (sometimes it can have some services with conditionnal package which are not saved in database, so we need to merge them to be able to display them in the dropdown list)
                     *  array_unique: Remove duplicates entries
                     *  array_filter: Remove empty values (in case $serviceRestart is empty)
                     */
                    $servicesToRestart = array_filter(array_unique(array_merge($services, $serviceRestart))); ?>

                    <select name="profile-service-restart" multiple>
                        <?php
                        foreach ($servicesToRestart as $service) {
                            if (in_array($service, $serviceRestart)) {
                                echo '<option value="' . $service . '" selected>' . $service . '</option>';
                            } else {
                                echo '<option value="' . $service . '">' . $service . '</option>';
                            }
                        } ?>
                    </select>

                    <h6>NOTES</h6>
                    <p class="note">Add any notes you want to keep about this profile.</p>
                    <textarea name="profile-notes" class="textarea-100 margin-bottom-10"><?= $profile['Notes'] ?></textarea>
                    
                    <button type="submit" class="btn-large-green">Save</button>
                </form>
            </div>
        </div>
        <?php
    endforeach ?>
    
    <script nonce="<?= \Controllers\App\Csp::nonce() ?>">
        $(document).ready(function() {
            myselect2.convert('select[name=profile-repos]', 'Select repositories', true);
            myselect2.convert('select[name=profile-exclude-major]', 'Select packages', true);
            myselect2.convert('select[name=profile-exclude]', 'Select packages', true);
            myselect2.convert('select[name=profile-service-restart]', 'Select services', true);
            myselect2.convert('select[name=profile-service-reload]', 'Select services', true);
        });
    </script>
    <?php
endif;

$content = ob_get_clean();
$slidePanelName = 'hosts/profiles';
$slidePanelTitle = 'MANAGE PROFILES';

include(ROOT . '/views/includes/slide-panel.inc.php');