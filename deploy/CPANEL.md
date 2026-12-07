# Deploy Al Monal to cPanel

GitHub Actions builds and deploys the Laravel admin and rider API from `main`. Flutter source stays in the GitHub repository. Android releases are built separately.

## 1. Check the hosting account

You need cPanel SSH access, a domain with HTTPS, MariaDB or MySQL, PHP 8.2 or later in the 8.x series with the Laravel extensions and `pdo_mysql`, and Composer 2. PHP in cPanel MultiPHP Manager and PHP used by SSH must both support the app. The account also needs the standard `bash`, `tar`, `curl`, and `flock` commands.

In the examples below, replace `CPANEL_USER` with your account username:

```text
/home/CPANEL_USER/al-monal/
  shared/
    .env                  Production settings, created and edited on cPanel
    storage/             Uploads, logs, sessions, and file cache
  current                Symlink to the release serving your domain
  releases/              Versioned Laravel releases
```

## 2. Create the database and production environment file

In cPanel's **MySQL Databases** or **Database Wizard**, create the database and database user, then assign the user to that database. When updating an existing installation, back up the live database and use its existing credentials and application key.

From cPanel Terminal:

```bash
APP="$HOME/al-monal"
mkdir -p "$APP/shared/storage/app/public"
chmod 700 "$APP/shared"
```

Create **`/home/CPANEL_USER/al-monal/shared/.env`** with cPanel File Manager (enable **Show Hidden Files**) or a terminal editor. Keep this file on the server. Use the server's actual database name and credentials:

```dotenv
APP_NAME="Al Monal"
APP_ENV=production
APP_KEY=base64:REPLACE_WITH_THE_SERVER_APP_KEY
APP_DEBUG=false
APP_URL=https://al-monal.khdigitalexperts.com

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=CPANEL_USER_almonal
DB_USERNAME=CPANEL_USER_almonal
DB_PASSWORD="YOUR_DATABASE_PASSWORD"

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
LOG_CHANNEL=stack
LOG_LEVEL=warning
```

For a fresh installation, generate the key on cPanel and paste it into `APP_KEY`:

```bash
php -r 'echo "base64:".base64_encode(random_bytes(32)).PHP_EOL;'
chmod 600 "$HOME/al-monal/shared/.env"
```

For an existing installation, copy existing payment slips and other public uploads into `shared/storage/app/public/` so the same files remain available. Some older installations store copies directly under `public/storage/`. Check both locations and keep a backup before switching the domain.

## 3. Point the domain at Laravel's public directory

For the first setup, create a placeholder target so cPanel can validate the document root. Skip the placeholder if `current` already exists:

```bash
APP="$HOME/al-monal"
mkdir -p "$APP/holding/public"
if [ ! -e "$APP/current" ] && [ ! -L "$APP/current" ]; then
  ln -s "$APP/holding" "$APP/current"
fi
```

In **cPanel → Domains**, set the Al Monal domain or subdomain document root to **`/home/CPANEL_USER/al-monal/current/public`**. If cPanel asks for a path relative to the account home, enter `al-monal/current/public`. Confirm that HTTPS is active. The document root must keep the `current/public` path so it follows the release symlink on subsequent deployments. If the host does not allow this document-root layout, ask the hosting provider to configure it before enabling the workflow.

## 4. Add a deployment SSH key and GitHub configuration

Generate a dedicated key on a trusted machine. Use a new filename to avoid replacing an existing key:

```bash
ssh-keygen -t ed25519 -f "$HOME/.ssh/al-monal-cpanel-deploy" -C "al-monal-github-actions"
```

Use an empty passphrase for this dedicated automation key. Import and authorize the **`.pub` file** in **cPanel → SSH Access → Manage SSH Keys**. Save the matching **private key** in GitHub Secrets.

Get the SSH host key from your hosting provider or compare its fingerprint with the provider's trusted fingerprint before saving the `known_hosts` entry. For a custom port, the entry uses the `[host]:port` form.

In **GitHub → Settings → Secrets and variables → Actions**, add:

| Type | Name | Value |
| --- | --- | --- |
| Secret | `CPANEL_SSH_KEY` | Contents of the dedicated private SSH key |
| Secret | `CPANEL_KNOWN_HOSTS` | Verified SSH host key entry |
| Variable | `CPANEL_HOST` | Hosting provider's SSH hostname |
| Variable | `CPANEL_PORT` | SSH port, defaults to `22` |
| Variable | `CPANEL_USER` | cPanel account username |
| Variable | `CPANEL_DEPLOY_PATH` | `/home/CPANEL_USER/al-monal` |
| Variable | `CPANEL_APP_URL` | `https://al-monal.khdigitalexperts.com` or your final HTTPS domain |
| Variable | `CPANEL_PHP_BIN` | Optional CLI path, e.g. `/opt/cpanel/ea-php83/root/usr/bin/php` |
| Variable | `CPANEL_COMPOSER` | Optional Composer executable or absolute path to `composer.phar` |
| Variable | `CPANEL_DEPLOY_ENABLED` | Leave unset until the workflow is on GitHub and the other settings are ready |

Test SSH from your machine before enabling deployment. The workflow uses the SSH host key to verify the server.

## 5. Deploy and verify

1. Commit and push `.github/workflows/deploy-cpanel.yml` to `main`. Keep `CPANEL_DEPLOY_ENABLED` unset while preparing cPanel.
2. Once SSH and the domain document root are ready, set `CPANEL_DEPLOY_ENABLED` to `true`. Open **Actions → Deploy Laravel to cPanel → Run workflow** and choose `main`.
3. Check the run log. The job installs Node dependencies, compiles Vite, uploads the Laravel release, installs Composer dependencies, runs pending migrations, and activates the release.
4. Open `/login` on the live domain. Use your existing production admin account. For a fresh database, provision an admin through cPanel Terminal with a unique password. Leave the demo seeder for local development.
5. In admin, create a test rider and assign that rider a test order. Sign in to the APK configured for the live `/api` URL and verify that the order appears under **My Jobs**.

### First admin account on a new database

From cPanel Terminal, open Tinker using the same PHP binary configured for deployment:

```bash
cd "$HOME/al-monal/current"
php artisan tinker
```

Use your real admin email, then save the generated password in your password manager:

```php
$password = \Illuminate\Support\Str::password(24);
\App\Models\User::create([
    'name' => 'Al Monal Admin',
    'email' => 'replace-with-your-admin-email@example.com',
    'role' => 'admin',
    'is_super_admin' => true,
    'password' => $password,
]);
echo $password.PHP_EOL;
exit
```

### Ongoing deployments

Once enabled, each push to `main` runs the same deployment automatically. Runs are serialized. The production environment, database, and uploads live across releases. The health check validates `/up` and the active release marker. If a check fails, the previous code link is restored when there is one. Applied database migrations remain in place, so keep migrations compatible with the prior release and back up production data before schema changes.
