<?php
require __DIR__ . '/lib.php'; require_login(true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $t = fn(string $k): string => trim((string)($_POST[$k] ?? ''));
  try {
    $a = $_POST['action'] ?? '';
    if ($a === 'sms_test') {
      $to = normalize_phone($t('phone'));
      if ($to === '') throw new RuntimeException('Enter a phone number.');
      send_sms($to, 'Test from ' . cfg('school_name') . ': SMS is working.');
      $p = cfg('sms')['provider'];
      flash($p === 'log' ? "Test mode: the SMS to $to was only written to storage/messages.log. Choose a real provider and save." : "SMS accepted by $p for $to. It should arrive in a few seconds.");
    } elseif ($a === 'email_test') {
      $to = $t('email');
      send_email($to, 'This is a test email from ' . cfg('school_name') . '. Email is working.', 'Test email');
      $m = cfg('email')['mode'];
      flash($m === 'log' ? "Test mode: the email to $to was only written to storage/messages.log. Choose SMTP and save." : "Email sent to $to using $m. Check the inbox and the spam folder.");
    } elseif ($a === 'net_test') {
      $m = cfg('email');
      $rows = net_diag($m['smtp_host'] ?: 'smtp.gmail.com', (int)$m['smtp_port']);
      $rows[] = https_diag('https://api.afromessage.com');
      $_SESSION['diag'] = $rows;
    } elseif ($a === 'save_sms') {
      $prov = $t('provider');
      if (!in_array($prov, ['log', 'afromessage', 'africastalking', 'twilio'], true)) throw new RuntimeException('Choose an SMS provider.');
      $p = ['provider'=>$prov, 'afromessage_sender'=>$t('afromessage_sender'), 'afromessage_identifier'=>$t('afromessage_identifier'),
            'at_username'=>$t('at_username'), 'at_sender'=>$t('at_sender'), 'twilio_sid'=>$t('twilio_sid'), 'twilio_from'=>$t('twilio_from')];
      foreach (['afromessage_token', 'at_api_key', 'twilio_token'] as $k) if ($t($k) !== '') $p[$k] = $t($k);
      $need = ['afromessage'=>'afromessage_token', 'africastalking'=>'at_api_key', 'twilio'=>'twilio_token'];
      $merged = array_replace(cfg('sms'), $p);
      if (isset($need[$prov]) && trim((string)$merged[$need[$prov]]) === '') throw new RuntimeException('Enter the key or token for ' . $prov . ' before saving.');
      save_settings(['sms'=>$p]);
      flash('SMS settings saved. Send a test SMS below.');
    } elseif ($a === 'save_email') {
      $mode = $t('mode');
      if (!in_array($mode, ['log', 'smtp', 'mail'], true)) throw new RuntimeException('Choose an email mode.');
      $from = $t('from');
      if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid From email address.');
      $port = (int)$t('smtp_port');
      if ($port < 1 || $port > 65535) throw new RuntimeException('Enter a valid SMTP port, for example 587.');
      $sec = in_array($t('smtp_secure'), ['tls', 'ssl', 'none'], true) ? $t('smtp_secure') : 'tls';
      if ($port === 465) $sec = 'ssl'; elseif ($port === 587) $sec = 'tls';
      $p = ['mode'=>$mode, 'from'=>$from, 'from_name'=>$t('from_name') ?: cfg('school_name'), 'smtp_host'=>$t('smtp_host'), 'smtp_port'=>$port, 'smtp_secure'=>$sec, 'smtp_user'=>$t('smtp_user')];
      if ($t('smtp_pass') !== '') $p['smtp_pass'] = stripos($p['smtp_host'], 'gmail') !== false ? str_replace(' ', '', $t('smtp_pass')) : $t('smtp_pass');
      if ($mode === 'smtp' && $p['smtp_host'] === '') throw new RuntimeException('Enter the SMTP host.');
      save_settings(['email'=>$p]);
      flash('Email settings saved. Send a test email below.');
    } elseif ($a === 'gen_key') {
      $k = bin2hex(random_bytes(24));
      save_settings(['device_key'=>$k]);
      flash('New device key saved. Put it in every reader that calls the API.');
    } elseif ($a === 'save_general') {
      $force = !empty($_POST['force_https']);
      if ($force && !is_https()) throw new RuntimeException('Open this page with https:// first, then turn on Force HTTPS. If https:// does not open, ask your hosting provider for an SSL certificate (many give one free).');
      $name = $t('school_name');
      if ($name === '') throw new RuntimeException('Enter the school name.');
      save_settings(['force_https'=>$force, 'school_name'=>$name]);
      flash('General settings saved.');
    }
  } catch (Throwable $ex) { flash('Failed: ' . $ex->getMessage(), true); }
  redirect('settings.php');
}

$sms = cfg('sms'); $mail = cfg('email');
$old = (int)db_val("SELECT COUNT(*) FROM notifications WHERE status='pending' AND created_at < ?", [date('Y-m-d H:i:s', time() - 600)]);
$checks = [
  ['PHP 8.1 or newer', PHP_VERSION_ID >= 80100, PHP_VERSION],
  ['PHP curl (needed for SMS)', extension_loaded('curl'), ''],
  ['PHP openssl (needed for SMTP TLS)', extension_loaded('openssl'), ''],
  ['PHP pdo_mysql, fileinfo, mbstring', extension_loaded('pdo_mysql') && extension_loaded('fileinfo') && extension_loaded('mbstring'), ''],
  ['Trusted CA certificates found (SMS and SMTP TLS)', ca_bundle() !== null || (string)ini_get('curl.cainfo') !== '', ca_bundle() ? 'Using ' . basename(ca_bundle()) : ''],
  ['uploads/ is writable', is_writable(__DIR__ . '/uploads'), ''],
  ['storage/ is writable', is_writable(__DIR__ . '/storage'), ''],
  ['HTTPS (camera and NFC need it)', is_https(), is_https() ? (cfg('force_https') ? 'Force HTTPS is on' : 'Tip: turn on Force HTTPS below') : 'Get an SSL certificate, open this page with https://, then turn on Force HTTPS below'],
  ['device_key was changed', device_key_ok(), device_key_ok() ? '' : 'Press "Generate new key" below'],
  ['SMS is real (not log mode)', $sms['provider'] !== 'log', 'provider: ' . $sms['provider'] . ($sms['provider'] === 'log' ? ' (fill the SMS form below)' : '')],
  ['Email is real (not log mode)', $mail['mode'] !== 'log', 'mode: ' . $mail['mode'] . ($mail['mode'] === 'log' ? ' (fill the Email form below)' : '')],
  ['Retry job is running (no message waiting over 10 min)', $old === 0, $old ? "$old waiting. Add the cron job from the README." : ''],
];
$has = fn($v) => $v !== '' ? 'saved (leave empty to keep)' : 'not set';
page_header('Settings and tests', 'settings.php'); ?>
<div class="card"><h2>System check</h2><table><tbody>
<?php foreach ($checks as [$label, $ok, $note]): ?>
<tr><td><?= e($label) ?></td><td><span class="pill <?= $ok ? 'in' : 'out' ?>"><?= $ok ? 'OK' : 'Fix' ?></span></td><td class="muted"><?= e($note) ?></td></tr>
<?php endforeach; ?></tbody></table></div>

<?php if (!empty($_SESSION['diag'])): ?><div class="card"><h2>Network test result</h2><table><tbody>
<?php foreach ($_SESSION['diag'] as [$l, $ok, $n]): ?><tr><td><?= e($l) ?></td><td><span class="pill <?= $ok ? 'in' : 'out' ?>"><?= $ok ? 'OK' : 'Fail' ?></span></td><td class="muted"><?= e($n) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php unset($_SESSION['diag']); endif; ?>

<form method="post" class="card"><h2>SMS provider</h2><?= csrf_field() ?><input type="hidden" name="action" value="save_sms">
<label>Provider<select name="provider"><?php foreach (['log'=>'Test mode (sends nothing)', 'afromessage'=>'AfroMessage (Ethiopia)', 'africastalking'=>"Africa's Talking", 'twilio'=>'Twilio'] as $k => $l): ?>
<option value="<?= $k ?>"<?= $sms['provider'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
<fieldset><legend>AfroMessage</legend><p class="muted">Copy the Sender name and the Identifier ID exactly from your AfroMessage dashboard. Leave one box empty if you only have the other. A wrong value in either box gives an "invalid sender" error.</p><div class="grid">
<label>API token<input type="password" name="afromessage_token" autocomplete="new-password" placeholder="<?= e($has((string)$sms['afromessage_token'])) ?>"></label>
<label>Sender name (approved by AfroMessage)<input name="afromessage_sender" value="<?= e($sms['afromessage_sender']) ?>"></label>
<label>Identifier ID (optional)<input name="afromessage_identifier" value="<?= e($sms['afromessage_identifier']) ?>"></label></div></fieldset>
<fieldset><legend>Africa's Talking</legend><div class="grid">
<label>Username<input name="at_username" value="<?= e($sms['at_username']) ?>"></label>
<label>API key<input type="password" name="at_api_key" autocomplete="new-password" placeholder="<?= e($has((string)$sms['at_api_key'])) ?>"></label>
<label>Sender ID (optional)<input name="at_sender" value="<?= e($sms['at_sender']) ?>"></label></div></fieldset>
<fieldset><legend>Twilio</legend><div class="grid">
<label>Account SID<input name="twilio_sid" value="<?= e($sms['twilio_sid']) ?>"></label>
<label>Auth token<input type="password" name="twilio_token" autocomplete="new-password" placeholder="<?= e($has((string)$sms['twilio_token'])) ?>"></label>
<label>From number<input name="twilio_from" value="<?= e($sms['twilio_from']) ?>"></label></div></fieldset>
<p><button>Save SMS settings</button></p></form>

<form method="post" class="card"><h2>Email</h2><?= csrf_field() ?><input type="hidden" name="action" value="save_email">
<div class="grid">
<label>Mode<select name="mode"><?php foreach (['log'=>'Test mode (sends nothing)', 'smtp'=>'SMTP (recommended)', 'mail'=>'PHP mail()'] as $k => $l): ?>
<option value="<?= $k ?>"<?= $mail['mode'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
<label>From address<input type="email" name="from" required value="<?= e($mail['from']) ?>"></label>
<label>From name<input name="from_name" value="<?= e($mail['from_name']) ?>"></label>
<label>SMTP host<input name="smtp_host" value="<?= e($mail['smtp_host']) ?>" placeholder="smtp.gmail.com"></label>
<label>SMTP port<input name="smtp_port" type="number" value="<?= (int)$mail['smtp_port'] ?>"></label>
<label>Security<select name="smtp_secure"><?php foreach (['tls'=>'TLS (port 587)', 'ssl'=>'SSL (port 465)', 'none'=>'None'] as $k => $l): ?>
<option value="<?= $k ?>"<?= $mail['smtp_secure'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
<label>SMTP username<input name="smtp_user" autocomplete="off" value="<?= e($mail['smtp_user']) ?>"></label>
<label>SMTP password (Gmail: App Password)<input type="password" name="smtp_pass" autocomplete="new-password" placeholder="<?= e($has((string)$mail['smtp_pass'])) ?>"></label></div>
<p><button>Save email settings</button></p></form>

<form method="post" class="card"><h2>Security and general</h2><?= csrf_field() ?><input type="hidden" name="action" value="save_general">
<div class="grid"><label>School name<input name="school_name" required value="<?= e(cfg('school_name')) ?>"></label></div>
<label class="inline"><input type="checkbox" name="force_https" value="1"<?= cfg('force_https') ? ' checked' : '' ?>> Force HTTPS (turn on only after https:// opens this page)</label>
<p><button>Save</button></p>
<h2>Reader key</h2>
<p class="muted">RFID or NFC readers send this key in the <code>X-Device-Key</code> header. Without a strong key the reader API is switched off.</p>
<?php if (device_key_ok()): ?><label>Current key<input readonly value="<?= e(cfg('device_key')) ?>" onclick="this.select()"></label><?php endif; ?>
</form>
<form method="post" class="card row"><?= csrf_field() ?><input type="hidden" name="action" value="gen_key"><button><?= device_key_ok() ? 'Generate a new key (old key stops working)' : 'Generate key' ?></button></form>

<div class="card"><h2>Send a test</h2>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="sms_test">
<label>Phone number<input name="phone" placeholder="0911 000 000" required></label><button>Send test SMS</button></form>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="email_test">
<label>Email address<input type="email" name="email" required></label><button>Send test email</button></form>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="net_test"><button>Network test (mail server and SMS provider)</button></form>
<p class="muted">If a test fails, the exact error from the provider or mail server is shown at the top of the page.</p></div>
<?php page_footer();
