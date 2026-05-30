<?php defined('_JEXEC') or die; ?>

<div class="container-fluid">
    <h1>Joomla2WebDAV</h1>
    <p>Creates Joomla file and database backups, splits large ZIP archives and uploads them via WebDAV.</p>

    <form method="post">
        <table class="table">
            <tr><td style="width:220px;">WebDAV URL</td><td><input type="text" name="base_url" style="width:100%;" placeholder="https://example.com/webdav" value="<?php echo htmlspecialchars($config['base_url'] ?? ''); ?>"></td></tr>
            <tr><td>Username</td><td><input type="text" name="username" style="width:100%;" value="<?php echo htmlspecialchars($config['username'] ?? ''); ?>"></td></tr>
            <tr><td>Password</td><td><input type="password" name="password" style="width:100%;" value="<?php echo htmlspecialchars($config['password'] ?? ''); ?>"></td></tr>
            <tr><td>Remote folder</td><td><input type="text" name="remote_dir" style="width:100%;" value="<?php echo htmlspecialchars($config['remote_dir'] ?? 'joomla-backups'); ?>"></td></tr>
            <tr><td>Split size</td><td><input type="number" name="split_mb" min="50" max="2048" value="<?php echo (int)($config['split_mb'] ?? 500); ?>"> MB</td></tr>
            <tr><td>Retention</td><td><input type="number" name="keep_backups" min="1" max="100" value="<?php echo (int)($config['keep_backups'] ?? 14); ?>"> backup sets</td></tr>
            <tr><td>Automatic backup</td><td><label><input type="checkbox" name="schedule_enabled" value="1" <?php echo !empty($config['schedule_enabled']) ? 'checked' : ''; ?>> Enable daily scheduled backup</label></td></tr>
            <tr><td>Backup time</td><td><input type="time" name="backup_time" value="<?php echo htmlspecialchars($config['backup_time'] ?? '03:00'); ?>"><div class="form-text">External cron should call the URL below every 2–5 minutes.</div></td></tr>
        </table>
        <button type="submit" class="btn btn-primary">Save configuration</button>
    </form>

    <hr>
    <h2>External Cron URL</h2>
    <p>Set up your hosting cron job to call this URL every 2–5 minutes:</p>
    <code><?php echo htmlspecialchars($cronUrl); ?></code>
    <p style="margin-top:10px;">Force-run test URL:</p>
    <code><?php echo htmlspecialchars($forceCronUrl); ?></code>
    <p style="margin-top:10px;">Last scheduled run: <strong><?php echo htmlspecialchars($config['last_scheduled_run'] ?? 'never'); ?></strong></p>

    <hr>
    <button id="j2wd-test" class="btn btn-secondary">Test WebDAV connection</button>
    <button id="j2wd-start" class="btn btn-success">Start backup</button>
    <button id="j2wd-cancel" class="btn btn-danger">Cancel backup</button>

    <h2 style="margin-top:20px;">Progress</h2>
    <div style="max-width:720px;background:#ddd;height:24px;border-radius:4px;overflow:hidden;"><div id="j2wd-bar" style="height:24px;width:0%;background:#198754;"></div></div>
    <p id="j2wd-status">Ready.</p>

    <h2>Last saved log</h2>
    <textarea readonly rows="14" style="width:100%;font-family:monospace;"><?php echo htmlspecialchars($lastLog); ?></textarea>
</div>

<script>
(function(){
    const tokenName = <?php echo json_encode($token); ?>;
    const baseUrl = 'index.php?option=com_joomla2webdav&format=raw&' + tokenName + '=1';
    const bar = document.getElementById('j2wd-bar');
    const status = document.getElementById('j2wd-status');
    let running = false;

    function setProgress(progress, message) {
        bar.style.width = Math.max(0, Math.min(100, progress || 0)) + '%';
        status.textContent = message || '';
    }

    async function callTask(task) {
        const response = await fetch(baseUrl + '&task=' + encodeURIComponent(task) + '&_=' + Date.now(), {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                'Cache-Control': 'no-cache'
            }
        });

        const text = await response.text();

        try {
            return JSON.parse(text);
        } catch (e) {
            return {
                success: false,
                message: 'Invalid JSON response: ' + text.substring(0, 500)
            };
        }
    }

    async function loop() {
        if (!running) return;

        const result = await callTask('process');

        if (!result.success) {
            setProgress(0, 'Error: ' + result.message);
            running = false;
            return;
        }

        setProgress(result.progress, result.message);

        if (result.done) {
            running = false;
            return;
        }

        setTimeout(loop, 800);
    }

    document.getElementById('j2wd-test').addEventListener('click', async function(){
        setProgress(0, 'Testing WebDAV connection...');
        const result = await callTask('test');
        setProgress(result.success ? 100 : 0, result.message);
    });

    document.getElementById('j2wd-start').addEventListener('click', async function(){
        setProgress(0, 'Starting backup...');
        const result = await callTask('start');

        if (!result.success) {
            setProgress(0, 'Error: ' + result.message);
            return;
        }

        running = true;
        setProgress(result.progress, result.message);
        loop();
    });

    document.getElementById('j2wd-cancel').addEventListener('click', async function(){
        running = false;
        const result = await callTask('cancel');
        setProgress(result.progress, result.message);
    });
})();
</script>
