<?php

namespace VLight\Command;

use VLight\AI\Exceptions\AIException;
use VLight\AI\Exceptions\BadResponseException;
use VLight\Command\Helper\ConsoleInput;
use VLight\Reports\AIAdvisor;

use function array_slice;
use function count;
use function defined;
use function strlen;

/**
 * `php vli report:ai` – ask the AI provider how to fix an error from the VLight Report logs.
 *
 * Usage:
 *   php vli report:ai                     list recent errors and pick one
 *   php vli report:ai 2                   analyse error #2 from the list
 *   php vli report:ai --latest            analyse the newest error
 *   php vli report:ai --log=path/to.log   read a different log file
 *   php vli report:ai --provider=gemini   use another AI provider for this run
 */
class ReportAI
{
    public static function handle(): callable
    {
        return function (array $argv): void {
            $pick = null;
            $latest = false;
            $logFiles = null;
            $provider = null;

            foreach (array_slice($argv, 2) as $arg) {
                if ($arg === '--latest') {
                    $latest = true;
                } elseif (str_starts_with($arg, '--log=')) {
                    $logFiles = [substr($arg, 6)];
                } elseif (str_starts_with($arg, '--provider=')) {
                    $provider = substr($arg, 11);
                } elseif (ctype_digit($arg)) {
                    $pick = (int) $arg;
                } else {
                    echo cli_red("Unknown option: {$arg}\n");
                    echo "Usage: php vli report:ai [number] [--latest] [--log=path] [--provider=name]\n";
                    return;
                }
            }

            $errors = AIAdvisor::recentErrors(10, $logFiles);
            if ($errors === []) {
                echo cli_green("No errors found in " . implode(', ', $logFiles ?? AIAdvisor::defaultLogFiles()) . ".\n");
                return;
            }

            if ($latest) {
                $pick = 1;
            }
            if ($pick === null) {
                echo cli_cyan("Recent errors (newest first):\n");
                $options = [];
                foreach ($errors as $i => $error) {
                    $options[(string) ($i + 1)] = self::summary($error);
                }
                $pick = (int) ConsoleInput::select('Which error should the AI analyse', $options, '1');
            }
            if ($pick < 1 || $pick > count($errors)) {
                echo cli_red("No error #{$pick}. There are " . count($errors) . " in the list.\n");
                return;
            }

            $error = $errors[$pick - 1];
            echo "\n" . cli_cyan("Analysing: ") . self::summary($error) . "\n";
            echo cli_gray("Sending the message, nearby code and stack trace (secrets masked) to the AI provider...\n\n");

            try {
                AIAdvisor::recommend(
                    $error['type'],
                    $error['message'],
                    $error['file'],
                    $error['line'],
                    $error['trace'],
                    /** @return null */
                    function (string $text) {
                        echo $text;
                    },
                    false,
                    $provider
                );
                echo "\n\n" . cli_gray("AI suggestions can be wrong: review before applying.\n");
            } catch (BadResponseException $e) {
                echo cli_red($e->getMessage() . "\n");
                if ($e->getRequestId()) {
                    echo 'Request id: ' . $e->getRequestId() . "\n";
                }
            } catch (AIException $e) {
                echo cli_red('AI error: ' . $e->getMessage() . "\n");
            }
        };
    }

    /** @param array{time:string,type:string,file:string,line:int,message:string,count:int} $error */
    private static function summary(array $error): string
    {
        $message = preg_replace('/\s+/', ' ', $error['message']);
        if (mb_strlen($message) > 90) {
            $message = mb_substr($message, 0, 87) . '...';
        }
        $file = str_replace('\\', '/', $error['file']);
        if (defined('ROOT_DIR')) {
            $root = rtrim(str_replace('\\', '/', ROOT_DIR), '/') . '/';
            if (stripos($file, $root) === 0) {
                $file = substr($file, strlen($root));
            }
        }
        $times = $error['count'] > 1 ? " (x{$error['count']})" : '';

        return "[{$error['time']}] " . strtoupper($error['type']) . " {$file}:{$error['line']} - {$message}{$times}";
    }
}
