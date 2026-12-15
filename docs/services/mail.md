# Mail

`VLight\Application\Mail` sends e-mail over SMTP, with HTML and plain-text bodies, CC/BCC and attachments. It needs no extra package (only `ext-openssl` for TLS).

```php
use VLight\Application\Mail;

(new Mail())
    ->to('ada@example.com')
    ->subject('Welcome!')
    ->html('<h1>Hello Ada</h1><p>Thanks for signing up.</p>')
    ->send();
```

## Configuration

Settings come from `.env`:

```ini
MAIL_DRIVER=smtp
MAIL_SERVICE=gmail             # fills host, port and encryption
MAIL_USERNAME=you@gmail.com
MAIL_PASSWORD=your-app-password
MAIL_FROM_ADDRESS=you@gmail.com
MAIL_FROM_NAME="My App"
```

`MAIL_SERVICE` presets:

| Service | Host |
|---------|------|
| `gmail`, `google`, `googlemail` | smtp.gmail.com |
| `outlook`, `office365`, `hotmail` | smtp.office365.com |
| `yahoo` | smtp.mail.yahoo.com |
| `zoho` | smtp.zoho.com |
| `mailgun` | smtp.mailgun.org |
| `sendgrid` | smtp.sendgrid.net |
| `ses`, `aws` | email-smtp.us-east-1.amazonaws.com |

All use port 587 with STARTTLS. For another server, set `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION` (`tls`/`starttls` or `ssl`), `MAIL_AUTH`, `MAIL_TIMEOUT` and `MAIL_EHLO_DOMAIN` yourself.

!!! note "Gmail"
    Gmail needs an [app password](https://support.google.com/accounts/answer/185833), not your account password.

### Passing settings in code

The constructor also takes an array. A **non-empty `.env` value wins** over the array; leave the `.env` key empty to use the array.

```php
$mail = new Mail([
    'host'     => 'smtp.example.com',
    'port'     => 587,
    'username' => 'noreply@example.com',
    'password' => getenv('SMTP_PASSWORD'),
    'from'     => 'noreply@example.com',
    'fromname' => 'Example',
]);
```

Keys: `service`, `host`, `port`, `encryption`, `auth`, `timeout`, `ehlo_domain`, `username`, `password`, `from`, `fromname`, `driver`, `log_path`.

!!! warning
    Don't write passwords in source files. Keep them in `.env`, which stays out of version control.

## Building a message

```php
(new Mail())
    ->to('ada@example.com')
    ->to('grace@example.com')               // call again for more recipients
    ->cc('team@example.com')
    ->bcc('archive@example.com')
    ->subject('Monthly report')
    ->html('<p>See the attached report.</p>')
    ->text('See the attached report.')      // optional plain-text part
    ->addAttachment('/path/to/report.pdf')
    ->addAttachment($_FILES['f']['tmp_name'], $_FILES['f']['name'])   // with a display name
    ->send();
```

- Invalid addresses are skipped silently, and so are attachments whose file doesn't exist.
- Without `text()`, a plain-text part is made from the HTML.
- `body()` is the same as `html()`.

### Body from a view

```php
(new Mail())
    ->to($user['email'])
    ->subject('Your order')
    ->view('emails/order', ['order' => $order])   // resource/view/emails/order.php
    ->send();
```

## Sending

`send()` returns `true`, or throws `RuntimeException` with the SMTP error:

```php
try {
    $mail->send();
} catch (\RuntimeException $e) {
    (new Log())->error('Mail failed', ['error' => $e->getMessage()]);
}
```

## Testing without sending

```ini
MAIL_DRIVER=log
MAIL_LOG_PATH=./temp/mail/mail.log
```

Messages are then written to the log file instead of being delivered.

## Mail classes

Wrap each kind of message in a class under `app/Mail/`, so callers only say what to send:

```bash
php vli add:mail --name=Welcome     # app/Mail/WelcomeMail.php
```

```php
namespace App\Mail;

use VLight\Application\Mail;

class WelcomeMail
{
    public function __construct(private array $user) {}

    public function send(): bool
    {
        return (new Mail())
            ->to($this->user['email'])
            ->subject('Welcome, ' . $this->user['name'])
            ->view('emails/welcome', ['user' => $this->user])
            ->send();
    }
}
```

```php
(new WelcomeMail($user))->send();
```
