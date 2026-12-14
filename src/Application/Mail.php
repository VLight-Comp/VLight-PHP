<?php

namespace VLight\Application;

use VLight\Application\View;

use function defined;
use function is_bool;
use function is_array;
use function in_array;
use function sprintf;

/**
 * **Secure SMTP Mailer**
 *
 * Secure Mail class supporting multiple SMTP providers, CC, BCC, and attachments.
 *
 * Sends an HTML body and a plain text alternative as multipart/alternative.
 * Set MAIL_DRIVER=log to write messages to MAIL_LOG_PATH instead of delivering them.
 */
class Mail
{
    private $smtp_host = "localhost";
    private $smtp_port = 587;
    private $smtp_encryption = 'tls';
    private $smtp_auth = true;
    private $smtp_timeout = 10;
    private $ehlo_domain = 'localhost';
    private $username;
    private $password;
    private $from;
    private $from_name;

    private $to = [];
    private $cc = [];
    private $bcc = [];
    
    private $subject;
    private $body;
    private $text;
    private $attachments = [];
    private $driver = 'smtp';
    private $log_path;
    private const SERVICE_PRESETS = [
        'gmail' => ['host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'google' => ['host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'googlemail' => ['host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'outlook' => ['host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'office365' => ['host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'hotmail' => ['host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'yahoo' => ['host' => 'smtp.mail.yahoo.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'zoho' => ['host' => 'smtp.zoho.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'mailgun' => ['host' => 'smtp.mailgun.org', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'sendgrid' => ['host' => 'smtp.sendgrid.net', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'ses' => ['host' => 'email-smtp.us-east-1.amazonaws.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
        'aws' => ['host' => 'email-smtp.us-east-1.amazonaws.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true],
    ];

    /**
     * Constructor to initialize SMTP settings. If no config is provided, it will attempt to load settings from environment variables. The config array can contain keys like host, port, username, password, from, and fromname.
     * 
     * @param array|null $config Optional configuration array with keys:
     *                           - host: SMTP server host
     *                           - port: SMTP server port
     *                           - username: SMTP username
     *                           - password: SMTP password
     *                           - from: From email address
     *                           - fromname: From name
     *                           - driver: 'smtp' or 'log'
     */
    public function __construct(?array $config = null)
    {
        $config = is_array($config) ? $config : [];

        $service = strtolower(trim((string) (env('MAIL_SERVICE') ?? $config['service'] ?? '')));
        if ($service !== '' && isset(self::SERVICE_PRESETS[$service])) {
            $preset = self::SERVICE_PRESETS[$service];
            $this->smtp_host = $preset['host'];
            $this->smtp_port = $preset['port'];
            $this->smtp_encryption = $preset['encryption'];
            $this->smtp_auth = $preset['auth'];
        }

        $this->smtp_host = env('MAIL_HOST') ?? $config['host'] ?? $this->smtp_host;
        $this->smtp_port = (int) (env('MAIL_PORT') ?? $config['port'] ?? $this->smtp_port);
        $this->smtp_encryption = strtolower((string) (env('MAIL_ENCRYPTION') ?? $config['encryption'] ?? $this->smtp_encryption));
        $this->smtp_auth = $this->toBool(env('MAIL_AUTH') ?? $config['auth'] ?? $this->smtp_auth);
        $this->smtp_timeout = (int) (env('MAIL_TIMEOUT') ?? $config['timeout'] ?? $this->smtp_timeout);
        $this->ehlo_domain = (string) (env('MAIL_EHLO_DOMAIN') ?? $config['ehlo_domain'] ?? gethostname() ?: 'localhost');

        $this->username   = env('MAIL_USERNAME') ?? $config['username'] ?? '';
        $this->password   = env('MAIL_PASSWORD') ?? $config['password'] ?? '';
        $this->from       = env('MAIL_FROM_ADDRESS') ?? $config['from'] ?? $this->username;
        $this->from_name  = env('MAIL_FROM_NAME') ?? $config['fromname'] ?? "No-Reply";

        $this->driver = strtolower(trim((string) (env('MAIL_DRIVER') ?? $config['driver'] ?? 'smtp')));
        $this->log_path = env('MAIL_LOG_PATH') ?? $config['log_path'] ?? null;
    }

    private function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value === 1;
        }
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    private function shouldUseStartTls(): bool
    {
        return in_array($this->smtp_encryption, ['tls', 'starttls'], true);
    }

    /**
     * Sanitize input to prevent Header Injection
     * 
     * @param string $string The input string to sanitize
     * @return string The sanitized string
     */
    private function sanitize(string $string): string
    {
        return str_replace(["\r", "\n"], "", trim($string));
    }

    /* ----- SMTP Communication Helpers ----- */

    /**
     * Send a line to the SMTP server
     * 
     * @param resource $fp The file pointer to the SMTP connection
     * @param string $line The line to send
     */
    private function sendLine($fp, string $line): void
    {
        fwrite($fp, $line . "\r\n");
    }

    /**
     * Read a line from the SMTP server
     * 
     * @param resource $fp The file pointer to the SMTP connection
     * @return string The line read from the server
     * @throws \RuntimeException if reading fails
     */
    private function getLine($fp): string
    {
        $line = fgets($fp, 515);
        if ($line === false) {
            throw new \RuntimeException("SMTP read failed");
        }
        return $line;
    }

    /**
     * Read multiline response from the SMTP server until the last line is reached
     * 
     * @param resource $fp The file pointer to the SMTP connection
     */
    private function getMultiline($fp): void
    {
        while (($line = fgets($fp, 515)) !== false) {
            if (substr($line, 3, 1) !== '-') {
                break;
            }
        }
    }

    /* ----- Recipient Methods ----- */

    /**
     * Add a recipient email address
     * 
     * @param string $email The recipient email address to add
     * @return self Returns the Mail instance for method chaining
     */
    public function to(string $email): self
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->to[] = $email;
        }
        return $this;
    }

    /**
     * Add a CC email address
     * 
     * @param string $email The CC email address to add
     * @return self Returns the Mail instance for method chaining
     */
    public function cc(string $email): self
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->cc[] = $email;
        }
        return $this;
    }

    /**
     * Add a BCC email address
     * 
     * @param string $email The BCC email address to add
     * @return self Returns the Mail instance for method chaining
     */
    public function bcc(string $email): self
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->bcc[] = $email;
        }
        return $this;
    }

    /* ----- Email Content Methods ----- */

    /**
     * Set the email subject
     * 
     * @param string $subject The subject of the email
     * @return self Returns the Mail instance for method chaining
     */
    public function subject(string $subject): self
    {
        $this->subject = $this->sanitize($subject);
        return $this;
    }

    /**
     * Set the email body (HTML)
     * 
     * @param string $body The HTML content of the email body
     * @return self Returns the Mail instance for method chaining
     */
    public function body(string $body): self
    {
        $this->body = $body;
        return $this;
    }

    /**
     * Add an attachment file path with optional original filename.
     * Accepts either a single string (file path) or a file path plus a
     * user-provided filename (useful for uploaded files where tmp_name differs).
     * 
     * @param string $filePath The file path of the attachment
     * @param string|null $fileName Optional original filename to use in the email
     * @return self Returns the Mail instance for method chaining
     */
    public function addAttachment(string $filePath, ?string $fileName = null): self
    {
        if (file_exists($filePath)) {
            $this->attachments[] = [
                'path' => $filePath,
                'name' => $fileName ?? basename($filePath),
            ];
        }
        return $this;
    }

    /**
     * Set the email body as HTML
     * 
     * @param string $html The HTML content to set as the email body
     * @return self Returns the Mail instance for method chaining
     */
    public function html(string $html): self
    {
        $this->body = $html;
        return $this;
    }

    /**
     * Set the plain text alternative of the email.
     *
     * When an HTML body is also set, both are sent as a multipart/alternative
     * message and the reader picks whichever it can display. When no HTML body
     * is set, the email is sent as plain text only. If this is never called, the
     * plain text part is derived from the HTML body automatically.
     * 
     * @param string $text The plain text content
     * @return self Returns the Mail instance for method chaining
     */
    public function text(string $text): self
    {
        $this->text = $text;
        return $this;
    }

    /**
     * Derive a readable plain text version of an HTML body, used when no
     * explicit text() alternative was supplied.
     * 
     * @param string $html The HTML body
     * @return string The plain text equivalent
     */
    private function htmlToText(string $html): string
    {
        $text = (string) preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html);
        $text = (string) preg_replace('/<br\s*\/?>/i', "\n", $text);
        $text = (string) preg_replace('/<\/(p|div|h[1-6]|tr|li|blockquote)>/i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\xc2\xa0"], ["\n", "\n", ' '], $text);
        $text = (string) preg_replace('/[ \t]+/', ' ', $text);
        $text = (string) preg_replace('/ *\n */', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * Set the email body from a view template
     * 
     * @param string $viewName The name of the view template to render
     * @param array|null $data Optional data to pass to the view for rendering
     * @return self Returns the Mail instance for method chaining
     */
    public function view(string $viewName, ?array $data = null): self
    {
        $view = new View();
        $this->body = $view->render($viewName, $data);
        return $this;
    }

    /* ----- Send Email ----- */

    /**
     * Send the email via SMTP
     * 
     * @return bool True on success
     * @throws \RuntimeException on failure
     */
    public function send(): bool
    {
        if (array_merge($this->to, $this->cc, $this->bcc) === []) {
            throw new \RuntimeException("No recipients specified.");
        }

        if ($this->driver === 'log') {
            return $this->writeToLog($this->buildMessage());
        }

        if ($this->smtp_auth && (empty($this->username) || empty($this->password))) {
            throw new \RuntimeException("SMTP credentials not configured.");
        }

        // 1. Setup Secure Context (Anti-MITM)
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false
            ]
        ]);

        $errno = $errstr = null;
        $transport = $this->smtp_encryption === 'ssl' ? 'ssl' : 'tcp';
        $fp = @stream_socket_client(
            "{$transport}://{$this->smtp_host}:{$this->smtp_port}",
            $errno, $errstr, $this->smtp_timeout, STREAM_CLIENT_CONNECT, $context
        );

        if (!$fp) {
            throw new \RuntimeException("Could not connect to Mail Server: $errstr ($errno).");
        }

        // 2. Handshake & Auth
        $this->getLine($fp);
        $this->sendLine($fp, "EHLO " . $this->ehlo_domain);
        $this->getMultiline($fp);

        // STARTTLS for explicit TLS mode
        if ($this->shouldUseStartTls()) {
            $this->sendLine($fp, "STARTTLS");
            $tlsResp = $this->getLine($fp);
            if (!str_contains($tlsResp, '220')) {
                throw new \RuntimeException("Server does not support STARTTLS.");
            }
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new \RuntimeException("TLS negotiation failed.");
            }

            $this->sendLine($fp, "EHLO " . $this->ehlo_domain);
            $this->getMultiline($fp);
        }

        // AUTH
        if ($this->smtp_auth) {
            $this->sendLine($fp, "AUTH LOGIN");
            $this->getLine($fp);
            $this->sendLine($fp, base64_encode($this->username));
            $this->getLine($fp);
            $this->sendLine($fp, base64_encode($this->password));
            $resp = $this->getLine($fp);

            if (!str_contains($resp, '235')) {
                throw new \RuntimeException("SMTP authentication failed. Check username/password.");
            }
        }

        // 3. Send Recipients (To + CC + BCC)
        // MAIL FROM
        $this->sendLine($fp, "MAIL FROM:<{$this->from}>");
        $this->getLine($fp);

        // RCPT TO (Send to everyone, but BCC is hidden in header later)
        $allRecipients = array_merge($this->to, $this->cc, $this->bcc);

        foreach ($allRecipients as $rcpt) {
            $this->sendLine($fp, "RCPT TO:<$rcpt>");
            $this->getLine($fp);
        }

        // 4. Build Payload (Data)
        $this->sendLine($fp, "DATA");
        $this->getLine($fp);

        fwrite($fp, $this->buildMessage());

        // End of Data
        fwrite($fp, ".\r\n");
        $this->getLine($fp);

        // Quit
        $this->sendLine($fp, "QUIT");
        fclose($fp);

        return true;
    }

    /* ----- Message Building ----- */

    /**
     * Assemble the complete RFC 5322 message: headers followed by the MIME body.
     *
     * Layout depends on what was supplied:
     * - HTML + text              -> multipart/alternative
     * - either one alone         -> a single text/html or text/plain part
     * - any of the above + files -> the above nested inside multipart/mixed
     *
     * @return string The message, ready to be written after the DATA command.
     */
    private function buildMessage(): string
    {
        $html = (string) ($this->body ?? '');
        $text = ($this->text !== null && $this->text !== '')
            ? (string) $this->text
            : ($html === '' ? '' : $this->htmlToText($html));

        $mixed = 'vlight_mixed_' . md5(uniqid((string) time(), true));
        $alt   = 'vlight_alt_' . md5(uniqid((string) time(), true));

        // --- Headers ---
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Date: " . date("r") . "\r\n";
        $headers .= "From: " . $this->sanitize($this->from_name) . " <{$this->from}>\r\n";
        $headers .= "Subject: {$this->subject}\r\n";

        // Visible Recipients in Header
        if (!empty($this->to)) {
            $headers .= "To: " . implode(", ", $this->to) . "\r\n";
        }
        if (!empty($this->cc)) {
            $headers .= "Cc: " . implode(", ", $this->cc) . "\r\n";
        }
        // BCC header is intentionally OMITTED for privacy

        // --- Content: plain text first, richest last (RFC 2046 section 5.1.4) ---
        if ($html !== '' && $text !== '') {
            $content  = "Content-Type: multipart/alternative; boundary=\"{$alt}\"\r\n\r\n";
            $content .= "--{$alt}\r\n" . $this->textPart('text/plain', $text);
            $content .= "--{$alt}\r\n" . $this->textPart('text/html', $html);
            $content .= "--{$alt}--\r\n";
        } elseif ($html !== '') {
            $content = $this->textPart('text/html', $html);
        } else {
            $content = $this->textPart('text/plain', $text);
        }

        if ($this->attachments === []) {
            return $headers . $content;
        }

        // Content-Type for Mixed (Body + Attachments)
        $message  = $headers . "Content-Type: multipart/mixed; boundary=\"{$mixed}\"\r\n\r\n";
        $message .= "--{$mixed}\r\n" . $content . "\r\n";

        // --- Attachment Parts ---
        foreach ($this->attachments as $attEntry) {
            if (is_array($attEntry)) {
                $filePath = $attEntry['path'];
                $fileName = $attEntry['name'];
            } else {
                $filePath = $attEntry;
                $fileName = basename($filePath);
            }

            if (!file_exists($filePath)) {
                continue;
            }

            $fileName = str_replace('"', '', $this->sanitize((string) $fileName));
            $fileData = chunk_split(base64_encode((string) file_get_contents($filePath)));

            $message .= "--{$mixed}\r\n";
            $message .= "Content-Type: application/octet-stream; name=\"{$fileName}\"\r\n";
            $message .= "Content-Disposition: attachment; filename=\"{$fileName}\"\r\n";
            $message .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $message .= $fileData . "\r\n";
        }

        $message .= "--{$mixed}--\r\n";

        return $message;
    }

    /**
     * Build one text body part. Base64 keeps UTF-8 intact, keeps lines inside
     * the SMTP limit, and removes any need for dot-stuffing.
     * 
     * @param string $mime Either text/plain or text/html
     * @param string $content The part content
     * @return string The encoded MIME part
     */
    private function textPart(string $mime, string $content): string
    {
        $part  = "Content-Type: {$mime}; charset=\"UTF-8\"\r\n";
        $part .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $part .= chunk_split(base64_encode($content));

        return $part;
    }

    /**
     * Write the assembled message to a file instead of delivering it.
     * Used by the 'log' driver so development never sends real email.
     * 
     * @param string $message The assembled message
     * @return bool True when the file was written
     */
    private function writeToLog(string $message): bool
    {
        $path = (string) ($this->log_path ?? '');
        if ($path === '') {
            $path = (defined('ROOT_DIR') ? ROOT_DIR : '') . 'temp/logs/mail.log';
        }

        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $entry = str_repeat('=', 72) . PHP_EOL
            . sprintf(
                '[%s] driver=log to=%s cc=%s bcc=%s',
                date('Y-m-d H:i:s'),
                implode(',', $this->to) ?: '-',
                implode(',', $this->cc) ?: '-',
                implode(',', $this->bcc) ?: '-'
            ) . PHP_EOL
            . str_repeat('=', 72) . PHP_EOL
            . $message . PHP_EOL;

        return @file_put_contents($path, $entry, FILE_APPEND) !== false;
    }
}