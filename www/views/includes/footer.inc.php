<footer>
    <div class="flex align-item-center flex-wrap column-gap-20 row-gap-10">
        <div class="flex align-item-center column-gap-5 max-width-fit mediumopacity">
            <img src="/assets/icons/file.svg" class="icon-np" />
            <a target="_blank" rel="noopener noreferrer" href="https://docs.repomanager.net">
                <p>Documentation</p>
            </a>
        </div>

        <div class="flex align-item-center column-gap-5 max-width-fit mediumopacity">
            <img src="/assets/icons/chatbubble.svg" class="icon-np" />
            <a target="_blank" rel="noopener noreferrer" href="https://discord.gg/xuNxGv9U9">
                <p>Discord</p>
            </a>
        </div>

        <div class="flex align-item-center column-gap-5 max-width-fit mediumopacity">
            <img src="/assets/icons/at-circle.svg" class="icon-np" />
            <a href="mailto:repomanager@protonmail.com">
                <p>Contact</p>
            </a>
        </div>

        <div class="flex align-item-center column-gap-5 max-width-fit mediumopacity">
            <img src="/assets/icons/github.svg" class="icon-np" />
            <a target="_blank" rel="noopener noreferrer" href="https://github.com/lbr38/repomanager">
                <p>GitHub</p>
            </a>
        </div>
    </div>

    <div class="flex align-item-center column-gap-20 mediumopacity-cst">
        <p>Version <?= VERSION ?></p>
        <p><a href='https://github.com/lbr38/repomanager'>Star me on GitHub ⭐</a></p>
    </div>
</footer>

<script src="/resources/js/functions.js?<?= VERSION ?>"></script>
<script src="/resources/js/general.js?<?= VERSION ?>"></script>
<script src="/resources/js/user.js?<?= VERSION ?>"></script>
<script src="/resources/js/notification.js?<?= VERSION ?>"></script>
<script src="/resources/js/events/checkbox.js?<?= VERSION ?>"></script>
<script src="/resources/js/events/tooltip.js?<?= VERSION ?>"></script>
<script src="/resources/js/events/toggle.js?<?= VERSION ?>"></script>

<!-- Import some classes -->
<script src="/resources/js/classes/Layout.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Container.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Table.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Panel.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Cookie.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Permission/Repo.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Permission/Mirror.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Permission/Tasks.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Alert.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/ConfirmBox.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Checkbox.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Modal.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Tooltip.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Select2.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/DateRangePicker.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/SessionStorage.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/EChart.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/KPICard.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/System.js?<?= VERSION ?>"></script>

<script nonce="<?= \Controllers\App\Csp::nonce() ?>">
    const mylayout = new Layout();
    const mycontainer = new Container();
    const mytable = new Table();
    const mypanel = new Panel();
    const mycookie = new Cookie();
    const myrepopermission = new RepoPermission();
    const mymirrorpermission = new MirrorPermission();
    const mytaskpermission = new TaskPermission();
    const myalert = new Alert();
    const myconfirmbox = new ConfirmBox();
    const mycheckbox = new Checkbox();
    const mymodal = new Modal();
    const mytooltip = new Tooltip();
    const myselect2 = new Select2();
    const mydaterangepicker = new DateRangePicker();
    const mysessionstorage = new SessionStorage();
    const mysystem = new System();
</script>

<script nonce="<?= \Controllers\App\Csp::nonce() ?>">
<?php
// Store each environment and its colors in browser localStorage for later use
if (!empty(ENVS)) {
    foreach (ENVS as $env) {
        $name = $env['Name'];
        $background = $env['Color'];
        $color = \Controllers\Utils\Generate\Html\Color::contrastingText($background); ?>

        localStorage.setItem("env/<?= $name ?>", "{\"background\":\"<?= $background ?>\",\"color\":\"<?= $color ?>\"}");
        <?php
    }
} ?>
</script>

<?php
// Additional JS classes and files to load, depending on the current page
if (__ACTUAL_URI__[1] == '') {
    $jsClasses = [
        'Repo',
        'Search',
        'Repo/RepoSearch',
        'ScheduledTask'
    ];

    $jsFiles = [
        'repo',
        'task',
        'source',
        'events/repo/source/distribution',
        'events/repo/source/component',
        'events/repo/source/releasever',
        'events/repo/source/arch',
        'events/repo/source/keys',
        'events/repo/source/signing-keys',
        'events/repo/source/source',
        'events/repo/list',
        'events/repo/preferences',
        'events/repo/env',
        'events/repo/edit',
        'events/repo/install',
        'events/repo/group',
        'events/group/icon',
        'events/repo/scheduled-task',
        'events/mirror/actions',
        'events/task/stop'
    ];
}
if (__ACTUAL_URI__[1] == 'hosts' or __ACTUAL_URI__[1] == 'host') {
    $jsClasses = [
        'Host',
        'Search',
        'Host/HostSearch'
    ];

    $jsFiles =[
        'host',
        'events/hosts/profile/actions',
        'events/hosts/settings',
        'events/hosts/layout',
        'events/host/actions',
        'events/host/summary',
        'events/host/edit',
        'events/group/icon',
        'events/task/stop'
    ];
}
if (in_array(__ACTUAL_URI__[1], ['cves', 'cve'])) {
    $jsFiles = [
        'cve'
    ];
}
if (__ACTUAL_URI__[1] == 'snapshot') {
    $jsClasses = [
        'Repo',
        'Snapshot'
    ];

    $jsFiles = [
        'events/snapshot/browse',
        'events/task/stop'
    ];
}
if (__ACTUAL_URI__[1] == 'repository') {
    $jsFiles = [
        'events/stats/input',
        'events/task/stop'
    ];
}
if (__ACTUAL_URI__[1] == 'settings') {
    $jsClasses = [
        'Environment'
    ];

    $jsFiles = [
        'events/settings/environment',
        'events/settings/user',
        'events/settings/debug-mode',
        'events/task/stop',
        'settings'
    ];
}
if (in_array(__ACTUAL_URI__[1], ['tasks', 'task'])) {
    $jsFiles = [
        'functions/task',
        'events/task/actions',
        'events/task/stop',
        'task'
    ];
}
if (__ACTUAL_URI__[1] == 'task') {
    $jsClasses = [
        'TaskLog'
    ];

    $jsFiles[] = 'events/task/log';
}
if (__ACTUAL_URI__[1] == 'history') {
    $jsFiles = [
        'events/history/actions',
        'events/task/stop'
    ];
}
if (__ACTUAL_URI__[1] == 'status') {
    $jsFiles = [
        'events/status/service'
    ];
}

// Load additional JS classes
if (!empty($jsClasses)) {
    foreach ($jsClasses as $class) {
        if (is_file(ROOT . '/public/resources/js/classes/' . $class . '.js')) {
            echo '<script src="/resources/js/classes/' . $class . '.js?' . VERSION . '"></script>';
        }
    }
} ?>

<script nonce="<?= \Controllers\App\Csp::nonce() ?>">
    <?php
    if (!empty($jsClasses)) {
        foreach ($jsClasses as $class) {
            $name = explode('/', $class);
            $name = end($name);
            echo 'const my' . strtolower(str_replace('/', '', $class)) . ' = new ' . $name . "();\n";
        }
    } ?>
</script>

<?php
// Load additional JS files
if (!empty($jsFiles)) {
    foreach ($jsFiles as $file) {
        if (is_file(ROOT . '/public/resources/js/' . $file . '.js')) {
            echo '<script src="/resources/js/' . $file . '.js?' . VERSION . '"></script>';
        }
    }
} ?>
