<?php
// New critical vulnerabilities found by the scan of the hosts packages (see Controllers\Cve\Scan\Scan::notify())
// $vulnerabilities: Id, Title, Hosts (hostnames), Fix (description of the fix state), $more: number of vulnerabilities not listed
$url = __SERVER_PROTOCOL__ . '://' . htmlspecialchars(WWW_HOSTNAME, ENT_QUOTES, 'UTF-8');
$total = count($vulnerabilities) + $more;
$rows = [];

foreach ($vulnerabilities as $vulnerability) {
    $label = '<a href="' . $url . '/cve/' . rawurlencode($vulnerability['Id']) . '" target="_blank" style="color:#15bf7f;text-decoration:none;">' . htmlspecialchars($vulnerability['Id'], ENT_QUOTES, 'UTF-8') . '</a>';

    $value = '';

    if ($vulnerability['Title'] !== '') {
        $value .= htmlspecialchars($vulnerability['Title'], ENT_QUOTES, 'UTF-8') . '<br>';
    }

    $value .= '<span style="font-weight:normal;color:#c0d0e2;">' . htmlspecialchars(implode(', ', $vulnerability['Hosts']), ENT_QUOTES, 'UTF-8') . '</span><br>';
    $value .= '<span style="font-weight:normal;color:#8A99AA;">' . htmlspecialchars($vulnerability['Fix'], ENT_QUOTES, 'UTF-8') . '</span>';

    $rows[$label] = $value;
}
?>
<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">
    <tr>
        <td align="left" valign="middle" style="padding:0;">
            <table role="presentation" border="0" cellpadding="0" cellspacing="0">
                <tr>
                    <td style="padding:0 0 6px 0;border-bottom:2px solid #15bf7f;font-family:<?= $font ?>;font-size:18px;line-height:24px;font-weight:bold;letter-spacing:0.5px;text-transform:uppercase;color:#ffffff;">Vulnerabilities</td>
                </tr>
            </table>
        </td>
        <td align="right" valign="middle" style="padding:0 0 0 12px;">
            <span style="display:inline-block;padding:4px 12px;border:1.5px solid #F32F63;border-radius:20px;font-family:<?= $font ?>;font-size:12px;line-height:16px;font-weight:bold;color:#F32F63;white-space:nowrap;">Critical</span>
        </td>
    </tr>
</table>

<p style="margin:20px 0 24px 0;font-family:<?= $font ?>;font-size:14px;line-height:22px;color:#c0d0e2;"><?= $total ?> critical vulnerabilit<?= $total > 1 ? 'ies' : 'y' ?> newly found on the hosts by the vulnerability scan.</p>

<?= \Controllers\Mail::render('details', ['rows' => $rows]) ?>

<?php if ($more > 0) : ?>
    <p style="margin:20px 0 0 0;font-family:<?= $font ?>;font-size:14px;line-height:22px;color:#c0d0e2;">And <?= $more ?> more: see all the vulnerabilities in the web interface.</p>
<?php endif ?>
