# Record Mapper

With `DB_DESIGN=mapper`, models and `DB` expose one method per CRUD operation. Every method runs immediately; there is nothing to `execute()`.

```php
use App\Model\Post;

$all  = Post::all();
$post = Post::find(5);
$id   = Post::create(['title' => 'Hello', 'body' => '…']);
Post::update($id, ['title' => 'Hello again']);
Post::delete($id);
```

Methods can be called statically (`Post::find(5)`) or on an instance (`(new Post())->find(5)`).

The mapper assumes the primary key column is named `id`.

## Reading

```php
Post::all();                       // every row
Post::find(5);                     // one row, or false
Post::findOrFail(5);               // one row, or throws Exception("Record not found with ID: 5")
Post::where('author_id', 7);       // matching rows (runs immediately)
Post::where('views', 100, '>');    // with an operator
```

Only the model's `$selectable` columns are read, when it defines them.

## Writing

```php
$id = Post::create(['title' => 'Hello']);        // returns the new ID
$id = Post::insertGetId(['title' => 'Hello']);   // same

Post::update(5, ['title' => 'New title']);
Post::executeUpdate(['id' => 5, 'title' => 'New title']);   // ID inside the data

Post::delete(5);
Post::executeDelete(['id' => 5]);
```

On a model that uses [`SoftDelete`](traits.md#softdelete), `delete()` sets `deleted_at` (and throws if the table has no such column), and `find()`, `all()` and `where()` leave soft-deleted rows out. `withTrashed()` includes them for the next read:

```php
$posts = new Post();
$posts->delete(5);
$posts->find(5);                  // false
$posts->withTrashed()->find(5);   // the row, with deleted_at set
$posts->restore(5);               // clear deleted_at
```

!!! note
    On a `SoftDelete` model, call `softDelete()` and `restore()` on an instance (`(new Post())->restore(5)`), not statically: the trait defines them as instance methods.

## Without a model

```php
use VLight\Application\DB;

$users = DB::mapper()->table('users');   // mapper, whatever DB_DESIGN says
$users->create(['name' => 'Ada', 'email' => 'ada@example.com']);
$ada = $users->find(1);
```

## Method reference

| Method | Returns |
|--------|---------|
| `all()` | All rows. |
| `find($id)` | The row, or `false`. |
| `findOrFail($id)` | The row; throws when missing. |
| `where($column, $value, $operator = '=')` | Matching rows. |
| `create(array $data)` | New ID. |
| `insertGetId(array $data)` | New ID. |
| `update($id, array $data)` | Driver result. |
| `executeUpdate(array $data)` | Same as `update()`, with `id` in `$data`. |
| `delete($id)` | Driver result (soft delete on `SoftDelete` models). |
| `executeDelete(array $data)` | Same as `delete()`, with `id` in `$data`. |
| `softDelete($id)` / `restore($id)` | Set / clear `deleted_at`. |
| `withTrashed()` | Include soft-deleted rows in the next `find()`, `all()` or `where()`. |
| `select($columns)` | Change the columns read by later calls. |
