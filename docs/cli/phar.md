# PHAR Packaging

`php vli phar` packs your application into a single `.phar` file, and inspects or unpacks existing archives.

```bash
php vli phar                    # help
php vli phar:build  [options]   # build
php vli phar:view   [options]   # inspect
php vli phar:extract [options]  # unpack
```

`php vli phar build|view|extract …` works too.

## Building

Building needs `phar.readonly` off. It's on by default, so pass it on the command line:

```bash
php -d phar.readonly=0 vli phar:build --auto
```

### From config-build.json

When `config-build.json` exists in the project root, its values are the defaults. `--auto` uses it without asking.

```json
{
    "name": ["VLight"],
    "override": true,
    "path": ["app", "public", "resource", "src", "vendor"],
    "ignore": ["public/source", "vendor/phpstan", "vendor/rector", "vendor/phpunit"],
    "root": ["composer.json", "composer.lock", "vli"],
    "stub": ["vli"]
}
```

| Key | Meaning |
|-----|---------|
| `name` | Output file name (`.phar` is added). |
| `override` | Overwrite an existing file without asking. |
| `path` | Folders and files to pack. |
| `ignore` | Path prefixes to leave out (whole folders: `public/source` doesn't skip `public/sources`). |
| `root` | Extra files from the project root. |
| `stub` | Entry file run when the PHAR starts (wrapped in a stub for you), or full stub code starting with `<?php`. |

Each value can be a string or a one-element list.

!!! warning "Keep the archive small and secret-free"
    - Ignore dev packages (`vendor/phpstan`, `vendor/rector`, `vendor/phpunit`), or run `composer install --no-dev` before building. PHPStan alone adds about 90 MB.
    - Don't put `.env` in `root`: anyone with the file can read it with `phar:view --file=.env`.

### Options

Command-line options override the config file:

| Option | Description |
|--------|-------------|
| `--output=NAME` | Output file name. |
| `--include=a,b` | Folders/files to pack. |
| `--ignore=a,b` | Path prefixes to leave out. |
| `--root-extras=a,b` | Extra root files. |
| `--stub-file=FILE` | Entry file (wrapped in a stub). |
| `--stub-string=CODE` | Full stub code, containing `__HALT_COMPILER();`. |
| `--force` | Overwrite the output file. |
| `--auto` | Use `config-build.json` without asking. |
| `--no-config` | Ignore `config-build.json`. |
| `--verbose` | List every file added. |

```bash
php -d phar.readonly=0 vli phar:build --no-config --output=tool \
    --include=app,src,vendor --root-extras=composer.json,vli --stub-file=vli --force
```

Missing values are asked for interactively. You're warned when the entry file isn't among the packed files, because the PHAR couldn't start.

### Running the archive

```bash
php VLight.phar version
php VLight.phar help
```

When running from a PHAR, `App::isRunningFromPhar()` is `true`, a missing `.env` is tolerated, and `server`, `test` and `phar:build` refuse to run.

## Viewing

```bash
php vli phar:view VLight.phar                     # summary
php vli phar:view VLight.phar --list              # every file, with sizes
php vli phar:view VLight.phar --stub              # the stub code
php vli phar:view VLight.phar --file=composer.json   # print one file
```

The summary shows the archive size, file count, signature, stub length, metadata and a file count per top-level folder.

## Extracting

```bash
php vli phar:extract VLight.phar                          # to VLight-extracted/
php vli phar:extract VLight.phar --output=out --force     # overwrite existing files
php vli phar:extract VLight.phar --only=composer.json,vli # just these files
```

The archive can also be given as `--phar=FILE`.

!!! note
    Older versions used a separate `build-phar.php` script. It has been replaced by `php vli phar`, with the same options.
