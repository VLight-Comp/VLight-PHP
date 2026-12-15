# Model Traits

Traits in `VLight\Database\Traits` add behaviour to a [model](models.md).

| Trait | Status |
|-------|--------|
| [SoftDelete](#softdelete) | Delete by setting `deleted_at`; reads hide deleted rows. |
| [Freeze](#freeze) | Make an instance read-only. |
| [Timestamp](#timestamp) | Fill `created_at` / `updated_at` on writes. |
| [Authenticatable](#authenticatable) | Passwords and API tokens for a user table. |

Trait methods that write (`softDelete`, `restore`, `saveWithTimestamps`, `setPassword`, `generateAuthToken`, `logout`) take the row's ID: a model is a query object, not a loaded record. They respect [Freeze](#freeze).

## SoftDelete

With `SoftDelete`, deleting a row sets its `deleted_at` column to the current time instead of removing it. The table needs a nullable `deleted_at` column.

```php
use VLight\Database\Traits\SoftDelete;

class Post extends Model
{
    use SoftDelete;
    protected $table = 'posts';
}
```

```sql
ALTER TABLE posts ADD COLUMN deleted_at DATETIME NULL;
```

Deleting through the model is soft:

```php
(new Post())->where('id', 5)->delete()->execute();   // builder: sets deleted_at
Post::delete(5);                                     // mapper: sets deleted_at
```

The trait adds:

| Method | Description |
|--------|-------------|
| `softDelete($id)` | Set `deleted_at` = now for this ID. |
| `softDelete()` | Builder only: chain it, `->where(...)->softDelete()->execute()`. |
| `restore($id)` | Set `deleted_at` back to `NULL`. |
| `isDeleted($id)` | Whether the row is soft-deleted (`false` if it doesn't exist). |

```php
$posts = new Post();
$posts->softDelete(5);
$posts->isDeleted(5);   // true
$posts->restore(5);
```

Reads leave soft-deleted rows out: builder `fetchAll()`/`first()`/…, and mapper `find()`, `all()` and `where()`. Call `withTrashed()` first to include them, or `onlyTrashed()` (builder) for deleted rows only.

`softDelete()`, `restore()` and `isDeleted()` check that `deleted_at` exists, is nullable and is a date/time column, and throw `RuntimeException` otherwise. Call them on an instance: `Post::restore(5)` is a static call to an instance method and fails.

## Freeze

`Freeze` makes a model instance read-only in memory. While frozen, reads work and every write throws `VLight\Database\Exception\FrozenModelException`.

```php
use VLight\Database\Traits\Freeze;

class Post extends Model
{
    use Freeze;
    protected $table = 'posts';
}
```

```php
$posts = (new Post())->freeze();

$posts->select()->fetchAll();                         // OK
$posts->where('id', 5)->update(['title' => 'x']);     // throws FrozenModelException
$posts->unfreeze();                                   // writes allowed again
```

Blocked methods: `insert`, `update`, `delete`, `softDelete`, `restore`, `create`, `insertGetId`, `executeUpdate`, `executeDelete`.

| Method | Description |
|--------|-------------|
| `freeze()` | Block writes on this instance. Returns the model. |
| `unfreeze()` | Allow writes again. Returns the model. |
| `isFrozen()` | Whether writes are blocked. |

The state lives in the instance only: it isn't saved to the database, and static calls (`Post::create(...)`) always use a new, unfrozen instance.

Use it to hand a model to code that should only read, such as a view or a report.

## Timestamp

`Timestamp` fills `created_at` and `updated_at` when you write through the model:

```php
use VLight\Database\Traits\Timestamp;

class Post extends Model
{
    use Timestamp;
    protected $table = 'posts';
}

$posts = new Post();
$id = $posts->saveWithTimestamps(['title' => 'Hello']);        // insert: created_at + updated_at
$posts->saveWithTimestamps(['title' => 'Edited'], $id);        // update: updated_at only
```

| Method | Description |
|--------|-------------|
| `saveWithTimestamps(array $data, $id = null)` | Insert (returns the new ID) or update the row with `$id`. |
| `touchTimestamps(array $data, bool $creating = true)` | Return `$data` with the timestamps added, without saving. |

A `created_at` already in `$data` is kept. Set `protected $timestamps = false;` on the model to turn the trait off.

## Authenticatable

`Authenticatable` adds password and API-token helpers to a user model. The table needs `password`, plus nullable `auth_token` and `token_expires_at` for tokens:

```sql
ALTER TABLE users ADD COLUMN auth_token CHAR(64) NULL;
ALTER TABLE users ADD COLUMN token_expires_at DATETIME NULL;
```

```php
use VLight\Database\Traits\Authenticatable;

class Users extends Model
{
    use Authenticatable;
    protected $table = 'users';
}

$users = new Users();
$users->setPassword($id, $plain);                    // hash and store

$user = $users->where('email', $email)->first();
if ($user && $users->checkPassword($plain, $user)) {
    $token = $users->generateAuthToken($user['id']); // give this to the client
}

// on later requests (e.g. Authorization: Bearer <token>)
$user = $users->findByToken($token);                 // row or null
$users->logout($user['id']);                         // token no longer works
```

| Method | Description |
|--------|-------------|
| `hashPassword($plain)` | `password_hash()` with the default algorithm. |
| `setPassword($id, $plain)` | Hash and store the password of this user. |
| `checkPassword($plain, $userOrHash)` | Verify against a user row (its `password`) or a hash. |
| `generateAuthToken($id, $ttl = 3600)` | Create a random token, store its SHA-256 hash and expiry, return the plain token. |
| `findByToken($token)` | The user row for a valid, unexpired token, or `null`. |
| `checkToken($token)` | Whether `findByToken()` finds a user. |
| `logout($id)` | Clear the user's token. |
| `authenticate()` / `isAuthenticated()` | In-memory flag on this instance only. |

Only the hash of a token is stored, so a leaked database doesn't leak working tokens. The plain token is returned once, by `generateAuthToken()`.

For browser logins, keep the user ID in the [session](../basics/session.md) and call `Session::regenerate()` after a successful login.
