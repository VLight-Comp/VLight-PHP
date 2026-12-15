# Models

A model is a class in `app/Model/` that extends `App\Model\Model` and names its table. It forwards every call to the [Query Builder](query-builder.md) or the [Record Mapper](mapper.md), depending on `DB_DESIGN`.

```php
<?php
// app/Model/Post.php
namespace App\Model;

class Post extends Model
{
    protected $table      = 'posts';
    protected $selectable = ['id', 'title', 'body', 'author_id', 'created_at'];
    protected $fillable   = ['title', 'body', 'author_id'];
}
```

| Property | Description |
|----------|-------------|
| `$table` | Table name. Required. |
| `$selectable` | Columns read by default. `null` (or unset) means `*`. |
| `$fillable` | Columns you intend to write. Informational: it is **not** enforced, so filter input yourself. |

## Generating models

```bash
php vli add:model --name=Post                                  # table: posts
php vli add:model --name=Post --table=articles
php vli add:model --name=Post --selectable=[id,title,body]
```

## Using a model

```php
// DB_DESIGN=builder
$post = new Post();
$post->select()->where('author_id', 7)->fetchAll();
$post->insert(['title' => 'Hello'])->execute();

// DB_DESIGN=mapper
Post::all();
Post::find(5);
Post::create(['title' => 'Hello']);
```

Static calls (`Post::find(5)`) create a new model instance each time. Instance calls reuse the same builder, which is reset after every query ([Reusing a builder](query-builder.md#reusing-a-builder)).

## Injecting models

Models have no constructor arguments, so the router can inject them:

```php
class PostController
{
    public function __construct(private Post $posts) {}

    public function index()
    {
        return view('posts/index', ['posts' => $this->posts->select()->fetchAll()]);
    }
}
```

## Only writing what you allow

Because `$fillable` isn't enforced, never pass `$_POST` straight to `insert()` / `create()`. Pick the fields:

```php
$data = array_intersect_key($request->all(), array_flip(['title', 'body']));
$post->insert($data)->execute();
```

## The adapter

`$model->getAdapter()` returns the database adapter for [raw queries and transactions](getting-started.md#raw-queries-and-transactions).

## Traits

Add behaviour with traits from `VLight\Database\Traits`:

```php
use VLight\Database\Traits\SoftDelete;
use VLight\Database\Traits\Freeze;

class Post extends Model
{
    use SoftDelete, Freeze;
    protected $table = 'posts';
}
```

See [Model Traits](traits.md).
