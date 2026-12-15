# Hashing

`VLight\Application\Hash` wraps PHP's `password_hash()` / `password_verify()` for storing passwords.

```php
use VLight\Application\Hash;

$hash = Hash::default('secret-password');        // store this, never the password

if (Hash::verify('secret-password', $hash)) {
    // correct
}
```

| Method | Algorithm |
|--------|-----------|
| `Hash::default($plain)` | PHP's current default (bcrypt today). Recommended. |
| `Hash::bcrypt($plain, ['cost' => 12])` | bcrypt, with options. |
| `Hash::argon2i($plain, $options = [])` | Argon2i (needs PHP built with Argon2). |
| `Hash::verify($plain, $hash, $throw = false)` | `true` on a match. With `$throw = true`, a mismatch throws `RuntimeException` instead of returning `false`. |

`verify()` works with hashes from any of the three methods.

## A login example

```php
use App\Model\Users;
use VLight\Application\{Hash, Session};

public function login(Request $request)
{
    $user = (new Users())->where('email', $request->input('email'))->first();

    if (!$user || !Hash::verify((string) $request->input('password'), $user['password'])) {
        Session::error('Wrong e-mail or password.');
        redirect()->route('login');
    }

    Session::regenerate();               // new session ID after login
    Session::set('user_id', $user['id']);
    redirect()->route('home');
}
```

!!! note
    Use `Hash` for passwords only. For tokens and signatures, see [CSRF & JWT](tokens.md).
