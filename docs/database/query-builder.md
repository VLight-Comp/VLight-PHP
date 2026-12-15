# Query Builder

With `DB_DESIGN=builder`, models and `(new DB())->table()` return a fluent builder that writes SQL for you. Values are always bound as `?` parameters.

```php
use VLight\Application\DB;

$rows = (new DB())->table('posts')
    ->select(['id', 'title'])
    ->where('author_id', 7)
    ->where('views', 100, '>=')
    ->fetchAll();
```

## Selecting

```php
$q = (new DB())->table('posts');

$q->select()->fetchAll();                    // SELECT * FROM posts
$q->select(['id', 'title'])->fetchAll();     // listed columns
$q->select('id', 'title')->fetchAll();       // same, as arguments
```

| Method | Returns |
|--------|---------|
| `fetchAll()` / `get()` | All rows, as associative arrays. |
| `first()` | The first row, or `null`. |
| `fetch($type = 'assoc')` | One row: `assoc`, `num`, `both` or `object`. |
| `execute()` | For a select: all rows. |

A model's `$selectable` columns are selected by default.

## Conditions

```php
->where('status', 'published')               // status = ?
->where('views', 100, '>')                    // views > ?
->where('title', '%php%', 'LIKE')
->where(['status' => 'published', 'author_id' => 7])   // both, joined with AND
->orWhere('featured', 1)                      // … OR featured = ?
```

`where($column, $value, $operator = '=')`: note the operator comes **last**.

## Inserting

```php
$id = (new DB())->table('posts')
    ->insert(['title' => 'Hello', 'body' => '…', 'author_id' => 7])
    ->execute();          // returns the new ID as a string
```

## Updating

```php
$count = (new DB())->table('posts')
    ->where('id', 5)
    ->update(['title' => 'Hello again'])
    ->execute();          // number of changed rows (PDO drivers)
```

## Deleting

```php
(new DB())->table('posts')->where('id', 5)->delete()->execute();
```

!!! danger
    `update()` and `delete()` without `where()` affect **every row** in the table.

On a model that uses [`SoftDelete`](traits.md#softdelete), `delete()` sets `deleted_at` instead of removing the row. You can also soft-delete explicitly:

```php
(new Post())->where('id', 5)->softDelete()->execute();   // set deleted_at
(new Post())->softDelete(5);                              // by ID
(new Post())->restore(5);                                 // clear deleted_at
```

On a `SoftDelete` model, reads leave soft-deleted rows out. Ask for them explicitly:

```php
(new Post())->select()->fetchAll();                 // live rows only
(new Post())->withTrashed()->fetchAll();            // live and deleted
(new Post())->onlyTrashed()->fetchAll();            // deleted only
```

## NULL checks

```php
(new DB())->table('posts')->whereNull('published_at')->fetchAll();     // "published_at" IS NULL
(new DB())->table('posts')->whereNotNull('published_at')->fetchAll();  // IS NOT NULL
```

## Inspecting the SQL

```php
$q = (new DB())->table('posts')->select()->where('id', 5);
echo $q->toSql();           // SELECT * FROM "posts" WHERE "id" = ?
print_r($q->getBindings()); // [5]
```

## Reusing a builder

A model or `DB` instance keeps one builder. After each `execute()`, `fetchAll()`, `fetch()`, `first()` or `get()` (even one that throws), the builder is reset: conditions, bindings, the pending operation and `withTrashed()` are cleared, and the columns go back to the model's `$selectable` (or `*`). So one instance can run several queries:

```php
$posts  = new Post();
$first  = $posts->where('id', 1)->first();
$second = $posts->where('id', 2)->first();   // only "id" = 2
```

`toSql()` and `getBindings()` don't reset, so you can inspect a query and still run it.

## Method reference

| Method | Description |
|--------|-------------|
| `table(string $table)` | Change the table. |
| `select($columns = ['*'])` | Columns to read. |
| `where($column, $value = null, $operator = '=')` | `AND` condition. An array of `column => value` adds several. |
| `orWhere($column, $value = null)` | `OR` condition. |
| `whereNull($column)` / `whereNotNull($column)` | `IS NULL` / `IS NOT NULL` condition. |
| `withTrashed()` / `onlyTrashed()` | Include / only soft-deleted rows in the next read (`SoftDelete` models). |
| `insert(array $data)` | Prepare an insert. |
| `update(array $data)` | Prepare an update. |
| `delete()` | Prepare a delete (soft on `SoftDelete` models). |
| `softDelete($id = null)` | Prepare a soft delete, or run one by ID. |
| `restore($id)` | Clear `deleted_at` for one ID. |
| `execute()` | Run the prepared statement. |
| `fetchAll()`, `get()`, `first()`, `fetch()` | Run a select. |
| `toSql()`, `getBindings()` | Inspect the statement. |
