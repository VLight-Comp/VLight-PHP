# VLight PHP v8

**VLight** is a minimalist PHP framework designed for small projects, learning, or as a foundation for personal framework development.

## Features

- **Routing**: Flexible routing system, supporting groups, middleware, named routes, RESTful and API routes, and PHP 8 route attributes.
- **Dependency Injection**: Controllers get their constructor and method dependencies injected automatically.
- **View Engine**: Supports multiple view engines, default is PHP, easily extendable to Blade, Twig, etc.
- **Session & Flash**: Manage sessions, convenient flash messages for one-time notifications.
- **Database Layer**:
  - Supports multiple database systems (MySQL, SQLite).
  - Supports multiple drivers (mysqli, sqlite3, PDO).
  - Adapter pattern for connections and queries.
  - Query Builder generates dynamic SQL, separated from the adapter.
  - Record Mapper CRUD for each table.
  - Model traits: `SoftDelete`, `Timestamp`, `Authenticatable`, `Freeze`.
- **Validation**: Rule-based validator with custom messages.
- **Error & Exception Handling**: Error reporting, logging, runtime, parsing, separate exceptions.
- **Helper**: Many utility functions for debugging, var_dump, helper function.
- **Environment Configuration**: Read environment variables from `.env`, supported by [TinyEnv](https://github.com/datahihi1/tiny-env.git).
- **Security**: Supports secure sessions, maintenance mode, security headers, tokens generation (easily extendable).
- **Mailing**: Simple SMTP mail sending with configuration options.
- **AI**: One API for Claude, OpenAI and Gemini, with streaming.
- **CLI**: `php vli` console with custom commands.
- **WebSocket**: Basic WebSocket server implementation for real-time communication.

## Example: a small blog, class by class

The sections below build one feature, a list of blog posts, from the model up to a console command. Every class lives under `app/` and is autoloaded with the `App\` namespace.

### 1. Model

A model is a class that names its table. Traits add behaviour.

```php
<?php
// app/Model/Post.php
namespace App\Model;

use VLight\Database\Traits\SoftDelete;
use VLight\Database\Traits\Timestamp;

class Post extends Model
{
    use SoftDelete, Timestamp;

    protected $table      = 'posts';
    protected $selectable = ['id', 'title', 'body', 'author_id', 'created_at'];
    protected $fillable   = ['title', 'body', 'author_id'];
}
```

The calls available depend on `DB_DESIGN` in `.env`:

```php
$posts = new Post();

// DB_DESIGN=builder: fluent Query Builder
$latest = $posts->select()->where('author_id', 1)->fetchAll();
$one    = $posts->where('id', 5)->first();
$posts->insert(['title' => 'Hello', 'body' => '...'])->execute();
$posts->where('id', 5)->update(['title' => 'Hello again'])->execute();

// DB_DESIGN=mapper: Record Mapper CRUD
$all  = Post::all();
$post = Post::findOrFail(5);
Post::create(['title' => 'Hello', 'body' => '...']);
Post::update(5, ['title' => 'Hello again']);
Post::delete(5);
```

Add the `Freeze` trait to make an instance read-only in memory. Reads still work; writes throw `FrozenModelException`:

```php
class Post extends Model { use Freeze; /* ... */ }

$posts = (new Post())->freeze();
$posts->select()->fetchAll();                      // OK
$posts->where('id', 5)->update(['title' => 'x']);  // throws FrozenModelException
$posts->unfreeze();                                // writes allowed again
```

Without a model class, use `DB` directly:

```php
use VLight\Application\DB;

$users = DB::mapper()->table('users')->all();
```

### 2. Service

Keep business rules out of controllers. Any class with type-hinted constructor arguments can be injected.

```php
<?php
// app/Service/PostService.php
namespace App\Service;

use App\Model\Post;
use VLight\Application\Validator;

class PostService
{
    public function __construct(private Post $posts) {}

    public function latest(): array
    {
        return $this->posts->select()->fetchAll();
    }

    /** @return string|null The first validation error, or null on success. */
    public function publish(array $input, Validator $validator): ?string
    {
        $validator->make($input, [
            'title' => 'required|string|max:120',
            'body'  => 'required|string',
        ], [
            'title.required' => 'Every post needs a title.',
            'body.required'  => 'Write something first.',
        ]);

        if ($validator->fails()) {
            return $validator->first();
        }

        $this->posts->insert([
            'title' => $input['title'],
            'body'  => $input['body'],
        ])->execute();

        return null;
    }
}
```

### 3. Middleware

A middleware registers a named callback. Return `null` to let the request through, or anything else to stop it.

```php
<?php
// app/Middleware/Authenticate.php
namespace App\Middleware;

use VLight\Application\Middleware;
use VLight\Application\Session;

class Authenticate extends Middleware
{
    public static function sign(): void
    {
        Middleware::register('auth', function () {
            if (!Session::has('user_id')) {
                http_response_code(401);
                return 'Please log in first.';
            }
            return null;
        });
    }
}
```

### 4. Controller

The router resolves constructor and method arguments: classes are injected, and route parameters like `{id}` are passed in.

```php
<?php
// app/Controller/PostController.php
namespace App\Controller;

use App\Model\Post;
use App\Service\PostService;
use VLight\Application\Request;
use VLight\Application\Session;
use VLight\Application\Validator;
use VLight\Application\View;
use VLight\Attribute\Route;

class PostController
{
    public function __construct(private PostService $service) {}

    #[Route(path: '/posts', name: 'post.index')]
    public function index()
    {
        return View::render('posts/index', [
            'posts'   => $this->service->latest(),
            'success' => Session::getFlash('success'),
        ]);
    }

    #[Route(path: '/posts', method: 'POST', name: 'post.store', middleware: ['auth'])]
    public function store(Request $request, Validator $validator)
    {
        $error = $this->service->publish($request->all(), $validator);

        if ($error !== null) {
            return View::render('posts/create', ['error' => $error]);
        }

        Session::flash('success', 'Post published!');
        return redirect()->route('post.index');
    }

    #[Route(path: '/posts/{id}', name: 'post.show')]
    public function show(Post $posts, $id)
    {
        $post = $posts->where('id', $id)->first();

        if (!$post) {
            View::abort(404);
            return View::render('posts/not-found');
        }

        return View::render('posts/show', ['post' => $post]);
    }
}
```

The view receives the data as variables:

```php
<!-- resource/view/posts/index.php -->
<?php if ($success): ?><p class="flash"><?= htmlspecialchars($success) ?></p><?php endif ?>

<?php foreach ($posts as $post): ?>
    <a href="<?= route('post.show', ['id' => $post['id']]) ?>">
        <?= htmlspecialchars($post['title']) ?>
    </a>
<?php endforeach ?>
```

### 5. Routes

Register routes from attributes, or sign them by hand. Both styles can be mixed.

```php
<?php
// app/Router/web/web.php
use App\Controller\PostController;
use App\Middleware\Authenticate;
use VLight\Application\Router;

Authenticate::sign();

$router = new Router();

// From #[Route] attributes
$router->scanControllerAttributes([PostController::class]);

// By hand
$router->sign('GET /', fn() => redirect()->route('post.index'));
$router->sign('GET|POST /contact', [App\Controller\ContactController::class, 'index']); // Multiple methods
$router->all('/ping', fn() => 'pong');                                                    // All methods

// Grouped, with a shared prefix and middleware
Router::group('/admin')::action(function (Router $router) {
    $router->sign('GET /posts', [PostController::class, 'index'], ['auth'])->name('admin.posts');
    $router->sign('DELETE /posts/{id}', [App\Controller\Admin\PostController::class, 'destroy'], ['auth']);
});
```

API routes that return an array are sent as JSON:

```php
<?php
// app/Router/api/api.php
$router->signApi('GET /posts', [App\Controller\Api\PostController::class, 'index']);
```

```php
<?php
// app/Controller/Api/PostController.php
namespace App\Controller\Api;

use App\Service\PostService;

class PostController
{
    public function index(PostService $service): array
    {
        $posts = $service->latest();
        return ['data' => $posts, 'count' => count($posts)];
    }
}
```

### 6. Mail

Wrap `Mail` in a small class per message, so controllers only say *what* to send.

```php
<?php
// app/Mail/NewPostMail.php
namespace App\Mail;

use VLight\Application\Mail;

class NewPostMail
{
    public function __construct(private array $post) {}

    public function sendTo(string $email): bool
    {
        return (new Mail())                      // reads MAIL_* from .env
            ->to($email)
            ->subject("New post: {$this->post['title']}")
            ->view('emails/new-post', ['post' => $this->post])
            ->send();
    }
}
```

```php
(new NewPostMail($post))->sendTo('reader@example.com');
```

Set `MAIL_DRIVER=log` in `.env` to write messages to `MAIL_LOG_PATH` instead of sending them.

### 7. Console command

```php
<?php
// app/Command/PostCount.php
namespace App\Command;

use App\Model\Post;
use VLight\Command\Helper\ConsoleInput;

class PostCount
{
    public static function handle(): void
    {
        $author = ConsoleInput::prompt('Author id', null, ConsoleInput::validateNumber());
        $count  = count((new Post())->where('author_id', $author)->fetchAll());

        echo cli_green("Author #{$author} has {$count} posts.\n");
    }
}
```

```php
// app/Router/command/command.php
$cli->register('post:count', [\App\Command\PostCount::class, 'handle']);
```

```bash
php vli post:count
```

### 8. AI

Pick a provider with `AI_PROVIDER` in `.env` (`claude`, `openai` or `gemini`) and set its API key.

```php
<?php
// app/Service/PostSummarizer.php
namespace App\Service;

use VLight\Utils\AI;

class PostSummarizer
{
    public function summarize(array $post): string
    {
        return AI::make()
            ->system('You write one-sentence summaries of blog posts.')
            ->chat($post['body'])
            ->text();
    }
}
```

For a one-off question, use `AI::ask('Suggest three titles for a post about PHP attributes')`. To stream the answer, use `->stream($prompt, fn(string $text) => print $text)`.

### More building blocks

```php
use VLight\Application\{Hash, Log, Session};

// Passwords
$hash  = Hash::default('password123');
$valid = Hash::verify('password123', $hash);

// Session & flash
Session::set('user_id', 42);
Session::flash('success', 'Saved!');  // available on the next request only
// …after a redirect:
echo Session::getFlash('success');

// Logging (PSR-3)
(new Log())->warning('Slow query', ['ms' => 820]);
```

## System Requirements
- PHP 8.0 to 8.6.0 (Update at 21:00 2026-12-13 UTC+7)
- Composer
- Web Server (Apache, Nginx, etc.)

**Caution: After the PHP dev team warned about a dangerous vulnerability called PHP2Shell, it is highly recommended to use security-patched versions of PHP beyond October 21, 2026.**
- PHP 8.2.35+
- PHP 8.3.36+
- PHP 8.4.27+
- PHP 8.5.12+

## Installation

```bash
git clone https://github.com/datahihi1/VLight.git my-project
cd my-project
composer install
php vli -s
```

Then open your browser and navigate to `http://localhost:8000`.
