# Amnesty International France Website

Ceci est le dépôt de la refonte du site web d'Amnesty International France basé sur [humanity theme](https://github.com/amnestywebsite/humanity-theme) [(README)](./README_humanity.md). Le dépôt contient tous les éléments nécessaires au fonctionnement du site, notamment les plugins spécifiques.

This is the repository for the redesign of the Amnesty International France website based on [humanity theme](https://github.com/amnestywebsite/humanity-theme) [(README)](./README_humanity.md). The repository contains all the elements required to run the site, including specific plugins.

## Requirements

- Ask for the `.env` file
- PHP 8.0 or higher, with the `mysqli` extension (Debian/Ubuntu : `php8.4-mysql`, matching your PHP version)
- MySQL version 8.0 or higher or MariaDB version 10.5 or higher
- The `mysql` and `mysqlcheck` command-line clients, used by `wp db` commands (Debian/Ubuntu : `mariadb-client-compat`)
- [Castor](https://github.com/jolicode/castor)

Note : The database can be dockerized as follows :

```
Example with mariadb
Command : docker run --detach --name amnesty -p 3306:3306 --env MARIADB_USER=admin --env MARIADB_PASSWORD=password123 --env MARIADB_DATABASE=amnesty --env MARIADB_ROOT_PASSWORD=root mariadb:latest
DB_HOST value : your IP (like the one of your wifi)
```

Note : Do not use the MySQL `root` account in `.env`. On Ubuntu `root` uses socket authentication, so a password connection fails with `Access denied for user 'root'@'localhost' (1698)`. Create a dedicated user instead, for example :

```
CREATE DATABASE amnesty;
CREATE USER 'amnesty'@'localhost' IDENTIFIED BY 'password123';
GRANT ALL PRIVILEGES ON amnesty.* TO 'amnesty'@'localhost';
FLUSH PRIVILEGES;
```

## Installation

First, you need to change `.env` file to provide some information to the script for the creation of the WordPress environment.  
You can create different env file like `.env.local`, `.env.dev`, ...

Note : Values containing spaces must be wrapped in double quotes, otherwise the install aborts with `A value containing spaces must be surrounded by quotes`. Example : `WP_TITLE="Amnesty Local"`.

The installation script takes two optional arguments which are `--path` and `--token`. They correspond respectively to the location where the environment will be created (default: current folder) and the github token to have access to private repositories.

The script needs to have the path `$HOME/.local/bin` into your `$PATH` because `wp-cli` will be installed there.  
If it is not, add the following line in your `.bashrc` or `.zschrc` : `export PATH="$HOME/.local/bin:$PATH"`

To start the installation script : `castor install`.  
Example with all arguments : `castor install --path .` (or even `castor install --path www --token my-github-token`).

It will install the environment with the [humanity theme](https://github.com/amnestywebsite/humanity-theme) and its required plugins.

## Hosting

The site is hosted on Infomaniak. `wp-config.php` lives on the server, outside the
repository, and reads its configuration from the `.env` file at the document root.

Deployment is triggered over SSH by the GitHub Actions workflows. Each server exposes
two scripts in the deploy user's home:

- `$HOME/deploy.sh [branch]` — pulls the code, installs dependencies, builds assets
- `$HOME/initenv.sh` — exports the server environment, notably `$DOCUMENT_ROOT`

Variables read from `$DOCUMENT_ROOT/.env` :

| name                 | purpose                                             |
| -------------------- | --------------------------------------------------- |
| DB_HOST              | database host                                       |
| DB_NAME              | database name                                       |
| DB_USER              | database user name                                  |
| DB_PASSWORD          | database password                                   |
| DB_PREFIX            | table prefix (`wp_`)                                |
| WP_ENVIRONMENT_TYPE  | `production`, `staging` or `development`            |
| SENTRY_RELEASE       | set by the deploy workflow to the commit sha        |
| TURNSTILE_SITE_KEY   | Cloudflare Turnstile site key                       |
| TURNSTILE_SECRET_KEY | Cloudflare Turnstile secret key                     |
| TURNSTILE_ENABLED    | `0` switches Turnstile off on some forms, see below |

The WordPress salts (`AUTH_KEY`, `SECURE_AUTH_KEY`, `LOGGED_IN_KEY`, `NONCE_KEY`,
`AUTH_SALT`, `SECURE_AUTH_SALT`, `LOGGED_IN_SALT`, `NONCE_SALT`, `WP_CACHE_KEY_SALT`)
and the Salesforce / MailGun credentials are also defined there.

### Switching Turnstile off

Cloudflare Turnstile protects the site forms: login, account creation, password
reset and change, email verification, petitions (including the CLH tunnel),
urgent-action registration, newsletters, the chronicle discovery offer, contact and
Jetpack forms.

`TURNSTILE_ENABLED=0` switches it off on these forms only: login, account creation
(including email verification and password change, which is also the last step of a
password reset), petition signature and the CLH tunnel. The other forms keep
Turnstile.

Leave `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY` as they are, `TURNSTILE_ENABLED` is independent.

To switch it off, add this line to `$DOCUMENT_ROOT/.env`:

```
TURNSTILE_ENABLED=0
```

These forms are then accepted without a Turnstile token and show no widget. The
Turnstile script still loads for the other forms. To switch Turnstile back on,
remove the line.

- Only `0` switches Turnstile off (`"0"` and `'0'` work too). An unset or empty
  variable, or any other value such as `false` or `no`, keeps Turnstile on.
- The change applies from the next request: `wp-config.php` reads `.env` on every
  request, with no reload or deployment.
- A variable already defined in the server environment wins over `.env`: phpdotenv
  never overwrites it.
- The switch reads `getenv()`, so `wp-config.php` must load `.env` with
  `Dotenv::createUnsafeImmutable()` (see Environment Variables below). With
  `createImmutable()`, Turnstile stays on.

#### Cache

Purge the Cloudflare cache after each switch, as public pages stay up to 6 hours at
the edge:

- When switching off, pages cached with the widget still run the Turnstile
  challenge before their forms are sent.
- When switching back on, pages cached without the widget would have their forms
  rejected.

Browsers keep pages 5 more minutes, so a visitor may have to reload once.

**Purging from WordPress admin:** as an administrator, open Settings → Cloudflare
(Réglages → Cloudflare in French), then on the Home tab click "Purge Cache" in the
"Purge Cache" card and choose "Purge Everything".

**Purging over SSH:**

```bash
source $HOME/initenv.sh && cd "$DOCUMENT_ROOT" && wp-cli cloudflare cache_purge
```

### Scheduled tasks

These WP-CLI commands are scheduled on the server :

| schedule       | command                     |
| -------------- | --------------------------- |
| `0 0 * * *`    | `wp sync compteurs`         |
| `*/15 * * * *` | `wp sync signatures`        |
| `30 23 * * *`  | `wp sync signatures_failed` |

## Update plugins from Github repositories

To update plugins from GitHub repositories, you can use the following script :

`castor update-github-plugins`

To update plugins from private repositories (especially the amnesty branding plugin). You need to pass your Github access token to the script with the option `--token` like this :

`castor update-github-plugins --token my-access-token`

Like the install script, you can specify the path of the WordPress installation with `--path`.

## Build blocks and assets

```bash
cd private
# You will maybe need to enable corepack
yarn && yarn install
yarn build
```

You may need to execute `corepack enable` before (use `sudo corepack enable` if you get an `EACCES` permission error).

Before committing front-end code, fix lint and formatting errors from the repository root:

```bash
yarn --cwd private lint:fix
```

This command runs ESLint, Stylelint, then oxfmt. ESLint and Stylelint fix the errors they can, then
oxfmt formats the code.
Some ESLint and Stylelint errors have no automatic fix. The command then stops at that tool and lists
them. Fix them by hand, then run the command again.

CI only checks: the `frontend-checks` job of `ci.yml` runs `yarn lint`, which checks formatting with
oxfmt, then runs ESLint and Stylelint, and fails on any error.

## CI/CD

| branch     | GitHub environment | workflow             |
| ---------- | ------------------ | -------------------- |
| `prod`     | `PROD`             | `deploy-prod.yaml`   |
| `main`     | `RELEASE`          | `deploy-release.yml` |
| `sprint/*` | `SPRINT`           | `deploy-sprint.yml`  |

Each environment holds the SSH secrets (`*_SSH_USER`, `*_SSH_KEY`, `*_SSH_HOST`) used
to reach the Infomaniak server.

### Releasing `main` to `prod`

A release is a PR from `main` to `prod`, titled `MEP du DD/MM/YYYY` (example: #1432).
Merge it with « Create a merge commit »: a squash creates a commit that exists only on
`prod`, so `prod` is no longer an ancestor of `main` and the next release PR can conflict.

Merging into `prod` deploys within about a minute, with no approval step, and runs
`wp update-db-schema` and a Cloudflare purge. Merge when someone can check prod right
after.

#### When to release

The ticket status on the TMA board decides. A release ships all of `main`: merge the
release PR only when every ticket with changes on `main` that are not on `prod` is in
« Ready to MEP », « À tester Prod » or « Done ». Changes with no ticket, such as CI,
configuration or documentation, count as ready once merged on `main`. So do dependency
updates, whatever the column of their ticket. List the changes with:

```bash
git fetch origin && git log --first-parent --oneline origin/prod..origin/main
```

A PR names its ticket in its branch name, its commits, its description or one of its
comments. Search for both cases: `AIF-439` and `aif-439`.

#### When a ticket is not ready

- Not validated yet (up to « À tester Release »): the release waits for it. Do not
  cherry-pick the other tickets around it, as each cherry-picked release widens the gap
  between `main` and `prod`.
- In « Blocked »: ask Amnesty to unblock it or to cancel it. The release waits for
  their decision.
- In « Canceled »: revert every PR of the ticket on `main` through a PR to `main`, then
  release once the other tickets are ready. For a PR merged with a merge commit, use
  `git revert --mainline 1 <sha>`.

#### Urgent hotfix

Only for a fix that cannot wait for the next release:

1. Create a branch from `prod`, for example `hotfix/mep-YYYY-MM-DD-prod`.
2. Once the fix's ticket is in « Ready to MEP », cherry-pick its commits from `main` with
   `git cherry-pick -x`.
   A squash-merged PR has a single commit to pick; for a PR merged with a merge commit,
   pick the merge itself with `git cherry-pick -x -m 1 <sha>`.
3. Open a PR to `prod` listing the tickets and the cherry-picked PRs (example: #1374).
   No CI runs on PRs to `prod`, so run the checks locally.
4. Once merged, open a reverse PR from `prod` to `main`, titled `prod → main (YYYY-MM-DD)`
   (example: #1375). Merge it with « Create a merge commit », so that `prod` stays an
   ancestor of `main`. It changes no files, as the content is already on `main` under
   other hashes.

### PHPCS security sniffs

The `php-checks` job of `ci.yml` runs `composer run lint:security`: the WordPress
`EscapeOutput` and `ValidatedSanitizedInput` sniffs of `phpcs.xml`, on the theme and on
`aif-donor-space`.

Violations that predate this check are listed in `phpcs.baseline.xml`
([digitalrevolution/php-codesniffer-baseline](https://github.com/123inkt/php-codesniffer-baseline))
and ignored. Any other violation fails the job, including a listed one once its line, or the
line just before or after it, changes (a copy of a listed violation with the same surrounding
lines in the same file still matches). Escape or sanitize the value instead of adding it to the
baseline; for a false positive, add `// phpcs:ignore <sniff> -- <reason>` on the line, or, for a
function whose output is always safe markup, list it in `phpcs.xml` as done for `render_block()`.

After fixing listed violations, shrink the baseline with `composer run lint:security:baseline`
and commit it. The baseline only applies after `composer install`, as the package patches
PHPCS in `vendor/`.

## Custom Plugins

A custom plugin must be developed directly in a folder under `<path>/wp-content/plugins` (example: wp-content/plugins/hello-world).  
This will allow the plugin to be loaded directly into WordPress. Note that it is not activated by default, so you need to activate it in wp-admin.

For your plugin to be versioned on git, you need to add the following line to the plugins section of the `.gitignore` file : `!wp-content/plugins/your-plugin/`

## Start WordPress

To start WordPress, run : `wp server` (or with a clean one : `wp cli cache clear && wp cli cache prune && wp cache flush && wp server`)

Note : You can add `--port={xyz}` to `wp server` if the port `{xyz}` is not `8080`.

## Configuration

## Environment Variables

This project needs some environment variables to communicate with Salesforce
You can create a `.env` file and define these variables :

```
AIF_SALESFORCE_URL=
AIF_SALESFORCE_CLIENT_ID=
AIF_SALESFORCE_SECRET=
AIF_SALESFORCE_ORIGINE__C=
AIF_SALESFORCE_CODE_ORIGINE__C__WEB=
AIF_SALESFORCE_RECORD_TYPE_ID=
AIF_SALESFORCE_CODES_AUWEBAP=
AIF_SALESFORCE_CODES_AUWEB=
AIF_SALESFORCE_CODES_MILITANT=
```

Then, you can add this code in your `wp-config.php` to be able to retrieve them using `getenv` in the application

```php
require_once __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createUnsafeImmutable(__DIR__);
$dotenv->load();
```

### Theme Options

Go in `Options du thème` tab, you can set the logo of the website.

In `Apparence > Menus` tab, you can define the menus that are show in the website (Header and Footer).

### Permalinks

`Réglages > Permaliens` :

- Set the permalink structure to `/%category%/%postname%/`
- Set the category prefix to `.`

### Homepage

You can create a Page in the **Pages** tab.

`Réglages > Lecture` :

- Select **static page** for showing the homepage and select your page as homepage.

### Yoast SEO

Go in `Yoast SEO > Settings` tab and `Advanced > Breadcrumbs`:

- Set `Separator between breadcrumbs` to empty
- Set `Anchor text for the Homepage` to **Accueil**
- Set `Articles post` to **Types de contenu**

### Extensions

Go in `Extensions > Extensions installées` :

- Tick the checkbox `Extension` (to select all)
- Select `Action groupées > Activer`
- `Appliquer`

## Import some content from the (pre)prod

Note : Here is for the homepage

<<< /wp-admin in preprod (cf Google Doc for auth)

- Select `Pages > Toutes les pages`
- `Accueil`
- Burger (next to `Enregistrer` button) => `Editeur de code`
- Copy the code
- Burger > `Editeur visuel`

<<< /wp-admin in local

- Select `Page > Ajouter une page`
- `Titre : Accueil` (for instance)
- Burger => `Editeur de code`
- Paste the code
- Burger => `Editeur visuel`
- `Publier`

<<< /wp-admin in local

- Select `Réglages > Lecture`
- `La page d’accueil affiche :` > `Une page statique`
- `Page d’accueil : Accueil`
- `Enregistrer`

If you do not have preprod access yet, you can generate dummy content locally with WP-CLI so the theme has something to display :

```
wp post generate --count=20 --post_type=post --post_status=publish
wp post generate --count=5 --post_type=page --post_status=publish
wp term generate category --count=8
```

## Amnesty International France - Donor Space Plugin

**Amnesty International France Donor Space** is distributed as a plugin.

### Prerequisites

Before activating the plugin, ensure that you have added the following environment variables.

#### SalesForce Configuration

This plugin requires access to SalesForce. To enable SalesForce integration, please add the following environment variables:

| Name                       | Description                                           |
| -------------------------- | ----------------------------------------------------- |
| `AIF_SALESFORCE_URL`       | The URL of the SalesForce instance used by the plugin |
| `AIF_SALESFORCE_CLIENT_ID` | The `client_id` from SalesForce                       |
| `AIF_SALESFORCE_SECRET`    | The `client_secret` from SalesForce                   |

To obtain these details, please contact Amnesty International France.

#### MailGun Configuration

This plugin requires access to MailGun for email sending. To enable MailGun, please add the following environment variables:

| Name                 | Description                             |
| -------------------- | --------------------------------------- |
| `AIF_MAILGUN_TOKEN`  | The MailGun Token                       |
| `AIF_MAILGUN_URL`    | The MailGun URL                         |
| `AIF_MAILGUN_DOMAIN` | The domain name used for sending emails |

For more information, visit [MailGun](https://app.mailgun.com/).

### Plugin Structure

Here is the structure of the "Espace Don" plugin as of 20/02/25:

```
├── assets
│   ├── css // contains the "style.css" file with all the custom CSS for the donation space
│   └── js // contains the JS for the donation space
├── includes
│   ├── domain // contains all the "business" functions of the donation space
│   │   ├── 2FA // contains everything related to two-factor authentication
│   │   ├── bank // contains all functions related to users' bank information
│   │   ├── contact  // contains all functions related to communication methods with Amnesty
│   │   └── tax-receipt // contains everything related to managing tax receipts
│   └── sales-force // contains all utility functions for interacting with Salesforce
└── templates // contains all templates associated with a page
    └── partials // contains "partials" (reusable UI components on the pages)
```

### FAQ

### How to configure the donor space as sub route "/espace-don"

To achieve this just revert the commit `9efc8e981e0eb55891f3dbd917f04b7ec3550d83`

### How to manage CSS inside the plugin ?

#### Some Principles

Each class is prefixed with `aif` to minimize the risk of collision.

Initially, assuming the CSS would remain limited, we adopted a [Tailwind](https://tailwindcss.com/) approach by creating utility CSS classes (e.g., `.aif-mt1w` to add margin-top).

Some UI elements needed to be built (as they did not exist in the theme), and this approach showed its limitations. Therefore, part of the CSS uses the ["Block Element Modifier" (BEM)](https://getbem.com/) naming convention.

#### How is CSS managed in the Plugin ?

Styles are added to the plugin via the `aif_donor_space_enqueue_assets` function, located in the `aif-donor-space.php` file.

This function uses the WordPress function [wp_enqueue_style()](https://developer.wordpress.org/reference/functions/wp_enqueue_style/).

### JS Management

#### Some Principles

We have tried to minimize the use of JavaScript as much as possible. The JS files are located in the `assets/js` folder.

#### How is JS Included in the Plugin?

Styles are added to the plugin via the `aif_donor_space_enqueue_assets` function, located in the `aif-donor-space.php` file.

This function uses the WordPress function [wp_enqueue_script()](https://developer.wordpress.org/reference/functions/wp_enqueue_script/).

### Routing and Page Management

The plugin's routing is managed by two functions located in the `aif-donor-space.php` file.

The first function, `aif_donor_space_create_pages`, creates the directory structure, and the second function, `aif_donor_space_load_template`, links a page to a template.

These two functions are triggered by a WordPress hook when the plugin is activated.

### How to Create/Modify/Delete a Page

Each page is associated with a template. To modify a page, you need to modify the template. To add a page, follow these steps:

1. Create the template in the `/template` folder.
2. Register the page in the `aif_donor_space_create_pages` function.
3. Associate the template with the page in the `aif_donor_space_load_template` function.
4. Deactivate and reactivate the plugin in the admin interface.

## Import Content

See [Prismic migration plugin](wp-content/plugins/prismic-migration/README.md)
