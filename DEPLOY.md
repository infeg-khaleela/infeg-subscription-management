# Putting Infeg Billing on a live server

## 1. Requirements
PHP 8.1+ with `pdo_mysql`, `openssl`, `curl`, `fileinfo`, `mbstring` · MySQL 5.7+/MariaDB 10.3+ · HTTPS · (optional) Python 3.9+ for Churn risk.

## 2. Upload
Upload the whole `infeg-billing` folder **above** the web root and point the domain's document root to its **`public/`** folder.
(cPanel: "Domains → Document Root" → `infeg-billing/public`. Apache VirtualHost: `DocumentRoot /var/www/infeg-billing/public`.)
If you can't change the document root, upload everything into `public_html`; the included `.htaccess` files block `app/`, `views/`, `storage/`, `ml/`, `cron/`, `config.php` and `*.sql`, but a separate `public/` root is safer.
Make `storage/` and `public/uploads/` writable by the web user (`chmod 775` / `chown www-data`).

## 3. Database (one file)
Create an empty database + user in cPanel/phpMyAdmin, select it, then **Import `schema.sql`**. That is the only SQL file you need.
First login: `superadmin` / `Infeg@63EefaIt` → immediately go to **Settings → My account**, set your real email and a new password.

## 4. Config
Copy `config.sample.php` to `config.php` and fill in the DB details, SMTP (Gmail App Password, port 465/ssl or 587/tls), `'production' => true`, `'dev_show_links' => false`. Never upload your real config.php anywhere public.
Test email: **Notifications → Email delivery → Send test email** (errors appear in the Message log).

## 5. Cron jobs (reminders run only when scheduled)
Linux / cPanel → Cron Jobs:
```
0 8 * * *  /usr/bin/php /var/www/infeg-billing/cron/send_reminders.php >> /var/www/infeg-billing/storage/cron.log 2>&1
0 3 * * 0  /usr/bin/php /var/www/infeg-billing/cron/run_churn.php       >> /var/www/infeg-billing/storage/cron.log 2>&1
```
(Use `which php` to find the path. The second line is optional and needs Python.)
Also schedule a daily database backup, e.g. `mysqldump -u USER -p DB > backup.sql`.

## 6. Python for Churn risk (optional — everything else works without it)
**VPS / dedicated server (Ubuntu/Debian):**
```
sudo apt update && sudo apt install -y python3 python3-venv python3-pip
cd /var/www/infeg-billing
python3 -m venv venv
./venv/bin/pip install pandas scikit-learn
./venv/bin/python -c "import pandas, sklearn; print('python ok')"
sudo chown -R www-data:www-data storage venv
```
Then in `config.php`: `'python' => '/var/www/infeg-billing/venv/bin/python'`. Test as the web user: `sudo -u www-data php cron/run_churn.php`.
`pandas` alone is enough for rule-based scores; scikit-learn adds the Random Forest.

**cPanel shared hosting:** open **Setup Python App** → Create Application (Python 3.9+) → copy the shown "virtualenv" command, run it in cPanel **Terminal**, then `pip install pandas scikit-learn`. Use the interpreter path from that screen (like `/home/USER/virtualenv/churn/3.11/bin/python`) as `'python'` in config.php.

**Windows Server:** install from python.org (tick "Add python.exe to PATH"), then `pip install pandas scikit-learn`; set `'python' => 'C:\\Python312\\python.exe'`.

**If it fails:** the host may have `proc_open` in `disable_functions` (php.ini) or no Python. Ask the host to enable it, or use a small VPS. The Churn page shows the exact error.

## 7. Final checklist
HTTPS on · `production` true · `dev_show_links` false · default password changed · test email works · cron added · `storage/` and `public/uploads/` writable · logo uploaded in Settings.
