<?php ob_start(); ?>

<div class="slide-panel-container" slide-panel="repos/sources/import">
    <div class="slide-panel">
        <img src="/assets/icons/close.svg" class="slide-panel-close-btn float-right lowopacity" slide-panel="repos/sources/import" title="Close" />

        <div class="slide-panel-reloadable-div" slide-panel="repos/sources/import">
            <h3>IMPORT SOURCE REPOSITORIES</h3>

            <form id="import-source-repos">
                <h6>IMPORT SOURCE REPOSITORIES LIST</h6>
                <p class="note">Import from predefined or custom source repositories lists. Source repositories with the same name are replaced.</p>
                <div class="flex align-item-center column-gap-5 lowopacity-cst">
                    <p class="note">- Predefined lists are public and can be found <a href="https://github.com/lbr38/repomanager/tree/main/www/templates/source-repositories" target="_blank" class="font-size-13"><b>here</b></a></p>
                    <img src="/assets/icons/external-link.svg" class="icon-small icon-np" />
                </div>
                <div class="flex align-item-center column-gap-5 lowopacity-cst">
                    <p class="note">- You can create your own custom lists and upload them. See documentation <a href="https://docs.repomanager.net/configuration/source-repositories/#create-custom-source-repositories-list" target="_blank" class="font-size-13"><b>here</b></a></p>
                    <img src="/assets/icons/external-link.svg" class="icon-small icon-np" />
                </div>

                <?php
                if (empty($predefinedLists) and empty($importableCustomLists)) : ?>
                    <p class="note">Nothing to import.</p>
                    <?php
                else : ?>
                    <select name="source-repos-list" multiple required>
                        <?php
                        // Custom lists (user made), only the valid ones: the invalid ones are listed below with their errors
                        if (!empty($importableCustomLists)) : ?>
                            <optgroup label="Your custom lists">
                                <?php
                                foreach ($importableCustomLists as $list) : ?>
                                    <option value="<?= htmlspecialchars($list['name']) ?>"><?= htmlspecialchars($list['description']) ?> (<?= $list['type'] ?>)</option>
                                    <?php
                                endforeach ?>
                            </optgroup>
                            <?php
                        endif;

                        // Predefined lists (github)
                        if (!empty($predefinedLists)) : ?>
                            <optgroup label="Predefined lists (github)">
                                <?php
                                foreach ($predefinedLists as $list) : ?>
                                    <option value="<?= htmlspecialchars($list['name']) ?>"><?= htmlspecialchars($list['description']) ?> (<?= $list['type'] ?>)</option>
                                    <?php
                                endforeach ?>
                            </optgroup>
                            <?php
                        endif ?>
                    </select>
                    <?php
                endif ?>

                <div class="flex column-gap-10 margin-top-15">
                    <button type="submit" class="btn-medium-green" title="Import source repositories">Import</button>

                    <!-- Upload of a custom list, sent on its own when a file is selected (not with the form) -->
                    <label class="btn-fit-tr" title="Upload a custom source repositories list">
                        Upload a custom list
                        <input type="file" id="source-repos-list-upload-input" class="hide" accept=".yml,.yaml" />
                    </label>
                </div>

                <!-- Errors of the last import, by list -->
                <div id="import-source-repos-result"></div>

                <!-- Errors of the last upload -->
                <div id="source-repos-list-upload-result"></div>
            </form>

            <h6 class="margin-top-40">YOUR CUSTOM LISTS</h6>
            <p class="note">The lists you uploaded (YAML file, <code>.yml</code> or <code>.yaml</code>, 1 MB max): uploading a file with the same name replaces its list. Deleting a list keeps the source repositories imported from it.</p>

            <?php
            if (empty($customLists)) : ?>
                <p class="note margin-top-15">No custom list yet.</p>
                <?php
            endif;

            if (!empty($customLists)) : ?>
                <div class="margin-top-15">
                    <?php
                    foreach ($customLists as $list) : ?>
                        <div class="table-container grid-fr-4-1 panel-list-item accent-<?= $listAccents[$list['type']] ?? 'blue' ?>">
                            <div>
                                <?php
                                // Valid list: its description, file and number of source repositories
                                if (empty($list['errors'])) : ?>
                                    <p class="wordbreakall"><?= htmlspecialchars($list['description']) ?></p>
                                    <p class="note wordbreakall"><?= htmlspecialchars($list['path']) ?> - <?= $list['count'] ?> source <?= $list['count'] > 1 ? 'repositories' : 'repository' ?></p>
                                    <?php
                                endif;

                                // Invalid list: its file and its errors (at most 10, all of them are displayed when uploading it)
                                if (!empty($list['errors'])) : ?>
                                    <p class="wordbreakall"><?= htmlspecialchars($list['path']) ?></p>
                                    <?php
                                    foreach (array_slice($list['errors'], 0, 10) as $error) : ?>
                                        <p class="font-size-13 margin-top-5">- <?= $error ?></p>
                                        <?php
                                    endforeach;

                                    if (count($list['errors']) > 10) : ?>
                                        <p class="note margin-top-5"><?= count($list['errors']) - 10 ?> more errors: upload the list to see all of them.</p>
                                        <?php
                                    endif;
                                endif ?>
                            </div>

                            <div class="flex align-item-center justify-end column-gap-10">
                                <?php
                                if (!empty($list['errors'])) : ?>
                                    <span class="label-red" title="This list cannot be imported, fix the errors and upload it again">Invalid</span>
                                    <?php
                                endif ?>
                                <img src="/assets/icons/delete.svg" class="icon-lowopacity source-repos-list-delete-btn" path="<?= htmlspecialchars($list['path']) ?>" title="Delete this list" />
                            </div>
                        </div>
                        <?php
                    endforeach ?>
                </div>
                <?php
            endif ?>

            <br><br>
        </div>

        <script nonce="<?= \Controllers\App\Csp::nonce() ?>">
            $(document).ready(function(){
                myselect2.convert('select[name="source-repos-list"]', 'Select list...');
            });
        </script>
    </div>
</div>
