<?php
defined('_JEXEC') or die;

use Joomla\CMS\Router\Route;

$configFile = JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/config.json';
$logFile = JPATH_ADMINISTRATOR . '/components/com_joomla2webdav/last.log';

$config = file_exists($configFile) ? (json_decode((string) file_get_contents($configFile), true) ?: []) : [];

$lastTimestamp = (int)($config['last_success_timestamp'] ?? 0);
$lastSuccess = (string)($config['last_success_at'] ?? '');

if ($lastTimestamp <= 0 && file_exists($logFile)) {
    $log = (string) file_get_contents($logFile);
    if (preg_match('/Finished:\s*(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})/', $log, $m)) {
        $lastSuccess = $m[1];
        $lastTimestamp = strtotime($lastSuccess) ?: 0;
    }
}

$ageSeconds = $lastTimestamp > 0 ? time() - $lastTimestamp : null;
$threshold = 26 * 3600;
$isOk = $ageSeconds !== null && $ageSeconds <= $threshold;

function j2wd_status_age(?int $seconds): string
{
    if ($seconds === null) {
        return 'unknown';
    }

    if ($seconds < 3600) {
        return max(0, (int) floor($seconds / 60)) . ' minutes';
    }

    if ($seconds < 86400) {
        return round($seconds / 3600, 1) . ' hours';
    }

    return round($seconds / 86400, 1) . ' days';
}

$statusText = $isOk ? 'OK' : 'OUTDATED';
$border = $isOk ? '#2f9e44' : '#c92a2a';
$background = $isOk ? '#2f9e44' : '#c92a2a';
$ageText = j2wd_status_age($ageSeconds);
$componentUrl = Route::_('index.php?option=com_joomla2webdav');
?>
<div class="card" style="border:1px solid <?php echo $border; ?>;">
    <div class="card-body">
        <div style="display:flex; gap:16px; align-items:stretch;">
            <div style="background:<?php echo $background; ?>; color:#fff; padding:18px; min-width:180px; border-radius:6px;">
                <div style="font-size:14px; font-weight:600;">Backup status</div>
                <div style="font-size:30px; font-weight:700; line-height:1.2;"><?php echo htmlspecialchars($statusText); ?></div>
            </div>

            <div style="flex:1;">
                <div><strong>Last backup</strong></div>
                <div><?php echo $lastSuccess !== '' ? htmlspecialchars($lastSuccess) : 'No successful backup recorded'; ?></div>

                <div style="margin-top:10px;"><strong>Age</strong></div>
                <div style="color:<?php echo $border; ?>; font-weight:700;"><?php echo htmlspecialchars($ageText); ?></div>

                <div style="margin-top:10px;">
                    <?php if ($isOk): ?>
                        Backup is younger than 26 hours.
                    <?php else: ?>
                        Backup is older than 26 hours or missing.
                    <?php endif; ?>
                </div>

                <div style="margin-top:14px;">
                    <a class="btn btn-primary" href="<?php echo $componentUrl; ?>">Open Joomla2WebDAV</a>
                </div>
            </div>
        </div>
    </div>
</div>
