{{-- Shared by the screen and the PDF. Plain markup (mPDF-safe). --}}
<h3>1. Before anything else</h3>
<ol>
    <li>Declare the incident; note the time. Stop further damage (isolate a compromised server; do not restore over evidence).</li>
    <li>Decide the restore point: newest good backup {{ $status['last'] ? $status['last']->number . ' (' . local_datetime($status['last']->started_at) . ')' : '— none recorded —' }}. Everything after it must be re-entered from paper/M-Pesa/bank statements.</li>
    <li>Fetch the <strong>BACKUP_KEY</strong> from its off-server copy. Without it encrypted backups cannot be opened.</li>
</ol>
<h3>2. Prepare a server</h3>
<ol>
    <li>Ubuntu with Nginx, PHP {{ PHP_MAJOR_VERSION }}.{{ PHP_MINOR_VERSION }} (sodium, mbstring, gd, zip, intl), MySQL {{ $status['last']?->manifest['mysql'] ?? '8' }}, Composer.</li>
    <li>Deploy the application code (same release as production), copy <code>.env</code> (APP_KEY must be the original — it decrypts ID and bank numbers in the database), set BACKUP_KEY.</li>
    <li><code>composer install --no-dev -o</code>; create an empty database <code>{{ $db }}</code> and its user.</li>
</ol>
<h3>3. Restore the database</h3>
<ol>
    <li>Copy <code>database.sql.gz.enc</code> of the chosen backup from <code>{{ $status['path'] }}/YYYY/MM/DD/BKP-…/</code> (or the off-site copy).</li>
    <li><code>php artisan backup:decrypt database.sql.gz.enc database.sql.gz</code> — fails loudly if the key is wrong or the file was altered.</li>
    <li><code>gunzip database.sql.gz</code> then <code>mysql --defaults-extra-file=~/.my.cnf {{ $db }} &lt; database.sql</code> (routines and triggers are included).</li>
    <li>Check: <code>php artisan stock:verify</code>, <code>php artisan audit:verify</code> — the stock ledger and audit hash chains must be intact.</li>
</ol>
<h3>4. Restore files</h3>
<ol>
    <li><code>php artisan backup:decrypt files.tar.gz.enc files.tar.gz</code></li>
    <li><code>tar -xzf files.tar.gz -C /path/to/app</code> (recreates <code>files/</code>), then <code>php artisan evidence:verify</code>.</li>
</ol>
<h3>5. Bring it back</h3>
<ol>
    <li><code>php artisan optimize:clear &amp;&amp; php artisan queue:restart</code>; start the scheduler cron and the queue worker.</li>
    <li>Point DNS / the M-Pesa and WhatsApp callback URLs at the new server if its address changed.</li>
    <li>Smoke test: sign in, open a customer, a quotation PDF, stock balances, the last payroll run.</li>
    <li>Take a fresh backup immediately; record this as a restore test (manual) with the measured time against RTO {{ $settings['rto_hours'] }} h.</li>
</ol>
<h3>6. Site notes</h3>
<div style="white-space:pre-line">{{ $settings['runbook'] ?: 'Not filled in yet — add contacts, server access, key location and off-site copy details under Backups → Policy.' }}</div>
