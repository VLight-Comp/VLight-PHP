<?php

namespace VLight\Command;

use VLight\Application\App;
use VLight\Command\Helper\ConsoleInput;

use function array_slice;
use function count;
use function defined;
use function in_array;
use function is_array;
use function strlen;

/**
 * Build, inspect and extract PHAR archives.
 *
 * Usage:
 **  php vli phar                          Show help
 **  php vli phar:build [options]          Build a PHAR (also: php vli phar build)
 **  php vli phar:view  [options]          Show a PHAR's info, files, stub or one file
 **  php vli phar:extract [options]        Extract a PHAR
 *
 * phar:build reads config-build.json from the project root when it exists.
 */
class PharTool
{
    private const CONFIG_FILE = 'config-build.json';

    /* ----- Command factories (used by Register) ----- */

    /** `php vli phar [build|view|extract] ...` */
    public static function handle(): callable
    {
        return function (array $argv = []) {
            $sub = $argv[2] ?? 'help';
            $args = array_slice($argv, 3);
            match ($sub) {
                'build'   => self::build($args),
                'view', 'list', 'info' => self::view($args),
                'extract' => self::extract($args),
                default   => self::help(),
            };
        };
    }

    public static function buildCommand(): callable
    {
        return fn(array $argv = []) => self::build(array_slice($argv, 2));
    }

    public static function viewCommand(): callable
    {
        return fn(array $argv = []) => self::view(array_slice($argv, 2));
    }

    public static function extractCommand(): callable
    {
        return fn(array $argv = []) => self::extract(array_slice($argv, 2));
    }

    /* ----- Help ----- */

    public static function help(): void
    {
        $writable = extension_loaded('phar') && !ini_get('phar.readonly');

        echo cli_cyan("VLight PHAR tool\n\n");
        echo $writable
            ? cli_green("phar extension is loaded and writable.\n\n")
            : cli_yellow("phar extension is missing or phar.readonly=1: building is disabled (view/extract still work).\n"
                . "Run with: php -d phar.readonly=0 vli phar:build\n\n");

        echo "Usage:\n";
        echo "  php vli phar:build   [options]   Build a PHAR\n";
        echo "  php vli phar:view    [options]   Show info, files, stub or a file of a PHAR\n";
        echo "  php vli phar:extract [options]   Extract a PHAR\n";
        echo "  (also: php vli phar build|view|extract ...)\n\n";

        echo "Build options (defaults come from " . self::CONFIG_FILE . " when present):\n";
        echo "  --output=NAME        Output PHAR file name (default: app.phar)\n";
        echo "  --include=PATHS      Comma-separated files/dirs (relative to project root)\n";
        echo "  --ignore=PATHS       Comma-separated path prefixes to exclude\n";
        echo "  --root-extras=FILES  Comma-separated root files to add (e.g. .env,composer.json)\n";
        echo "  --stub-file=FILE     Entry file; it is wrapped in a PHAR stub automatically\n";
        echo "  --stub-string=CODE   Full stub code (must contain __HALT_COMPILER();)\n";
        echo "  --force              Overwrite the output file without asking\n";
        echo "  --auto               Use " . self::CONFIG_FILE . " without asking\n";
        echo "  --no-config          Ignore " . self::CONFIG_FILE . "\n";
        echo "  --verbose            List every file added\n\n";

        echo "View options:\n";
        echo "  --phar=FILE          PHAR file (or first argument)\n";
        echo "  --list               List files with sizes\n";
        echo "  --stub               Print the stub\n";
        echo "  --file=PATH          Print one file from the archive\n\n";

        echo "Extract options:\n";
        echo "  --phar=FILE          PHAR file (or first argument)\n";
        echo "  --output=DIR         Destination directory (default: <name>-extracted)\n";
        echo "  --only=PATHS         Comma-separated files to extract (default: all)\n";
        echo "  --force              Overwrite existing files\n\n";

        echo "Examples:\n";
        echo "  php -d phar.readonly=0 vli phar:build --auto\n";
        echo "  php -d phar.readonly=0 vli phar:build --output=my.phar --include=app,src,vendor --stub-file=vli --force\n";
        echo "  php vli phar:view VLight.phar --list\n";
        echo "  php vli phar:view VLight.phar --file=composer.json\n";
        echo "  php vli phar:extract VLight.phar --output=out --force\n";
    }

    /* ----- Build ----- */

    public static function build(array $args): void
    {
        if (App::isRunningFromPhar()) {
            self::fail("Can't build a PHAR while running from a PHAR archive.");
        }
        if (!extension_loaded('phar')) {
            self::fail('The phar extension is not loaded: cannot build PHAR files.');
        }
        if (ini_get('phar.readonly')) {
            self::fail("phar.readonly is enabled. Run: php -d phar.readonly=0 vli phar:build");
        }

        $cli = self::parseArgs($args);
        $baseDir = self::baseDir();

        // Defaults from config-build.json, then CLI options on top.
        $opts = [];
        $configPath = $baseDir . DIRECTORY_SEPARATOR . self::CONFIG_FILE;
        if (empty($cli['no-config']) && is_file($configPath)) {
            $config = self::readConfig($configPath);
            if ($config !== null) {
                $useConfig = !empty($cli['auto']) || ConsoleInput::askYesNo(
                    'Found ' . self::CONFIG_FILE . '. Build with it?'
                );
                if ($useConfig) {
                    $opts = $config;
                }
            }
        }
        foreach (['output', 'stub-file', 'stub-string', 'force'] as $key) {
            if (isset($cli[$key])) {
                $opts[$key] = $cli[$key];
            }
        }
        foreach (['include', 'ignore', 'root-extras'] as $key) {
            if (isset($cli[$key])) {
                $opts[$key] = self::csv((string) $cli[$key]);
            }
        }
        $opts['verbose'] = !empty($cli['verbose']);
        if (isset($opts['stub-file']) && isset($cli['stub-string'])) {
            unset($opts['stub-file']);
        }

        // Output file
        $output = self::askOutput($opts, $baseDir);
        if ($output === null) {
            echo "Aborted.\n";
            return;
        }
        $outputPath = $baseDir . DIRECTORY_SEPARATOR . $output;

        // Files
        $includes = $opts['include'] ?? [];
        if (empty($includes)) {
            $includes = self::csv(ConsoleInput::prompt('Folders/files to include, comma-separated (e.g. app,public,src,vendor)'));
            if (empty($includes)) {
                echo "Aborted: nothing to include.\n";
                return;
            }
        }
        $rootExtras = $opts['root-extras']
            ?? self::csv(ConsoleInput::prompt('Root files to add, comma-separated (empty for none)', ''));

        $files = self::collectFiles($includes, $baseDir, $opts['ignore'] ?? []);
        foreach ($rootExtras as $name) {
            $path = $baseDir . DIRECTORY_SEPARATOR . $name;
            if (!is_file($path)) {
                echo cli_yellow("Warning: root file not found: {$name}\n");
                continue;
            }
            $rel = self::normalize($name);
            if (in_array($rel, $files, true)) {
                echo cli_yellow("Warning: skipping duplicate entry {$rel}\n");
                continue;
            }
            $files[$path] = $rel;
        }

        // Stub
        $stub = self::resolveStub($opts, $baseDir, $output, $files);
        if ($stub === null) {
            echo "Aborted.\n";
            return;
        }

        try {
            if (file_exists($outputPath)) {
                unlink($outputPath);
            }
            $phar = new \Phar($outputPath, 0, $output);
            $phar->startBuffering();

            echo 'Adding files (' . count($files) . ")...\n";
            $map = [];
            foreach ($files as $full => $rel) {
                if (!empty($opts['verbose'])) {
                    echo cli_gray("[ADD] {$rel}\n");
                }
                $map[$rel] = $full;
            }
            // One pass: much faster than addFile() per file on large trees (vendor/).
            $phar->buildFromIterator(new \ArrayIterator($map));

            $phar->setStub($stub);
            $phar->stopBuffering();

            echo cli_green("PHAR built: {$outputPath} (" . self::size((int) filesize($outputPath)) . ")\n");
        } catch (\Throwable $e) {
            self::fail('PHAR build failed: ' . $e->getMessage());
        }
    }

    /**
     * Map config-build.json to build options.
     */
    private static function readConfig(string $path): ?array
    {
        $json = json_decode((string) file_get_contents($path), true);
        if (!is_array($json)) {
            echo cli_yellow(self::CONFIG_FILE . " is not valid JSON; ignoring it.\n");
            return null;
        }

        // Each value may be a string or a one-element list ("name": ["VLight"]).
        $first = fn($v) => is_array($v) ? ($v[0] ?? null) : $v;

        $opts = [];
        if ($name = $first($json['name'] ?? null)) {
            $opts['output'] = self::withPharExtension((string) $name);
        }
        if (isset($json['override'])) {
            $opts['force'] = (bool) $json['override'];
        }
        foreach (['path' => 'include', 'ignore' => 'ignore', 'root' => 'root-extras'] as $from => $to) {
            if (!empty($json[$from]) && is_array($json[$from])) {
                $opts[$to] = $json[$from];
            }
        }
        if ($stub = $first($json['stub'] ?? null)) {
            $opts[str_starts_with((string) $stub, '<?php') ? 'stub-string' : 'stub-file'] = (string) $stub;
        }
        return $opts;
    }

    /**
     * Decide the output file name, asking when needed. Null means cancelled.
     */
    private static function askOutput(array $opts, string $baseDir): ?string
    {
        $output = isset($opts['output']) && $opts['output'] !== true ? (string) $opts['output'] : '';

        while (true) {
            if (trim($output) === '') {
                $output = trim(ConsoleInput::prompt("Output file name (type 'q' to cancel)", 'app.phar'));
                if (strtolower($output) === 'q') {
                    return null;
                }
            }
            if (str_contains($output, '/') || str_contains($output, '\\')) {
                echo cli_red("Enter a file name only, without folders.\n");
                $output = '';
                continue;
            }
            $output = self::withPharExtension($output);

            if (!file_exists($baseDir . DIRECTORY_SEPARATOR . $output)
                || !empty($opts['force'])
                || ConsoleInput::confirm("{$output} exists. Overwrite?")
            ) {
                return $output;
            }
            $output = '';
        }
    }

    /**
     * Build the stub from options, asking when none is given. Null means cancelled.
     */
    private static function resolveStub(array $opts, string $baseDir, string $output, array $files): ?string
    {
        $stubFile = $opts['stub-file'] ?? null;
        $stubString = $opts['stub-string'] ?? null;

        if ($stubFile === null && $stubString === null) {
            $choice = ConsoleInput::select('No stub given. Choose the stub source', [
                '1' => 'Entry file inside the archive (e.g. vli)',
                '2' => 'Type stub code',
                'q' => 'Cancel',
            ], '1');
            if ($choice === 'q') {
                return null;
            }
            if ($choice === '1') {
                $stubFile = ConsoleInput::prompt('Entry file (relative to project root)', 'vli');
            } else {
                echo "Enter stub code. Finish with a line containing only END\n";
                $lines = [];
                while (($line = fgets(STDIN)) !== false && rtrim($line, "\r\n") !== 'END') {
                    $lines[] = rtrim($line, "\r\n");
                }
                $stubString = implode("\n", $lines);
            }
        }

        if ($stubString !== null) {
            if (!str_contains($stubString, '__HALT_COMPILER')) {
                self::fail('The stub code must contain __HALT_COMPILER();');
            }
            echo "Using the given stub code.\n";
            return $stubString;
        }

        if (!is_file($baseDir . DIRECTORY_SEPARATOR . $stubFile)) {
            self::fail("Stub file not found: {$stubFile}");
        }
        $content = (string) file_get_contents($baseDir . DIRECTORY_SEPARATOR . $stubFile);
        if (str_contains($content, '__HALT_COMPILER')) {
            echo "Using stub file {$stubFile} as-is.\n";
            return $content;
        }

        $rel = self::normalize($stubFile);
        if (!in_array($rel, $files, true)) {
            echo cli_yellow("Warning: {$rel} is not among the packed files; add it with --include or --root-extras, or the PHAR won't start.\n");
        }
        echo "Stub runs phar://{$output}/{$rel}\n";
        return "#!/usr/bin/env php\n"
            . "<?php Phar::mapPhar('{$output}'); require 'phar://{$output}/{$rel}'; __HALT_COMPILER();";
    }

    /**
     * @return array<string,string> absolute path => path inside the archive
     */
    private static function collectFiles(array $includes, string $baseDir, array $ignores): array
    {
        $ignores = array_filter(array_map(fn($i) => rtrim(self::normalize($i), '/'), $ignores));
        $isIgnored = function (string $rel) use ($ignores): bool {
            foreach ($ignores as $ig) {
                if ($rel === $ig || str_starts_with($rel, $ig . '/')) {
                    return true;
                }
            }
            return false;
        };

        $files = [];
        foreach ($includes as $inc) {
            $full = $baseDir . DIRECTORY_SEPARATOR . trim($inc);
            if (is_file($full)) {
                $paths = [$full];
            } elseif (is_dir($full)) {
                $paths = [];
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($it as $file) {
                    if ($file->isFile()) {
                        $paths[] = $file->getPathname();
                    }
                }
            } else {
                echo cli_yellow("Warning: include path not found: {$inc}\n");
                continue;
            }

            foreach ($paths as $path) {
                $rel = self::normalize(substr($path, strlen($baseDir) + 1));
                if (!$isIgnored($rel)) {
                    $files[$path] = $rel;
                }
            }
        }
        return $files;
    }

    /* ----- View ----- */

    public static function view(array $args): void
    {
        $opts = self::parseArgs($args);
        $pharPath = self::resolvePhar($opts);

        try {
            $phar = new \Phar($pharPath);
        } catch (\Throwable $e) {
            self::fail('Cannot open PHAR: ' . $e->getMessage());
        }

        if (!empty($opts['file']) && $opts['file'] !== true) {
            $inner = self::normalize((string) $opts['file']);
            // Read through the phar:// stream: Phar::offsetGet() is typed as SplFileInfo,
            // which has no getContent().
            $innerPath = 'phar://' . str_replace('\\', '/', (string) realpath($pharPath)) . '/' . $inner;
            if (is_dir($innerPath)) {
                self::fail("{$inner} is a folder; use --list to see its files.");
            }
            $content = is_file($innerPath) ? file_get_contents($innerPath) : false;
            if ($content === false) {
                self::fail("File not found in archive: {$inner}");
            }
            echo $content;
            return;
        }

        if (!empty($opts['stub'])) {
            echo $phar->getStub() . "\n";
            return;
        }

        $prefix = 'phar://' . str_replace('\\', '/', realpath($pharPath)) . '/';
        $entries = [];
        $total = 0;
        foreach (new \RecursiveIteratorIterator($phar) as $file) {
            /** @var \PharFileInfo $file */
            $rel = substr(str_replace('\\', '/', $file->getPathname()), strlen($prefix));
            $entries[$rel] = $file->getSize();
            $total += $file->getSize();
        }
        ksort($entries);

        if (!empty($opts['list'])) {
            $width = max(array_map(fn($s) => strlen(self::size($s)), $entries ?: [0])) ?: 1;
            foreach ($entries as $rel => $size) {
                echo str_pad(self::size($size), $width, ' ', STR_PAD_LEFT) . "  {$rel}\n";
            }
            echo cli_gray(count($entries) . ' files, ' . self::size($total) . "\n");
            return;
        }

        $signature = $phar->getSignature();
        $stubLines = count(preg_split('/\R/', trim($phar->getStub())) ?: []);

        // Top-level folders, with file counts
        $top = [];
        foreach (array_keys($entries) as $rel) {
            $head = explode('/', $rel, 2);
            $key = count($head) > 1 ? $head[0] . '/' : $head[0];
            $top[$key] = ($top[$key] ?? 0) + 1;
        }
        ksort($top);

        echo cli_cyan(basename($pharPath) . "\n");
        echo '  Path         ' . realpath($pharPath) . "\n";
        echo '  Archive size ' . self::size((int) filesize($pharPath)) . "\n";
        echo '  Files        ' . count($entries) . ' (' . self::size($total) . " uncompressed)\n";
        echo '  API version  ' . $phar->getVersion() . "\n";
        echo '  Signature    ' . ($signature ? $signature['hash_type'] . ' ' . substr($signature['hash'], 0, 16) . '...' : 'none') . "\n";
        echo '  Stub         ' . $stubLines . " line(s)  (--stub to print)\n";
        if ($phar->hasMetadata()) {
            echo '  Metadata     ' . json_encode($phar->getMetadata()) . "\n";
        }
        echo "  Contents\n";
        foreach ($top as $name => $n) {
            echo '    ' . str_pad($name, 24) . $n . ($n === 1 ? " file\n" : " files\n");
        }
        echo cli_gray("Use --list for every file, --file=PATH to print one.\n");
    }

    /* ----- Extract ----- */

    public static function extract(array $args): void
    {
        $opts = self::parseArgs($args);
        $pharPath = self::resolvePhar($opts);

        $dest = isset($opts['output']) && $opts['output'] !== true
            ? (string) $opts['output']
            : pathinfo($pharPath, PATHINFO_FILENAME) . '-extracted';
        $only = isset($opts['only']) && $opts['only'] !== true ? self::csv((string) $opts['only']) : null;
        $overwrite = !empty($opts['force']);

        if (!is_dir($dest) && !mkdir($dest, 0777, true)) {
            self::fail("Cannot create folder: {$dest}");
        }

        try {
            $phar = new \Phar($pharPath);
            echo "Extracting {$pharPath} to {$dest}" . ($overwrite ? ' (overwrite)' : '') . "...\n";
            $phar->extractTo($dest, $only ? array_map([self::class, 'normalize'], $only) : null, $overwrite);
            echo cli_green("Extraction complete.\n");
        } catch (\Throwable $e) {
            self::fail('Extraction failed: ' . $e->getMessage()
                . ($overwrite ? '' : ' (use --force to overwrite existing files)'));
        }
    }

    /* ----- Helpers ----- */

    /**
     * Parse `--key=value`, `--flag` and positional arguments (positional ones go under index 0, 1, ...).
     */
    private static function parseArgs(array $args): array
    {
        $opts = [];
        $positional = 0;
        foreach ($args as $arg) {
            if (str_starts_with($arg, '--')) {
                $parts = explode('=', substr($arg, 2), 2);
                $opts[$parts[0]] = $parts[1] ?? true;
            } else {
                $opts[$positional++] = $arg;
            }
        }
        return $opts;
    }

    /**
     * Find the PHAR to view/extract from --phar or the first argument, asking when missing.
     */
    private static function resolvePhar(array $opts)
    {
        if (!extension_loaded('phar')) {
            self::fail('The phar extension is not loaded.');
        }

        $arg = $opts['phar'] ?? $opts[0] ?? null;
        if ($arg === null || $arg === true || trim((string) $arg) === '') {
            $arg = ConsoleInput::prompt('PHAR file (relative to project root)', null, ConsoleInput::validateNotEmpty());
        }
        $arg = (string) $arg;

        foreach ([$arg, self::baseDir() . DIRECTORY_SEPARATOR . $arg] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        self::fail("PHAR file not found: {$arg}");
    }

    private static function baseDir(): string
    {
        return rtrim(defined('ROOT_DIR') ? ROOT_DIR : (string) getcwd(), '/\\');
    }

    private static function csv(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn($v) => $v !== ''));
    }

    private static function normalize(string $path): string
    {
        return str_replace('\\', '/', ltrim($path, '/\\'));
    }

    private static function withPharExtension(string $name): string
    {
        return str_ends_with($name, '.phar') ? $name : $name . '.phar';
    }

    private static function size(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }
        return ($i === 0 ? (string) $bytes : number_format($value, 1)) . ' ' . $units[$i];
    }

    /**
     * Print an error and exit with status 1.
     * @return never
     */
    private static function fail(string $message): void
    {
        echo cli_red($message . "\n");
        exit(1);
    }
}
