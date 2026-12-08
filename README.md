# Multi Database for VitoDeploy

A [VitoDeploy](https://vitodeploy.com) 4.x plugin that manages databases and users on **every** MySQL, MariaDB and PostgreSQL engine of a server, not only the one Vito installed. A typical case is a server where Vito manages MySQL and you also installed PostgreSQL by hand, or the other way round.

It adds a **Multi Database** server feature, a REST API and MCP tools for AI agents.

## What it does

The plugin connects to the server over SSH, finds the installed engines and lets you work on them:

- **Overview**: every engine with its version and state, and its databases and users.
- **Refresh**: detect the engines again and reload databases and users.
- **Create database**, optionally with a user (new or existing) and a permission.
- **Delete database**. On PostgreSQL, "Force" also closes the open connections.
- **Create user**, **Link user** (grant `read`, `write` or `admin` on databases), **Unlink user**, **Change password**, **Delete user**.

Engines are listed as, for example, `PostgreSQL 16 (detected)` or `MySQL 8.4 (Vito default)`.

### What it does not do

- **The engine Vito manages is left alone.** Vito's default engine (the one on Vito's Databases page) is shown in the overview but cannot be changed here: use Vito's Databases page, or the core databases API, for it. That keeps Vito's own records consistent.
- The plugin never writes to Vito's database. What it shows is read from the server each time (cached for 60 seconds).
- It installs no engines. Install them yourself, or with Vito's Services page.
- MySQL and MariaDB cannot run together on the standard port, so a server has at most one of them. On PostgreSQL the plugin uses the cluster on port 5432; if there are several clusters it says so in the overview.
- No backups, no remote access rules, no engine configuration.

## Install

1. In Vito, go to **Admin › Plugins**, find "multi-database-plugin" in the **Community** tab and install it. You can also install it from its GitHub URL, `https://github.com/francescomalatesta/multi-database-plugin`.
2. In the **Installed** tab, open the plugin's menu and choose **Enable**.
3. If your Vito caches routes (`php artisan optimize`, as production installs do), run `php artisan optimize` again after you enable, disable or uninstall the plugin, or the API routes are missing (or, after uninstall, answer with an error).

Requires VitoDeploy 4.3.0-beta-3 or later, the release the plugin is tested against.

## Use it

Open a server, go to **Features** and find **Multi Database**. Every operation is an action with its own form. The forms pick the engine from a list; when the server has a single engine they also list its databases and users.

Destructive actions (delete database, delete user) ask you to tick a confirmation.

### Permissions

| Permission | MySQL / MariaDB | PostgreSQL |
|---|---|---|
| `read` | `SELECT` | `CONNECT`, `USAGE` on `public`, `SELECT` on tables and sequences, also for tables created later |
| `write` | `SELECT, INSERT, UPDATE, DELETE` | `read` plus `INSERT, UPDATE, DELETE`, sequences usage |
| `admin` | `ALL PRIVILEGES` | `ALL` on the database, the `public` schema, tables, sequences and functions |

Linking again with another permission replaces the old one. Unlinking without databases removes the user from all of them.

PostgreSQL notes:

- By default PostgreSQL lets every role connect to every database (`CONNECT` to `PUBLIC`). Unlinking removes the user's own grants, so they can still connect, but can no longer read or change anything.
- Grants for tables created later ("default privileges") cover the roles that create tables at the time of the link: `postgres`, the database owner and the roles already allowed on the database. If another role starts creating tables later, link the user again.
- Deleting a user first gives the objects it owns to `postgres`, in every database.

## API

All endpoints are under `/api/projects/{project}/servers/{server}/multi-database` and use Vito's API tokens (**Settings › API Keys**), like the core API. Reading needs a token with read access, changes need write access.

| Method | Path | What it does |
|---|---|---|
| GET | `/engines` | engines and warnings; `?fresh=1` skips the cache |
| POST | `/refresh` | detect again and reload everything |
| GET | `/{engine}/databases` | list databases |
| POST | `/{engine}/databases` | create a database: `name`, `charset`, `collation`, `user`, `password`, `host`, `permission` |
| DELETE | `/{engine}/databases/{database}` | delete a database; `force` on PostgreSQL |
| GET | `/{engine}/users` | list users with their databases |
| POST | `/{engine}/users` | create a user: `username`, `password`, `host` |
| POST | `/{engine}/users/{username}/link` | grant: `databases`, `permission`, `host` |
| POST | `/{engine}/users/{username}/unlink` | revoke: `databases` (empty = all), `host` |
| POST | `/{engine}/users/{username}/password` | change password: `password`, `host` |
| DELETE | `/{engine}/users/{username}` | delete a user; `host` |

`{engine}` is the engine key from `/engines` (`mysql`, `mariadb` or `postgresql`). `host` only applies to MySQL and MariaDB and defaults to `localhost`. Validation errors answer 422 with Vito's usual error format; a failed SSH command answers 422 on the `engine` field.

Example:

```bash
curl -X POST https://vito.example.com/api/projects/1/servers/3/multi-database/postgresql/databases \
  -H "Authorization: Bearer $VITO_TOKEN" -H "Accept: application/json" \
  -d name=app -d user=app -d password='a-long-password' -d permission=admin
```

## MCP

When Vito's MCP server is enabled (`/api/mcp`), the same operations appear as tools, each with a description and an input schema, so an agent knows which engine keys and permissions it can use:

| Tool | API key |
|---|---|
| `projects_servers_multi_database_engines` | read |
| `projects_servers_multi_database_databases` | read |
| `projects_servers_multi_database_users` | read |
| `projects_servers_multi_database_refresh` | write |
| `projects_servers_multi_database_databases_create` | write |
| `projects_servers_multi_database_databases_delete` | write |
| `projects_servers_multi_database_users_create` | write |
| `projects_servers_multi_database_users_link` | write |
| `projects_servers_multi_database_users_unlink` | write |
| `projects_servers_multi_database_users_password` | write |
| `projects_servers_multi_database_users_delete` | write |

If an agent cannot find the tools:

- MCP clients read the tool list when they connect. Reconnect the client (or restart the agent) after installing, enabling or updating the plugin.
- Vito lists write tools only for API keys with write permission. With a read-only key, only the first three appear.
- If Vito caches routes, run `php artisan optimize` after enabling or updating the plugin.

To see the tools Vito offers to a key, without any client:

```bash
curl -s https://vito.example.com/api/mcp -H "Authorization: Bearer $VITO_TOKEN" \
  -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' | grep -o 'projects_servers_multi_database_[a-z_]*' | sort -u
```

If another plugin also changes Vito's MCP server, this plugin leaves it in place and logs a warning; the tools are then still there, without the detailed schemas.

## Security

- Every route checks that the server belongs to the project in the path and that the user can see or update it, like the core API.
- Names of databases and users accept letters, digits and underscores only; hosts, charsets and collations are validated too. Values are never put into SQL unchecked.
- System databases and users (`mysql`, `sys`, `postgres`, `template0`, `root`, `debian-sys-maint`, …) cannot be created, changed or deleted.
- The plugin stores no passwords.

## Development

The plugin runs inside Vito, so its checks run in a Vito checkout, kept in the git-ignored `.vito/`. You need PHP 8.4 with the `intl`, `zip`, `ftp` and `pdo_sqlite` extensions, Composer, git and `ssh-keygen`.

```bash
scripts/setup.sh
```

```bash
scripts/test.sh
```

```bash
scripts/lint.sh
```

- `scripts/setup.sh` clones Vito at the commit pinned in `scripts/env.sh`, installs its dependencies and copies the plugin into `app/Vito/Plugins/Francescomalatesta/MultiDatabasePlugin`.
- `scripts/test.sh` runs the Pest tests. SSH is faked, so they never touch a real server. Arguments go to Pest, for example `--filter=link`.
- `scripts/lint.sh` runs Pint and PHPStan with Vito's configuration. `--fix` applies Pint's fixes to this repository.
- `scripts/release-check.sh` builds the archive GitHub serves for a release and installs it with Vito's plugin actions.

Without PHP 8.4 on your machine, set `PHP_RUN` to a command prefix that runs PHP 8.4 in the Vito checkout, for example a Docker image that also has `ssh-keygen` (see `scripts/env.sh`).

## Releases

Releases are automatic. Describe every change that matters to users under `## [Unreleased]` in `CHANGELOG.md`, in the [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) sections. When CI passes on `main`, the `release` workflow picks the next version from those sections, moves the entries into a dated version section, commits it, then creates the tag and the GitHub release.

| Under `[Unreleased]` | Next version from 1.0.0 on | Before 1.0.0 |
|---|---|---|
| `### Removed`, or an entry starting with `**BREAKING**` | major | minor |
| `### Added`, `### Changed` or `### Deprecated` | minor | minor |
| only `### Fixed` and/or `### Security` | patch | patch |
| nothing | no release | no release |

To force a bump, run the `release` workflow by hand from the Actions tab and choose `major`, `minor` or `patch`.

## License

[MIT](LICENSE).
