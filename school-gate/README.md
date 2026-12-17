# School gate: QR / NFC attendance with real SMS and email alerts

Requirements: PHP 8.1+ (pdo_mysql, curl, openssl, fileinfo, mbstring), MySQL 5.7+/MariaDB 10.3+, Apache (or Nginx with equivalent rules), HTTPS.

## Install
1. Upload the folder to your web server (for example `/var/www/html/school-gate`).
2. Import the database: `mysql -u root -p < schema.sql` (delete the two sample students afterwards).
3. Edit `config.php` for the database login. Everything else (school name, SMS, email, reader key, HTTPS) is set later from the **Settings** page and saved in `storage/settings.json`.
4. Make `uploads/` and `storage/` writable by the web server user.
5. Create the first admin: `php create_admin.php admin "A-strong-password"`.
6. Sign in at `/school-gate/login.php`, open **Settings** and fix every row marked "Fix".
7. Retry queue (cron, every minute): `* * * * * php /var/www/html/school-gate/cron_send.php`

## Real SMS
The easy way: sign in as admin > **Settings** > SMS provider, fill the form and save. (You can also set these in `config.php`.) Values: `sms.provider` and fill its keys:
- `afromessage` (Ethiopia, Ethio Telecom and Safaricom): API token from your AfroMessage dashboard, plus `afromessage_sender` (an approved sender name) and/or `afromessage_identifier`.
- `africastalking`: username, API key, optional sender ID.
- `twilio`: account SID, auth token, and a Twilio number.
Numbers like `0911223344` are saved as `+251911223344`.

## Real email
Use **Settings** > Email, or set in `config.php`: `email.mode` to `smtp` and fill `smtp_host`, `smtp_port`, `smtp_secure`, `smtp_user`, `smtp_pass`, and `from`.
- Gmail: `smtp.gmail.com`, port `587`, `tls`, your address, and an App Password (turn on 2-step verification first).
- Your hosting's mail server: use the host, port and mailbox details from your hosting panel. `from` should be an address on your own domain so messages do not land in spam.
`mail` (PHP mail()) is also available but many hosts block it.

## Test before going live
Sign in as admin > **Settings**. Send a test SMS and a test email. A failure shows the exact error from the provider or mail server. While a mode is `log`, nothing is really sent: messages go to `storage/messages.log`.

## How sending works
The gate gets its answer first, then messages are sent in the background. Anything that fails (no network, provider error) stays in the queue and is retried by `cron_send.php` up to `max_attempts` times. See the **Messages** page.

## QR and NFC
- Camera QR: Gate page > QR camera (HTTPS or localhost required). Print cards from **ID cards**.
- NFC: each card or tag must carry the student ID. Two ways:
  1. Easy: on the Students form press **Tap NFC card to fill ID**, tap the blank card, then save. The card's serial number becomes the student ID.
  2. Or write the student ID onto the tag as a text record with an NFC writer app. The text record is used when present.
- NFC works on the Gate page in the Android APK and in Chrome on Android. Turn on NFC in Android settings.
- USB QR scanners and USB RFID readers type into the Gate ID box. ESP32 or Raspberry Pi readers can call the API:
  `curl -X POST https://your-school.example/school-gate/api/scan.php -H "X-Device-Key: YOUR_KEY" -H "Content-Type: application/json" -d '{"code":"STU-1001","device":"main-gate"}'`

## Android app
- Quick: in Chrome on Android open the site and tap **Install app**.
- APK: use the GitHub Actions workflow (`.github/workflows/main.yml`). Add a repository variable `APP_URL` (for example `https://your-school.example/school-gate/gate.php`), run the workflow, and download `school-gate-debug-apk` from the run. The APK has the camera and a native NFC reader built in.

## Privacy
Student photos and phone numbers are personal data. Get parent consent, restrict access to staff, use HTTPS, back up the database, and remove old records according to your school policy.

## HTTPS
The camera and NFC need HTTPS. Ask your host for an SSL certificate (often free, for example Let's Encrypt), open the site with `https://`, then turn on **Force HTTPS** in Settings. It refuses to turn on while you are on plain `http://`, so you cannot lock yourself out.

## Security notes
`storage/settings.json` holds your SMS and email secrets. `storage/.htaccess` blocks web access on Apache. On Nginx, add `location /storage { deny all; }`. The reader API stays off until you generate a strong reader key.

## Troubleshooting
- **SMS: "SSL certificate problem: unable to get local issuer certificate"** (common on Windows/XAMPP): PHP has no CA list. This project includes `storage/cacert.pem` and uses it automatically. To refresh it, download `cacert.pem` from https://curl.se/ca/cacert.pem and replace that file. Optionally set `curl.cainfo` and `openssl.cafile` to its full path in `php.ini` and restart Apache.
- **Email: "Cannot connect to the mail server ... did not properly respond"**: the connection to the mail server is blocked or times out. Open **Settings > Network test**. If port 587 fails but 465 is open, set Security to SSL and port 465. If both fail, a firewall, antivirus mail shield or your internet provider blocks outgoing email: try another network or Wi-Fi, allow PHP/Apache in the firewall, or use the SMTP details from your hosting provider or an email service (Brevo or Mailjet also accept port 2525).
- Make sure the computer or server has working internet. A phone cannot reach `localhost`, so use a real HTTPS domain for the Android app.
