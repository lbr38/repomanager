<?php
/**
 *  Icon picker of a group edit form, common to the repositories and hosts groups panels
 *  Requires: $group (the group being edited), $groupType ('repo' or 'host'), $groupIcons (icons library), $groupIconsUsage (icon => groups using it)
 */
use \Controllers\Group\Icon;

$selectedIcon = Icon::exists($group['Icon'] ?? null) ? $group['Icon'] : ''; ?>

<h6>ICON</h6>
<p class="note">Select an icon or add your own: PNG, JPEG, GIF or WEBP image, 1 MB max. Click on <b>+</b> or drop the image here. It is fitted into a <?= Icon::SIZE ?>x<?= Icon::SIZE ?> square, without cropping.</p>

<div class="group-icon-picker margin-top-5" group-type="<?= $groupType ?>">
    <input type="hidden" class="group-icon-input" value="<?= $selectedIcon ?>" />

    <div class="group-icon-choice<?= $selectedIcon == '' ? ' selected' : '' ?>" icon="" title="Default icon">
        <img src="<?= Icon::DEFAULT_ICON ?>" class="lowopacity-cst" alt="" />
    </div>

    <?php
    foreach ($groupIcons as $icon) :
        $usedBy = $groupIconsUsage[$icon] ?? []; ?>

        <div class="group-icon-choice<?= $selectedIcon == $icon ? ' selected' : '' ?>" icon="<?= $icon ?>" used-by="<?= count($usedBy) ?>" title="<?= empty($usedBy) ? 'Not used' : htmlspecialchars('Used by: ' . implode(', ', $usedBy)) ?>">
            <img src="/group-icon/<?= $icon ?>" alt="" />
            <img src="/assets/icons/close.svg" class="group-icon-delete-btn" title="Delete this icon" alt="" />
        </div>
        <?php
    endforeach ?>

    <label class="group-icon-upload-btn" title="Add an icon">
        <img src="/assets/icons/plus.svg" alt="" />
        <input type="file" class="hide" accept="<?= implode(',', Icon::MIME_TYPES) ?>" max-size="<?= Icon::MAX_SIZE ?>" />
    </label>
</div>
