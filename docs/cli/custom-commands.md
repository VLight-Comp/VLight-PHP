# Writing Commands

Your commands are registered in `app/Router/command/command.php`, where `$cli` (a `VLight\Application\Command`) is ready to use.

```php
// app/Router/command/command.php
$cli->register('greet', function (array $argv) {
    $name = $argv[2] ?? 'world';
    echo "Hello, {$name}!\n";
})->info('Say hello');
```

```bash
php vli greet Ada      # Hello, Ada!
```

## The handler

The handler receives `$argv`: `$argv[0]` is `vli`, `$argv[1]` the command name, and your arguments start at `$argv[2]`.

| Handler form | Example |
|--------------|---------|
| Closure | `function (array $argv) { … }` |
| Static method | `[\App\Command\Report::class, 'handle']` |
| Invokable class name | `\App\Command\Cleanup::class` (instantiated, then called with `$argv`) |

A command class:

```php
<?php
// app/Command/PostCount.php
namespace App\Command;

use App\Model\Post;
use VLight\Command\Helper\ConsoleInput;
use VLight\Command\Helper\ConsoleOutput;

class PostCount
{
    public static function handle(array $argv = []): void
    {
        $author = $argv[2] ?? ConsoleInput::prompt('Author id', null, ConsoleInput::validateNumber());
        $count  = count((new Post())->where('author_id', $author)->fetchAll());

        ConsoleOutput::success("Author #{$author} has {$count} posts.");
    }
}
```

```php
$cli->register('post:count', [\App\Command\PostCount::class, 'handle'])->info('Count posts by author');
```

## Options

Parse `--key=value` flags from `$argv` yourself, or use `getopt()`:

```php
$cli->register('import', function (array $argv) {
    $opts = getopt('', ['file:', 'dry-run']);
    $file = $opts['file'] ?? 'data.csv';
    $dry  = isset($opts['dry-run']);
    // …
});
```

## Aliases and descriptions

```php
$cli->register('websocket:server', $handler)->info('Start the chat server');
$cli->registerAlias('ws:server', 'websocket:server')->infoAlias('websocket:server');
```

`$cli->hasCommand('name')` tells whether a command exists.

## Input

`VLight\Command\Helper\ConsoleInput`:

```php
use VLight\Command\Helper\ConsoleInput;

$name  = ConsoleInput::prompt('Your name', 'Guest');                        // with a default
$email = ConsoleInput::prompt('E-mail', null, ConsoleInput::validateEmail());  // re-asks until valid
$ok    = ConsoleInput::askYesNo('Continue?');                               // default yes
$sure  = ConsoleInput::confirm('Delete everything?');                       // default no
$env   = ConsoleInput::select('Environment', ['1' => 'Dev', '2' => 'Prod'], '1');  // returns the key
$pass  = ConsoleInput::promptSecret('Password');                            // hidden (not on Windows)
```

Validators for `prompt()`: `validateNotEmpty()`, `validateString()`, `validateNumber()`, `validateEmail()`, `validateUrl()`, `validateRegex($pattern)`. A custom validator is a callable that returns `true`, or an error message string.

`askChoice($question, $choices, $correctIndex)` asks a multiple-choice question and returns whether the answer was right (used by the `quiz` example).

## Output

`VLight\Command\Helper\ConsoleOutput` prints labelled, colored lines:

```php
use VLight\Command\Helper\ConsoleOutput;

ConsoleOutput::info('Starting import');     // [INFO]
ConsoleOutput::success('Done');             // [OK]   (alias: ok)
ConsoleOutput::warning('3 rows skipped');   // [WARN]
ConsoleOutput::error('File not found');     // [ERROR] (alias: fail)
ConsoleOutput::muted('details…');           // gray
ConsoleOutput::enableColors(false);         // plain text, e.g. for log files
```

Or color a string with the helpers: `cli_green()`, `cli_red()`, `cli_yellow()`, `cli_blue()`, `cli_cyan()`, `cli_gray()`.

```php
echo cli_green("Saved\n");
```

## Exit codes

End with `exit(1)` (or any non-zero code) on failure, so scripts and CI can tell:

```php
if (!is_file($file)) {
    ConsoleOutput::error("Missing {$file}");
    exit(1);
}
```

## Scaffolding

`php vli add:command --name=Report` creates `src/Command/ReportCommand.php` in the framework's `VLight\Command` namespace. For application commands, creating the class in `app/Command/` by hand (as above) keeps your code separate from the framework.
