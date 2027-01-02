<div class="task-step-toolbar">
    <input type="text" class="task-step-search" maxlength="200" autocomplete="off" placeholder="Search package" title="Search by package name, several words can be searched" />

    <?php
    /**
     *  Number of lines by result: the labels are clickable to only print the lines with a result, the active filter is highlighted
     *  and can be clicked again to be removed
     *  The label of the active filter is kept when the search finds none, so that the filter can still be removed
     */
    foreach ($filters as $name => $label) {
        $count = $results[$name] ?? 0;

        if ($count == 0 and $filter != $name) {
            continue;
        }

        echo '<span class="' . $label['class'] . ' label-medium task-step-filter-btn pointer' . (($filter != '' and $filter != $name) ? ' opacity-30' : '') . '" filter="' . $name . '" title="' . ($filter == $name ? 'Show all lines' : $label['title']) . '">' . $count . ' ' . $label['names'][$count > 1 ? 1 : 0] . '</span>';
    } ?>
</div>
