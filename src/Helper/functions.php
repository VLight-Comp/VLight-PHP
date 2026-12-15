<?php

use VLight\Application\Router;
use VLight\Application\View;
use VLight\Application\Session;

if (!function_exists('old')) {
    /**
     * Get old input value from the previous request.
     * @param mixed $default
     * @return mixed|null
     */
    function old(string $key, $default = null)
    {
        if (isset($GLOBALS['old'][$key])) {
            return $GLOBALS['old'][$key];
        }
        if (isset($GLOBALS['old']) && is_array($GLOBALS['old']) && array_key_exists($key, $GLOBALS['old'])) {
            return $GLOBALS['old'][$key];
        }
        return $default;
    }
}

if (!function_exists('jslog')) {
    /**
     * Log data to the browser console for debugging purposes.
     *
     * @param mixed $data The data to be logged. It will be converted to JSON format.
     */
    function jslog($data): void
    {
        echo '<script>';
        echo 'console.log(' . json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        ) . ');';
        echo '</script>';
    }
}

if (!function_exists('dd')) {
    /**
     * Dump and die. A faster coding alternative to var_dump().
     * 
     * Supports multiple variables.
     * @param mixed ...$vars
     * @return never
     */
    function dd(...$vars)
    {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
        $file = $backtrace[0]['file'] ?? '';
        $line = $backtrace[0]['line'] ?? 0;
        $src = '';
        if ($file && $line) {
            $lines = @file($file);
            if ($lines && isset($lines[$line - 1])) {
                $src = $lines[$line - 1];
            }
        }
        $varNames = [];
        if (preg_match('/dd\((.*)\)/', $src, $m)) {
            $varNames = array_map('trim', explode(',', $m[1]));
        }
        $output = '';
        if ($vars === [] && $varNames === []) {
            $output = "Variable does not exist!\n";
        }
        foreach ($varNames as $i => $raw) {
            $raw = trim($raw);
            if (preg_match('/^[$][a-zA-Z_]\w*$/', $raw)) {
                if (array_key_exists($i, $vars)) {
                    $output .= $raw . ' = ' . craft_custom_var_dump($vars[$i]) . "\n";
                } else {
                    $output .= $raw . ' = *UNDEFINED*' . "\n";
                }
            } elseif (array_key_exists($i, $vars)) {
                $output .= $raw . ' = ' . craft_custom_var_dump($vars[$i]) . "\n";
            } else {
                $output .= '*UNDEFINED*' . "\n";
            }
        }

        if (count($vars) > count($varNames)) {
            $counter = count($vars);
            for ($j = count($varNames); $j < $counter; $j++) {
                $output .= craft_custom_var_dump($vars[$j]) . "\n";
            }
        }
        $isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
        if ($isCli) {
            echo $output . PHP_EOL;
        } else {
            echo '<pre style="background:#222;color:#eee;padding:5px 10px;border-radius:8px;overflow:auto;font-size:13px;line-height:1.2;box-shadow:0 2px 8px #0002;">' . $output . '</pre>';
        }
        die();
    }
}

if (!function_exists('dump')) {
    /**
     * Dump only. A faster coding alternative to var_dump().
     * 
     * Supports multiple variables.
     * @param mixed ...$vars
     * @return void
     */
    function dump(...$vars)
    {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
        $file = $backtrace[0]['file'] ?? '';
        $line = $backtrace[0]['line'] ?? 0;
        $src = '';
        if ($file && $line) {
            $lines = @file($file);
            if ($lines && isset($lines[$line - 1])) {
                $src = $lines[$line - 1];
            }
        }
        $varNames = [];
        if (preg_match('/dump\((.*)\)/', $src, $m)) {
            $varNames = array_map('trim', explode(',', $m[1]));
        }
        $output = '';
        if ($vars === [] && $varNames === []) {
            $output = "Variable does not exist!\n";
        }
        foreach ($varNames as $i => $raw) {
            $raw = trim($raw);
            if (preg_match('/^[$][a-zA-Z_]\w*$/', $raw)) {
                if (array_key_exists($i, $vars)) {
                    $output .= $raw . ' = ' . craft_custom_var_dump($vars[$i]) . "\n";
                } else {
                    $output .= $raw . ' = *UNDEFINED*' . "\n";
                }
            } elseif (array_key_exists($i, $vars)) {
                $output .= $raw . ' = ' . craft_custom_var_dump($vars[$i]) . "\n";
            } else {
                $output .= '*UNDEFINED*' . "\n";
            }
        }

        if (count($vars) > count($varNames)) {
            $counter = count($vars);
            for ($j = count($varNames); $j < $counter; $j++) {
                $output .= craft_custom_var_dump($vars[$j]) . "\n";
            }
        }
        $isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
        if ($isCli) {
            echo $output . PHP_EOL;
        } else {
            echo '<pre style="background:#222;color:#eee;padding:5px 10px;border-radius:8px;overflow:auto;font-size:13px;line-height:1.2;box-shadow:0 2px 8px #0002;">' . $output . '</pre>';
        }
    }
}

if(!function_exists('dumpJson')) {
    /**
     * Dump variable as JSON for debugging purposes.
     * @param mixed $var The variable to dump.
     */
    function dumpJson($var): void
    {

    }
}

/**
 * Custom var_dump function that supports HTML output and recursion detection.
 *
 * @param mixed $var The variable to dump.
 * @param int $indent The current indentation level.
 * @param array $references Array to track references for recursion detection.
 */
function craft_custom_var_dump($var, $indent = 0, &$references = []): string
{
    $indentation = str_repeat("  ", $indent);
    $varKey = null;
    $isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');

    $ansi = function(string $text, string $color) use ($isCli): string {
        if (!$isCli) {
            return $text;
        }
        $map = [
            'gray' => "\033[0;37m",
            'magenta' => "\033[0;35m",
            'cyan' => "\033[0;36m",
            'green' => "\033[0;32m",
            'yellow' => "\033[0;33m",
            'blue' => "\033[0;34m",
            'red' => "\033[0;31m",
            'reset' => "\033[0m",
        ];
        return ($map[$color] ?? '') . $text . ($map['reset'] ?? '');
    };

    $htmlWrap = function(string $text, string $color) use ($isCli): string {
        if ($isCli) {
            return $text;
        }
        $map = [
            'gray' => '#888888',
            'magenta' => '#b14c9c',
            'cyan' => '#00aabb',
            'green' => '#2aa198',
            'yellow' => '#b58900',
            'blue' => '#268bd2',
            'red' => '#dc322f',
        ];
        $esc = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<span style="color: ' . ($map[$color] ?? '#000') . '">' . $esc . '</span>';
    };

    $colorize = (fn(string $text, string $color): string => $isCli ? $ansi($text, $color) : $htmlWrap($text, $color));
    if (is_object($var)) {
        $varKey = spl_object_id($var);
    } elseif (is_array($var)) {
        $varKey = md5(json_encode($var, JSON_PARTIAL_OUTPUT_ON_ERROR));
    }
    if ($varKey && in_array($varKey, $references)) {
        return "{$indentation}" . $colorize("*RECURSION*", 'red') . "\n";
    }
    if ($varKey) {
        $references[] = $varKey;
    }

    $out = '';
    if (is_null($var)) {
        $out = "{$indentation}" . $colorize('NULL', 'gray') . "\n";
    } elseif (is_bool($var)) {
        $out = "{$indentation}" . $colorize('bool(' . ($var ? 'true' : 'false') . ')', 'magenta') . "\n";
    } elseif (is_int($var)) {
        $out = "{$indentation}" . $colorize('int(' . $var . ')', 'cyan') . "\n";
    } elseif (is_float($var)) {
        $out = "{$indentation}" . $colorize('float(' . $var . ')', 'cyan') . "\n";
    } elseif (is_string($var)) {
        $str = '"' . $var . '"';
        $out = "{$indentation}" . $colorize('string(' . strlen($var) . ') ', 'green') . $colorize($str, 'green') . "\n";
    } elseif (is_array($var)) {
        $out = "{$indentation}" . $colorize('array(' . count($var) . ') {', 'yellow') . "\n";
        foreach ($var as $key => $value) {
            $keyText = is_string($key) ? '"' . $key . '"' : (string)$key;
            $line = "{$indentation}  [" . $colorize($keyText, 'blue') . "]=>\n";
            $out .= $line . craft_custom_var_dump($value, $indent + 1, $references);
        }
        $out .= "{$indentation}" . $colorize('}', 'yellow') . "\n";
    } elseif (is_object($var)) {
        $className = $var::class;
        $out = "{$indentation}" . $colorize('object(' . $className . ') {', 'blue') . "\n";
        $properties = (array) $var;
        foreach ($properties as $key => $value) {
            $line = "{$indentation}  [" . $colorize((string)$key, 'blue') . "]=>\n";
            $out .= $line . craft_custom_var_dump($value, $indent + 1, $references);
        }
        $out .= "{$indentation}" . $colorize('}', 'blue') . "\n";
    } elseif (is_resource($var)) {
        $out = "{$indentation}" . $colorize('resource(' . get_resource_type($var) . ')', 'red') . "\n";
    } else {
        $out = "{$indentation}" . $colorize('unknown type', 'red') . "\n";
    }
    return $out;
}

if (!function_exists('redirect')) {
    /**
     * Redirect helper:
     * - redirect()->route('name') : Redirect to a named route.
     * - redirect($url) : Redirect to a specific URL.
     * @param string|null $url URL to redirect to.
     * @return object|void
     */
    function redirect(?string $url = null)
    {
        if ($url !== null) {
            header('Location: ' . $url);
            exit;
        }
        return new class {
            /**
             * Redirect to a named route.
             */
            public function route($name, $params = [])
            {
                $url = route($name, $params);
                header('Location: ' . $url);
                exit;
            }
            /**
             * Redirect to a specific URL.
             */
            public function to($url)
            {
                header('Location: ' . $url);
                exit;
            }
        };
    }
}

if (!function_exists('route')) {
    /**
     * Generate a URL for a named route.
     *
     * @param string $name The route name.
     * @param array $params The route parameters.
     * @return string|null The generated URL or null if the route does not exist.
     */
    function route(string $name, array $params = []): ?string
    {
        return Router::route($name, $params);
    }
}

if (!function_exists('session')) {
    /**
     * Helper function for session get/set.
     * - session($key): get session value.
     * - session($key, $value): set session value.
     *
     * @param string $key The session key.
     * @param mixed|null $value The session value.
     * @return mixed
     */
    function session(string $key, $value = null)
    {
        if ($value === null) {
            return Session::get($key);
        }
        Session::set($key, $value);
    }
}

if (!function_exists("flash")) {
    /**
     * Flash data to session.
     * @param string $key The session flash key.
     * @param mixed $value The session flash value.
     */
    function flash(string $key, $value): void
    {
        Session::flash($key, $value);
    }
}

if (!function_exists('getFlash')) {
    /**
     * Get flash data from session.
     * @return mixed|null
     */
    function getFlash(string $key)
    {
        return Session::getFlash($key);
    }
}

if (!function_exists('getBaseUrl')) {
    /**
     * Get the dynamic base URL of the application.
     */
    function getBaseUrl(): string
    {
        $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? $_SERVER['HTTP_X_FORWARDED_SCHEME'] ?? null;
        $forwardedHost = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_X_FORWARDED_SERVER'] ?? null;
        $forwardedPort = $_SERVER['HTTP_X_FORWARDED_PORT'] ?? null;

        $scheme = $forwardedProto
            ? strtolower(strtok((string) $forwardedProto, ','))
            : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http");

        $host = $forwardedHost ? trim(strtok((string) $forwardedHost, ',')) : ($_SERVER['HTTP_HOST'] ?? 'localhost');
        if ($forwardedPort && !preg_match('/:\d+$/', $host)) {
            $port = trim((string) $forwardedPort);
            $isDefaultPort = ($scheme === 'https' && $port === '443') || ($scheme === 'http' && $port === '80');
            if (!$isDefaultPort) {
                $host .= ':' . $port;
            }
        }

        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/';
        $basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

        return $scheme . '://' . $host . ($basePath === '' ? '/' : $basePath . '/');
    }
}

if (!function_exists('csrf_field')) {
    /**
     * Generate a hidden input field with CSRF token.
     */
    function csrf_field(): string
    {
        $token = TokenGenerator::csrf_generate();
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('view')) {
    /**
     * Render a view file with optional data.
     * @param string $view The view file name (without .php).
     * @param array $data The data to pass to the view.
     * @return string The rendered view content.
     * @throws Exception If the view file does not exist.
     */
    function view(string $view, array $data = []): string
    {
        return View::render($view, $data);
    }
}

/**
 * Set CORS headers for API responses.
 *
 * Origins come from CORS_ALLOWED_ORIGINS (comma-separated, e.g.
 * "https://app.example.com,https://admin.example.com"):
 * - a listed origin is echoed back, with credentials (cookies) allowed;
 * - "*" allows every origin, but without credentials;
 * - anything else (or an empty list) gets no CORS headers, so browsers block it.
 */
function setApiCorsHeaders(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;

    if ($origin !== null) {
        $allowed = array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))));
        header('Vary: Origin', false);

        $match = in_array(rtrim($origin, '/'), array_map(fn ($o) => rtrim($o, '/'), $allowed), true);
        if ($match || in_array('*', $allowed, true)) {
            header('Access-Control-Allow-Origin: ' . ($match ? $origin : '*'));
            if ($match) {
                header('Access-Control-Allow-Credentials: true');
            }
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
            header('Access-Control-Max-Age: 86400');
        }
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

if (!function_exists('asset')) {
    /**
     * Generate a URL for an asset.
     * @param string $path The asset path relative to the public directory.
     * @return string The full URL to the asset.
     */
    function asset(string $path = ''): string
    {
        return getBaseUrl() . ltrim($path, '/');
    }

    if (!function_exists('dump_stack_track')) {
        /**
         * Print a readable stack trace without stopping execution.
         * Useful for tracing call flow when an error isn't obvious.
         *
         * @param int $limit Maximum frames to show.
         * @param bool $return When true, return the output string instead of echoing.
         * @param bool|null $asHtml Force HTML output when true, CLI output when false. Null auto-detects.
         * @return string|null
         */
        function dump_stack_track(int $limit = 50, bool $return = false, ?bool $asHtml = null)
        {
            $isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
            if ($asHtml === null) {
                $asHtml = !$isCli;
            }

            $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
            // remove current frame (this function)
            array_shift($backtrace);

            $out = '';
            $idx = 1;
            foreach ($backtrace as $frame) {
                if ($idx > $limit) {
                    break;
                }
                $file = $frame['file'] ?? '[internal]';
                $line = $frame['line'] ?? 0;
                $func = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');
                $out .= "#{$idx} {$func} called at {$file}:{$line}\n";

                if ($file !== '[internal]' && is_readable($file) && $line > 0) {
                    $lines = @file($file);
                    if ($lines) {
                        $start = max(0, $line - 3);
                        $end = min(count($lines), $line + 2);
                        for ($ln = $start; $ln < $end; $ln++) {
                            $prefix = ($ln + 1 === $line) ? '=> ' : '   ';
                            $out .= sprintf("%s%4d: %s\n", $prefix, $ln + 1, rtrim($lines[$ln]));
                        }
                    }
                }
                $out .= "\n";
                $idx++;
            }

            if ($asHtml) {
                $html = '<pre style="background:#111;color:#eee;padding:10px;border-radius:6px;overflow:auto;font-size:13px;line-height:1.3;">' . htmlspecialchars($out, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
                if ($return) {
                    return $html;
                }
                echo $html;
                return null;
            }

            if ($return) {
                return $out;
            }

            // CLI: print to stdout
            echo $out . PHP_EOL;
            return null;
        }
    }
}
