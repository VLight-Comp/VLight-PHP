<?php

use App\Chat\Chat;
use App\Middleware\UserAuthencation;
use VLight\Application\Command;
use VLight\Application\DB;

UserAuthencation::sign();

if (!isset($cli) || !($cli instanceof Command)) {
    $cli = new Command();
}

$cli->register('hello', [\App\Command\Hello::class, 'handle']);
$cli->register('choice', [\App\Command\Hello::class, 'choice']);
$cli->register('hi', [\App\Command\Hello::class, 'handle']);

$cli->register('sample', [\App\Command\Sample::class, 'handle']);
$cli->register('quiz', [\App\Command\Sample::class, 'quiz']);
$cli->register('try-connect-sql', [\App\Command\Sample::class, 'tryConnectSQL']);
$cli->register('try-connect-db', [\App\Command\Sample::class, 'tryConnectDB']);

$cli->register('mail', function () {
    try {
        $mail = new VLight\Application\Mail();
        $mail->to(email: 'dat@dmailer.local')
            ->subject(subject: 'Test Email from VLight Mailer 2.0')
            ->view('emails.mail');
        $mail->send();
        echo cli_green("Email sent successfully.\n");
    } catch (Exception $e) {
        echo cli_red("Failed to send email: " . $e->getMessage() . "\n");
    }
});

$cli->register('benchmark:sort', [\App\Command\BenchmarkSort::class, 'handle']);

$cli->register('websocket:server', function () {

    $options = getopt('', ['host:', 'port:']);
    $host = $options['host'] ?? '0.0.0.0';
    $port = isset($options['port']) ? (int) $options['port'] : 9501;

    $chat = new Chat($host, $port);
    $chat->start();
});

$cli->registerAlias('ws:server', 'websocket:server');

$cli->register('env', function () {
    throw new \Exception('The "env" command is no longer available.');
});

$cli->register('test:db', function () {
$users = DB::mapper()
    ->table('users')
    ->all();

dump($users);
});

$aiAsk = function (array $argv, ?string $provider = null) {
    $words = [];
    foreach (array_slice($argv, 2) as $arg) {
        if (str_starts_with($arg, '--provider=')) {
            $provider = substr($arg, 11);
        } else {
            $words[] = $arg;
        }
    }
    $prompt = trim(implode(' ', $words))
        ?: 'Hello! Can you provide a brief summary of the latest advancements in AI research?';

    try {
        $response = VLight\Application\AI::make($provider)->stream($prompt, function (string $text) {
            echo $text;
        });
        echo "\n";

        if ($response->isRefusal()) {
            echo cli_red("The model declined this request.\n");
        } elseif ($response->isTruncated()) {
            echo cli_red("(Answer cut off: max_tokens reached.)\n");
        }
    } catch (VLight\AI\Exceptions\BadResponseException $e) {
        $hint = match (true) {
            $e->isAuthError()                            => 'Check the API key for this provider in .env.',
            str_contains($e->getMessage(), 'credit balance') => 'Add credits in the Claude Console: Plans & Billing.',
            str_contains($e->getMessage(), 'quota')          => 'Check the plan and billing for this provider.',
            $e->isRateLimited() || $e->isOverloaded()    => 'Try again in a moment.',
            default                                      => '',
        };
        echo cli_red($e->getMessage() . "\n");
        if ($hint !== '') {
            echo $hint . "\n";
        }
        if ($e->getRequestId()) {
            echo 'Request id: ' . $e->getRequestId() . "\n";
        }
    } catch (VLight\AI\Exceptions\AIException $e) {
        echo cli_red('AI error: ' . $e->getMessage() . "\n");
    }
};

$cli->register('ai:ask', fn(array $argv) => $aiAsk($argv));
$cli->register('claude:ask', fn(array $argv) => $aiAsk($argv, 'claude'));