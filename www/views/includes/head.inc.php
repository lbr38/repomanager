<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <!-- To tell mobile browsers to adjust the width of the window to the width of the device's screen, and set the document scale to 100% of its intended size -->
    <meta name="viewport" content="width=device-width,initial-scale=1,user-scalable=yes">

    <!-- Favicon (a red dot is added by JS when tasks are running) -->
    <link rel="icon" href="/favicon.ico">

    <!-- CSS for all pages -->
    <link rel="stylesheet" type="text/css" href="/resources/styles/reset.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/normalize.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/common.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/layout.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/card.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/alert.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/icon.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/input.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/button.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/label.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/card.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/confirmbox.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/modal.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/tooltip.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/scrollbar.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/echart.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/daterangepicker.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/hide.css?<?= VERSION ?>">
    <link rel="stylesheet" type='text/css' href="/resources/styles/select2.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/main.css?<?= VERSION ?>">

    <!-- To tell mobile browsers to adjust the width of the window to the width of the device's screen, and set the document scale to 100% of its intended size -->
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <?php
    // Load additional CSS files depending on the current URI
    $additionalCss = [
        'tasks'    => 'tasks.css',
        'task'     => 'tasks.css',
        'snapshot' => 'snapshot.css',
        'stat'     => 'stats-hosts.css',
        'stats'    => 'stats-hosts.css',
        'hosts'    => 'stats-hosts.css',
        'host'     => 'stats-hosts.css',
        'cves'     => 'stats-hosts.css',
        'cve'      => 'stats-hosts.css',
        'settings' => 'settings.css',
        'history'  => 'history.css'
    ];

    foreach ($additionalCss as $uri => $css) {
        if (__ACTUAL_URI__[1] == $uri) {
            echo '<link rel="stylesheet" type="text/css" href="/resources/styles/' . $css . '?' . VERSION . '">';
        }
    } ?>

    <!-- Load pre JS -->
    <script type="text/javascript" src="/resources/js/pre/functions/global.js?<?= VERSION ?>"></script>
    <script type="text/javascript" src="/resources/js/pre/pre.js?<?= VERSION ?>"></script>
    <!-- jQuery -->
    <script type="text/javascript" src="/resources/js/libs/jquery-3.7.1.min.js?<?= VERSION ?>"></script>
    <!-- Select2 https://select2.org/ -->
    <script type="text/javascript" src="/resources/js/libs/select2.js?<?= VERSION ?>"></script>
    <!-- ECharts -->
    <script type="text/javascript" src="/resources/js/libs/echarts.min.js?<?= VERSION ?>"></script>
    <!-- Morhpdom -->
    <script type="text/javascript" src="/resources/js/libs/morphdom-umd.min.js?<?= VERSION ?>"></script>
    <!-- SortableJS https://github.com/SortableJS/Sortable -->
    <script type="text/javascript" src="/resources/js/libs/sortable.min.js?<?= VERSION ?>"></script>
    <!-- Moment & Daterangepicker -->
    <script type="text/javascript" src="/resources/js/libs/moment.min.js"></script>
    <script type="text/javascript" src="/resources/js/libs/daterangepicker.min.js"></script>
    <!-- App config files -->
    <script type="text/javascript" src="/resources/js/app/container.config.js?<?= VERSION ?>"></script>
    <script type="text/javascript" src="/resources/js/app/checkbox.config.js?<?= VERSION ?>"></script>

    <?php
    $title = 'Repomanager';

    if (__ACTUAL_URI__[1] == '') {
        $title .= ' - Repositories';
    } elseif (__ACTUAL_URI__[1] == 'task' and is_numeric(__ACTUAL_URI__[2] ?? '')) {
        // The task Id comes first, to tell apart the tabs when several tasks are opened
        $title = 'Task #' . (int) __ACTUAL_URI__[2] . ' - ' . $title;
    } elseif (in_array(__ACTUAL_URI__[1], ['tasks', 'task'])) {
        $title .= ' - Tasks';
    } elseif (__ACTUAL_URI__[1] == 'repository') {
        $title .= ' - Repository';
    } elseif (__ACTUAL_URI__[1] == 'snapshot') {
        $title .= ' - Snapshot';
    } elseif (in_array(__ACTUAL_URI__[1], ['hosts', 'host'])) {
        $title .= ' - Hosts';
    } elseif (__ACTUAL_URI__[1] == 'settings') {
        $title .= ' - Settings';
    } elseif (__ACTUAL_URI__[1] == 'history') {
        $title .= ' - History';
    } elseif (__ACTUAL_URI__[1] == 'status') {
        $title .= ' - Status';
    } ?>

    <title><?= $title ?></title>
</head>