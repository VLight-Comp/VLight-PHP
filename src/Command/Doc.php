<?php

namespace VLight\Command;

use VLight\Application\App;

use function count;
use function defined;
use function escapeshellarg;
use function is_file;
use function passthru;

/**
 * Serve or build the documentation site (MkDocs, readthedocs theme).
 *
 * The first run creates a Python virtualenv in .venv-docs/ and installs
 * docs/requirements.txt into it, so the only requirement is Python 3.
 *
 * Usage:
 *   php vli doc:run   [--port=8001] [--bind=127.0.0.1]   live preview, reloads on save
 *   php vli doc:build [--output=site]                     static HTML for any web server
 *   add --reinstall to recreate .venv-docs
 */
class Doc
{
    private const VENV = '.venv-docs';

    public static function handle()
    {
        return function ($argv = []) {
            echo cli_cyan("Documentation (MkDocs)\n\n");
            echo "  php vli doc:run   [--port=8001] [--bind=127.0.0.1]  Live preview at http://bind:port\n";
            echo "  php vli doc:build [--output=site]                   Build static HTML\n";
            echo "  Add --reinstall to recreate the " . self::VENV . "/ virtualenv.\n\n";
        };
    }

    public static function run()
    {
        return function ($argv = []) {
            $opts = self::options($argv);
            $bind = (string) ($opts['bind'] ?? '127.0.0.1');
            $port = (int) ($opts['port'] ?? $opts['p'] ?? 8001);

            $mkdocs = self::prepare($opts);
            echo cli_green("Docs: http://{$bind}:{$port}") . cli_gray("  (Ctrl+C to stop)\n\n");
            passthru(escapeshellarg($mkdocs) . ' serve -f ' . escapeshellarg(self::root() . 'mkdocs.yml')
                . ' -a ' . escapeshellarg("{$bind}:{$port}"), $code);
            exit($code);
        };
    }

    public static function build()
    {
        return function ($argv = []) {
            $opts = self::options($argv);
            $out = (string) ($opts['output'] ?? $opts['o'] ?? self::root() . 'site');

            $mkdocs = self::prepare($opts);
            passthru(escapeshellarg($mkdocs) . ' build --strict -f ' . escapeshellarg(self::root() . 'mkdocs.yml')
                . ' -d ' . escapeshellarg($out), $code);
            if ($code === 0) {
                echo cli_green("\nBuilt into {$out}. Serve it with any static web server.\n");
            }
            exit($code);
        };
    }

    /**
     * Make sure .venv-docs exists with MkDocs installed; return the mkdocs executable.
     */
    private static function prepare(array $opts): string
    {
        if (App::isRunningFromPhar()) {
            self::fail("Docs can't be served from a PHAR archive.");
        }

        $root = self::root();
        if (!is_file($root . 'mkdocs.yml')) {
            self::fail("mkdocs.yml not found in {$root}");
        }

        $venv = $root . self::VENV;

        if (isset($opts['reinstall']) && is_dir($venv)) {
            echo cli_yellow("Removing " . self::VENV . "/\n");
            self::removeDir($venv);
        }

        $python = self::venvBin($venv, 'python');
        if ($python === null) {
            $system = self::findPython();
            echo cli_yellow("Creating " . self::VENV . "/ with {$system}\n");
            passthru($system . ' -m venv ' . escapeshellarg($venv), $code);
            $python = self::venvBin($venv, 'python');
            if ($code !== 0 || $python === null) {
                self::fail('Could not create the virtualenv (on Debian/Ubuntu: apt install python3-venv).');
            }
        }

        $mkdocs = self::venvBin($venv, 'mkdocs');
        if ($mkdocs === null) {
            echo cli_yellow("Installing docs/requirements.txt\n");
            passthru(escapeshellarg($python) . ' -m pip install --quiet --disable-pip-version-check -r '
                . escapeshellarg($root . 'docs/requirements.txt'), $code);
            $mkdocs = self::venvBin($venv, 'mkdocs');
            if ($code !== 0 || $mkdocs === null) {
                self::fail('pip install failed. Check your internet connection, then run with --reinstall.');
            }
        }

        return $mkdocs;
    }

    /**
     * An executable inside the virtualenv: Scripts/ (Windows Python) or bin/ (Unix, MSYS2).
     */
    private static function venvBin(string $venv, string $name): ?string
    {
        foreach (['/Scripts/', '/bin/'] as $dir) {
            foreach (['.exe', ''] as $ext) {
                if (is_file($venv . $dir . $name . $ext)) {
                    return $venv . $dir . $name . $ext;
                }
            }
        }
        return null;
    }

    /**
     * First working Python 3 command: python3, python, then py -3 (Windows launcher).
     */
    private static function findPython(): string
    {
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        foreach (['python3', 'python', 'py -3'] as $cmd) {
            $out = [];
            exec($cmd . ' -c "import sys; print(sys.version_info[0])" 2>' . $null, $out, $code);
            if ($code === 0 && trim($out[0] ?? '') === '3') {
                return $cmd;
            }
        }
        self::fail('Python 3 not found. Install it from https://www.python.org/downloads/ and try again.');
        return '';
    }

    private static function options(array $argv): array
    {
        $opts = [];
        $counter = count($argv);
        for ($i = 2; $i < $counter; $i++) {
            $arg = (string) $argv[$i];
            if (str_starts_with($arg, '--')) {
                $parts = explode('=', substr($arg, 2), 2);
                $opts[$parts[0]] = $parts[1] ?? true;
            } elseif (str_starts_with($arg, '-') && isset($argv[$i + 1])) {
                $opts[ltrim($arg, '-')] = $argv[++$i];
            }
        }
        return $opts;
    }

    private static function root(): string
    {
        return defined('ROOT_DIR') ? ROOT_DIR : getcwd() . '/';
    }

    private static function removeDir(string $dir): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    /**
     * @return never
     */
    private static function fail(string $message): void
    {
        echo cli_red($message . "\n");
        exit(1);
    }
}
