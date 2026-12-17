# Automate — PHP/MySQL workflow automation for cPanel

A PHP/JS/MySQL re-implementation of the core n8n concepts (workflow JSON model,
node catalog, triggers, credentials, execution history), installable on any
cPanel shared hosting. No Node.js, Redis, Docker or build step required at runtime.

## Install on cPanel

1. In cPanel, create a MySQL database and a database user, and grant all privileges on that database.
2. Upload the content of this folder into a web-accessible directory, e.g. `public_html/automate/` (FTP or File Manager).
3. Make sure the folder is writable by PHP so `config.php` can be generated.
4. Open `https://your-domain/automate/install.php` in a browser, fill in the database credentials and the admin account, then click Install.
5. Delete `install.php` after installation.
6. In cPanel > Cron Jobs, add: `* * * * * php -q /home/CPANEL_USER/public_html/automate/cron.php` (replace the path with your real path).
7. Open `https://your-domain/automate/app/` and log in.

## Layout

- `install.php` — web installer (creates schema, generates `config.php`, creates the admin user)
- `schema.sql` — MySQL schema (workflows, executions, execution_data, credentials, webhooks, schedules, users, settings, audit_log)
- `api.php` — REST entry point (`api.php?route=...`): auth, workflows CRUD, manual run, execution history
- `webhook.php` — incoming webhook receiver (`webhook.php?path=<path>`, optional `X-Webhook-Secret` header)
- `cron.php` — scheduled execution poller, CLI only (called by the cPanel cron)
- `includes/` — db (PDO), auth (sessions), crypto (AES-256-CBC credentials), cron_expr (5-field cron parser)
- `engine/` — execution engine: `runner.php` (topological graph walk), `expressions.php` (`{{ }}` expressions: `$json`, `$node["Name"].json`, `$now`, `$workflow`, `$execution`, `=expr`), `nodes/` (one executor class per node type: Set, If, Switch, HTTP Request with encrypted credentials, MySQL, Email via SMTP, Code (disabled unless `code_node_enabled=1`), NoOp, Merge, Webhook, Schedule, Manual triggers)
- `tools/` — maintenance scripts, blocked over HTTP by `.htaccess`; `test-engine.php` runs the engine test suite from the CLI: `php tools/test-engine.php`
- `app/` — static frontend, vanilla JS ES modules, no build step:
  - `index.html` + `css/app.css` — SPA shell and styles
  - `js/main.js` — hash router (`#/workflows`, `#/workflow/:id`, `#/executions/:id`, `#/execution/:id`)
  - `js/api.js`, `js/auth.js`, `js/workflows.js`, `js/executions.js` — API client, login, workflow list, execution history
  - `js/builder.js` — builder view (save / run / activate / JSON toggle)
  - `js/builder/canvas.js` — SVG canvas: nodes, drag&drop, bezier connections, pan/zoom, port-to-port wiring
  - `js/builder/palette.js` — searchable node palette fed by `nodes-catalog.json`
  - `js/builder/inspector.js` — node parameter editor (generic key/value with `{{ }}` expression support)
  - `js/builder/jsonEditor.js` — bidirectional JSON toggle (n8n workflow format)
- `app/js/nodes-catalog.json` — node catalog extracted from the n8n codebase
- `tools/extract-node-catalog.mjs` — regenerates the node catalog from `packages/nodes-base`

## API routes

- `api.php?route=ping` / `login` / `logout` / `me`
- `api.php?route=workflows` (list), `workflow.get&id=`, `workflow.save` (POST), `workflow.delete&id=`, `workflow.run` (POST `{id}`)
- `api.php?route=executions&workflow_id=`, `execution&id=`
- `api.php?route=credentials`, `credential.save` (POST `{id?, name, type, data}`), `credential.delete&id=` — credential values are stored AES-256-CBC encrypted and never returned by the API

## Credential types

- `httpBasicAuth` (`user`, `password`) and `httpHeaderAuth` (`headerName`, `headerValue`) — used by the HTTP Request node via its `credentialId` parameter
- `smtp` (`host`, `port`, `secure`: `none|tls|ssl`, `user`, `password`) — used by the Email node
- `mysql` (`host`, `port`, `database`, `user`, `password`) — used by the MySQL node

## Engine test suite

On the server, from the app directory:

```sh
php tools/test-engine.php
```

Covers the expression evaluator, the cron parser, credential encryption round-trip, and an end-to-end workflow run (Manual → Set → If → branches) including the error path for unknown node types.

## Regenerating the node catalog

From the repository root (requires Node.js):

```sh
node php-cpanel/tools/extract-node-catalog.mjs
```

This scans `packages/nodes-base/nodes/**` (`*.node.json` metadata plus the
`*.node.ts` description fields) and writes `php-cpanel/app/js/nodes-catalog.json`.
