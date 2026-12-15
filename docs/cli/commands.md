# Built-in Commands

`vli` is VLight's console. Run it from the project root:

```bash
php vli <command> [options]
```

With no command it runs `help` (change this with `DLI_DEFAULT_COMMAND` in `.env`, or `App::dliDefaultCommand('name')`).

| Command | Alias | Description |
|---------|-------|-------------|
| `help` | `-h` | Show help. |
| `version` | `-v` | Show the framework version (and Git info, if you agree). |
| `list` | | List every registered command, including your own. |
| `doc:run` | | Serve these docs at `http://127.0.0.1:8001` with live reload (`--port`, `--bind`). |
| `doc:build` | | Build these docs as static HTML into `site/` (`--output`). |
| `server` | `-s` | Start the development server. |
| `add` / `add:<type>` | `make` | Generate a controller, model, view, command, middleware or mail class. |
| `help:add` | | Detailed help for `add`. |
| `test` | | Run PHPUnit. |
| `report:ai` | | Ask an AI how to fix a logged error. |
| `phar`, `phar:build`, `phar:view`, `phar:extract` | | [PHAR packaging](phar.md). |

The project also registers a few example commands in `app/Router/command/command.php` (`hello`, `ai:ask`, `ws:server`, …). See [Writing Commands](custom-commands.md).

## server

```bash
php vli -s                         # LAN mode on port 8000
php vli server --port=8080
php vli server -p 8080
php vli server --mode=local        # only reachable from this machine
php vli server --bind=0.0.0.0
```

| Option | Default | Description |
|--------|---------|-------------|
| `--mode`, `-m` | `lan` | `local` or `lan`. LAN mode prints your network address so other devices can connect. |
| `--port`, `-p` | `8000` | Port. |
| `--bind` | from `APP_URL` | Address to listen on. |

It uses PHP's built-in server with `public/` as the web root. It can't run from a PHAR.

## add

```bash
php vli add <type> --name=Name [options]
php vli add:<type> --name=Name [options]    # same
```

| Type | Alias | Creates |
|------|-------|---------|
| `controller` | `ctrl` | `app/Controller/{Name}Controller.php` |
| `model` | `mdl` | `app/Model/{Name}.php` |
| `view` | `vw` | `resource/view/{name}.php` |
| `command` | `cmd` | `src/Command/{Name}Command.php` |
| `middleware` | `mdw` | `app/Middleware/{Name}Middleware.php` |
| `mail` | | `app/Mail/{Name}Mail.php` |

Options for every type: `--name=Name` (or `-n Name`), and `--force` to overwrite an existing file.

Type-specific options:

```bash
php vli add:controller --name=Admin/Dashboard     # subfolder: app/Controller/Admin/DashboardController.php
php vli add:controller --name=Post --crud         # index, create, store, show, edit, update, destroy
php vli add:controller --name=Post --api-crud     # JSON index, store, show, update, destroy

php vli add:model --name=Post --table=articles
php vli add:model --name=Post --selectable=[id,title,body]
```

Run `php vli help:add` for the full reference.

## test

Runs PHPUnit with any options you pass through:

```bash
php vli test
php vli test --filter=FreezeTest
php vli test tests/Unit
```

## report:ai

Reads the error log written by [VLight Report](../advanced/errors.md) and asks the configured [AI provider](../services/ai.md) how to fix an error.

```bash
php vli report:ai                     # list recent errors and pick one
php vli report:ai 2                   # analyse error #2 from the list
php vli report:ai --latest            # the newest error
php vli report:ai --log=path/to.log   # another log file
php vli report:ai --provider=gemini   # another provider for this run
```

Set `AI_REPORT=true` to add a suggestion to error reports automatically (never in production: it costs one API call per new error).

## version

```bash
php vli -v
```

Prints `App::VERSION`. In a Git checkout it offers to show the branch and remote too.

## Docs

```bash
php vli doc:run                 # http://127.0.0.1:8001, reloads when you edit docs/
php vli doc:run --port=9000 --bind=0.0.0.0
php vli doc:build               # static HTML in site/, upload anywhere
```

The only requirement is Python 3. The first run creates a virtualenv in `.venv-docs/` and installs `docs/requirements.txt` into it; later runs start at once. Add `--reinstall` to recreate it. Both commands are hidden when running from a PHAR.
