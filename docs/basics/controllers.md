# Controllers

Controllers group related request handlers in a class under `app/Controller/`.

```php
<?php
// app/Controller/PostController.php
namespace App\Controller;

use VLight\Application\View;

class PostController
{
    public function index()
    {
        return View::render('posts/index', ['posts' => []]);
    }

    public function show($id)
    {
        return View::render('posts/show', ['id' => $id]);
    }
}
```

```php
$router->sign('GET /posts', [PostController::class, 'index'])->name('post.index');
$router->sign('GET /posts/{id}', [PostController::class, 'show'])->name('post.show');
```

## Generating controllers

```bash
php vli add:controller --name=Post              # app/Controller/PostController.php
php vli add:controller --name=Admin/Dashboard   # app/Controller/Admin/DashboardController.php
php vli add:controller --name=Post --crud       # index/create/store/show/edit/update/destroy
php vli add:controller --name=Post --api-crud   # JSON index/store/show/update/destroy
```

## Dependency injection

The router builds the controller and calls the method for you, filling arguments by type:

- **Constructor arguments** with a class type are created and passed in, recursively. A built-in type (`string`, `int`, …) needs a default value.
- **Method arguments** with a class type are created the same way.
- **Other method arguments** receive the [route parameters](routing.md#route-parameters), in order.
- Anything left gets its default value, or `null`.

```php
namespace App\Controller;

use App\Model\Post;
use App\Service\PostService;
use VLight\Application\Request;
use VLight\Application\Validator;

class PostController
{
    public function __construct(private PostService $service) {}   // injected

    public function update(Request $request, Validator $validator, $id)  // $id ← {id}
    {
        $validator->make($request->all(), ['title' => 'required|max:120']);
        if ($validator->fails()) {
            return view('posts/edit', ['error' => $validator->first(), 'id' => $id]);
        }
        $this->service->rename($id, $request->input('title'));
        redirect()->route('post.show', [$id]);
    }
}
```

This works for closures too:

```php
$router->sign('GET /stats', fn(PostService $service) => (string) $service->count());
```

!!! note
    A new instance is created on every injection; there is no shared container or singleton binding. Keep constructors cheap.

## Service classes

Injection works for any class, so business logic can live in plain classes (for example `app/Service/`) and controllers stay thin:

```php
namespace App\Service;

use App\Model\Post;

class PostService
{
    public function __construct(private Post $posts) {}

    public function count(): int
    {
        return count($this->posts->select()->fetchAll());
    }
}
```

## The base Controller

`App\Controller\Controller` has a `render()` method that echoes a view:

```php
class HomeController extends Controller
{
    public function index(): void
    {
        $this->render('home', ['title' => 'Welcome']);
    }
}
```

Returning `View::render(...)` (or `view(...)`) works just as well, and makes the handler easier to test.

## Responses

| To send | Do |
|---------|----|
| HTML | `return view('name', $data);` |
| JSON (web route) | `header('Content-Type: application/json'); return json_encode($data);` |
| JSON (API route) | `return $data;` |
| A redirect | `redirect()->route('name', [$id]);` or `redirect('/path');` (both exit) |
| A status code | `http_response_code(404);` or `View::abort(404);`, then return the body |
