<?php
// Report of the vulnerabilities of the hosts, daily or weekly (see Controllers\Cve\Scan\Report::send())
// $dateTime: date of the report, $previousDateTime: date of the record it is compared with (empty if none)
// $period: day or week (period of the report, the next reports are compared with the previous one)
// $trend: decreasing, increasing or stable (number of vulnerabilities of all the hosts since the record compared, empty if none)
// $summary, $previousSummary: vulnerabilities of all the hosts as on the vulnerabilities page (Hosts scanned, Vulnerable_hosts,
// Critical, High, Total, Fixable), the previous ones are empty if there is no record to compare with
// $hosts: the most vulnerable hosts (Id, Hostname, Counts by severity, Previous counts or null if the host was not scanned at the
// time of the record compared, Fixable, Updatable, Reboot, Outdated: date of the last packages inventory if it is older than
// $outdatedDays days, empty otherwise), $more: number of vulnerable hosts not listed
// $fixedHosts: hostnames of the hosts not vulnerable anymore since the record compared, $notScanned: hostnames of the hosts not
// scanned, by reason, $outdatedHosts: hosts scanned whose last packages inventory is older than $outdatedDays days (Hostname, Date)
$url = __SERVER_PROTOCOL__ . '://' . htmlspecialchars(WWW_HOSTNAME, ENT_QUOTES, 'UTF-8');
$escape = fn (string $value) => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$count = fn (int $number, string $singular, string $plural) => $number . ' ' . ($number == 1 ? $singular : $plural);
$trends = ['decreasing' => ['Decreasing', '#15bf7f'], 'increasing' => ['Increasing', '#F32F63'], 'stable' => ['Stable', '#8A99AA']];
$paragraphStyle = 'margin:20px 0 0 0;font-family:' . $font . ';font-size:14px;line-height:22px;color:#c0d0e2;';

// Change since the previous report: an increase in red, a decrease in green (grey if neutral), nothing if unchanged or unknown
$change = function (int $value, int|null $previous, bool $neutral = false, bool $arrow = true) : string {
    if ($previous === null or $value == $previous) {
        return '';
    }

    $difference = $value - $previous;
    $color = $neutral ? '#8A99AA' : ($difference > 0 ? '#F32F63' : '#15bf7f');
    $text = ($difference > 0 ? '+' : '&minus;') . abs($difference);

    if (!$arrow) {
        return ' <span style="color:' . $color . ';white-space:nowrap;">(' . $text . ')</span>';
    }

    return ' <span style="color:' . $color . ';white-space:nowrap;">' . ($difference > 0 ? '&#9650;' : '&#9660;') . '&nbsp;' . $text . '</span>';
};

// Previous values of the summary, null if there is no previous report
$previous = [];

foreach (['Vulnerable_hosts', 'Critical', 'High', 'Total', 'Fixable'] as $key) {
    $previous[$key] = isset($previousSummary[$key]) ? (int) $previousSummary[$key] : null;
}

if ($trend === '') {
    $intro = 'Vulnerabilities of the hosts on ' . $dateTime . '. This is the first report: the next ones will be compared with the previous ' . $period . '.';
} else {
    $difference = abs($summary['Total'] - $previousSummary['Total']);
    $intro = 'Vulnerabilities of the hosts on ' . $dateTime . '. ' . match ($trend) {
        'decreasing' => 'Their number is decreasing: ' . $difference . ' fewer than on ' . $previousDateTime . '.',
        'increasing' => 'Their number is increasing: ' . $difference . ' more than on ' . $previousDateTime . '.',
        default      => 'Their number is stable since ' . $previousDateTime . '.'
    };
}

// Vulnerabilities of all the hosts, as on the vulnerabilities page
$summaryRows = [
    'Vulnerable hosts' => $summary['Vulnerable_hosts'] . ' <span style="font-weight:normal;color:#c0d0e2;">of ' . $count($summary['Hosts'], 'host', 'hosts') . ' scanned</span>' . $change($summary['Vulnerable_hosts'], $previous['Vulnerable_hosts']),
    'Critical'         => $summary['Critical'] . $change($summary['Critical'], $previous['Critical']),
    'High'             => $summary['High'] . $change($summary['High'], $previous['High']),
    'All severities'   => $summary['Total'] . $change($summary['Total'], $previous['Total']),
    'Fix available'    => $summary['Fixable'] . $change($summary['Fixable'], $previous['Fixable'], true)
];

// Vulnerabilities of each host
$hostsRows = [];

foreach ($hosts as $host) {
    $label = '<a href="' . $url . '/host/' . (int) $host['Id'] . '" target="_blank" style="color:#15bf7f;text-decoration:none;word-break:break-word;">' . $escape($host['Hostname']) . '</a>';
    $total = array_sum($host['Counts']);
    $value = $count($total, 'vulnerability', 'vulnerabilities') . $change($total, $host['Previous'] === null ? null : array_sum($host['Previous']));

    if ($host['Previous'] === null and !empty($previousSummary)) {
        $value .= ' <span style="font-weight:normal;color:#8A99AA;">(new since ' . $previousDateTime . ')</span>';
    }

    $severities = [];

    // A severity and its change are kept on the same line
    foreach ($host['Counts'] as $severity => $number) {
        if ($number > 0 or ($host['Previous'][$severity] ?? 0) > 0) {
            $severities[] = '<span style="white-space:nowrap;">' . $number . ' ' . strtolower($severity) . $change($number, $host['Previous'][$severity] ?? null, false, false) . '</span>';
        }
    }

    $fixes = [$host['Fixable'] . ' with a fix available'];

    if ($host['Updatable'] > 0) {
        $fixes[] = $host['Updatable'] . ' fixed by the updates available';
    }

    if ($host['Reboot'] > 0) {
        $fixes[] = $host['Reboot'] . ' fixed by a reboot';
    }

    $value .= '<br><span style="font-weight:normal;color:#c0d0e2;">' . implode(', ', $severities) . '</span>';
    $value .= '<br><span style="font-weight:normal;color:#8A99AA;">' . implode(', ', $fixes) . '</span>';

    if ($host['Outdated'] !== '') {
        $value .= '<br><span style="font-weight:normal;color:#ffb536;">Last packages inventory on ' . $host['Outdated'] . ': the vulnerabilities may be outdated</span>';
    }

    $hostsRows[$label] = $value;
}
?>
<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">
    <tr>
        <td align="left" valign="middle" style="padding:0;">
            <table role="presentation" border="0" cellpadding="0" cellspacing="0">
                <tr>
                    <td style="padding:0 0 6px 0;border-bottom:2px solid #15bf7f;font-family:<?= $font ?>;font-size:18px;line-height:24px;font-weight:bold;letter-spacing:0.5px;text-transform:uppercase;color:#ffffff;">Vulnerability report</td>
                </tr>
            </table>
        </td>
        <?php if ($trend !== '') : ?>
            <td align="right" valign="middle" style="padding:0 0 0 12px;">
                <span style="display:inline-block;padding:4px 12px;border:1.5px solid <?= $trends[$trend][1] ?>;border-radius:20px;font-family:<?= $font ?>;font-size:12px;line-height:16px;font-weight:bold;color:<?= $trends[$trend][1] ?>;white-space:nowrap;"><?= $trends[$trend][0] ?></span>
            </td>
        <?php endif ?>
    </tr>
</table>

<p style="margin:20px 0 24px 0;font-family:<?= $font ?>;font-size:14px;line-height:22px;color:#c0d0e2;"><?= $intro ?></p>

<?= \Controllers\Mail::render('details', ['rows' => $summaryRows]) ?>

<p style="margin:28px 0 12px 0;font-family:<?= $font ?>;font-size:12px;line-height:16px;font-weight:bold;letter-spacing:0.5px;text-transform:uppercase;color:#8A99AA;">Vulnerable hosts</p>

<?php if (empty($hostsRows)) : ?>
    <p style="margin:0;font-family:<?= $font ?>;font-size:14px;line-height:22px;color:#c0d0e2;">No known vulnerability on the hosts scanned.</p>
<?php else : ?>
    <?= \Controllers\Mail::render('details', ['rows' => $hostsRows]) ?>
<?php endif ?>

<?php if ($more > 0) : ?>
    <p style="<?= $paragraphStyle ?>">And <?= $count($more, 'more vulnerable host', 'more vulnerable hosts') ?>: see the <a href="<?= $url ?>/hosts" target="_blank" style="color:#15bf7f;text-decoration:none;">hosts list</a>.</p>
<?php endif ?>

<?php if (!empty($fixedHosts)) : ?>
    <p style="<?= $paragraphStyle ?>">Not vulnerable anymore since <?= $previousDateTime ?>: <?= $escape(implode(', ', $fixedHosts)) ?>.</p>
<?php endif ?>

<?php if (!empty($outdatedHosts)) : ?>
    <p style="<?= $paragraphStyle ?>"><?= $count(count($outdatedHosts), 'host has', 'hosts have') ?> not sent their packages inventory for more than <?= $outdatedDays ?> days, their vulnerabilities may be outdated (e.g. agent or host stopped): <?= implode(', ', array_map(fn ($host) => $escape($host['Hostname']) . ' (last on ' . $host['Date'] . ')', array_slice($outdatedHosts, 0, 10))) . (count($outdatedHosts) > 10 ? ' and ' . (count($outdatedHosts) - 10) . ' more' : '') ?>.</p>
<?php endif ?>

<?php foreach ($notScanned as $reason => $hostnames) : ?>
    <p style="<?= $paragraphStyle ?>"><?= $count(count($hostnames), 'host', 'hosts') ?> not scanned, <?= $escape($reason) ?>: <?= $escape(implode(', ', array_slice($hostnames, 0, 10))) . (count($hostnames) > 10 ? ' and ' . (count($hostnames) - 10) . ' more' : '') ?>.</p>
<?php endforeach ?>
