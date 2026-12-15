# Database: Getting Started

VLight talks to **MySQL** and **SQLite** through four drivers, and offers two ways ("designs") to write queries.

```text
 Your code ──► Model / DB ──► Query Builder  or  Record Mapper ──► Adapter ──► database
                               (DB_DESIGN=builder)  (DB_DESIGN=mapper)   (DB_DRIVER)
```

## Configuration

```ini
# .env
DB_DRIVER=pdo_mysql     # pdo_mysql | mysqli | pdo_sqlite | sqlite3
DB_DESIGN=builder       # builder | mapper

# MySQL
DB_HOST=localhost
DB_PORT=3306
DB_USER=root
DB_PASS=
DB_NAME=my_app
```

For SQLite, `DB_NAME` is a file in `app/database/`:

```ini
DB_DRIVER=pdo_sqlite
DB_NAME=app            # app/database/app.db (.db is added when there's no extension)
# DB_NAME=:memory:     # in-memory database, gone after the request
```

| Driver | Database | PHP extension |
|--------|----------|---------------|
| `pdo_mysql` | MySQL / MariaDB | `pdo_mysql` |
| `mysqli` | MySQL / MariaDB | `mysqli` |
| `pdo_sqlite` | SQLite | `pdo_sqlite` |
| `sqlite3` | SQLite | `sqlite3` |

## Choosing a design

| | Query Builder (`builder`) | Record Mapper (`mapper`) |
|---|---|---|
| Style | Fluent chains that build SQL | One method per CRUD operation |
| Read | `->select()->where('id', 5)->first()` | `->find(5)` |
| Write | `->insert([...])->execute()` | `->create([...])` |
| Best for | Filters, several conditions | Simple CRUD by ID |

`DB_DESIGN` sets the default for every model. You can switch per instance, see [Switching design](#switching-design).

Calling a method from the other design throws `CallWrongMethodOnDbDesign`, with a message that says which design the method belongs to.

## Three ways to query

**1. A model** (recommended). See [Models](models.md).

```php
$posts = (new Post())->select()->where('published', 1)->fetchAll();
```

**2. The `DB` class**, without a model:

```php
use VLight\Application\DB;

$users = (new DB())->table('users')->select()->fetchAll();   // builder
$user  = DB::mapper()->table('users')->find(1);      // mapper, whatever DB_DESIGN says
```

**3. Raw SQL** through the adapter:

```php
$adapter = (new Post())->getAdapter();
$result  = $adapter->query('SELECT COUNT(*) AS n FROM posts WHERE author_id = ?', [7]);
$row     = $adapter->fetch($result);   // ['n' => 12]
```

## Raw queries and transactions

Every adapter implements `VLight\Database\Interfaces\AdapterInterface`:

| Method | Description |
|--------|-------------|
| `query($sql, $params = [])` | Run a statement with `?` placeholders. |
| `fetch($result, $type = 'assoc')` | One row. `$type`: `assoc`, `num`, `both`, `object`. |
| `fetchAll($result, $type = 'assoc')` | All rows. |
| `lastInsertId()` | ID of the last insert. |
| `beginTransaction()` / `commit()` / `rollback()` | Transactions. |
| `getError()` | Last error. |

```php
$db = (new Order())->getAdapter();
$db->beginTransaction();
try {
    $db->query('UPDATE stock SET qty = qty - ? WHERE id = ?', [1, $productId]);
    $db->query('INSERT INTO orders (product_id) VALUES (?)', [$productId]);
    $db->commit();
} catch (\Throwable $e) {
    $db->rollback();
    throw $e;
}
```

## Switching design

```php
$users = (new DB())->table('users');      // DB_DESIGN default
$users->builder();                // this instance now uses the Query Builder
$users->switchDesign('mapper');   // and now the Record Mapper
```

!!! warning "Values are bound, names are not"
    Values go through `?` placeholders, so they're safe. Table names, column names and operators are put into the SQL as written: never pass user input there (for example a `?sort=` column) without checking it against a list of allowed names.
