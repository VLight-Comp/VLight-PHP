# Views

Views are templates in `resource/view/`. By default they are plain PHP files.

## Rendering

```php
use VLight\Application\View;

return View::render('home', ['name' => 'Ada']);   // resource/view/home.php
return view('home', ['name' => 'Ada']);           // helper, same result
```

Each array key becomes a variable in the template:

```php
<!-- resource/view/home.php -->
<h1>Hello, <?= htmlspecialchars($name) ?></h1>
```

!!! warning "Escape output"
    Plain PHP views don't escape anything for you. Wrap user data in `htmlspecialchars()`.

### Subfolders

Use `/` or `.` in the name:

```php
view('posts/show', $data);   // resource/view/posts/show.php
view('posts.show', $data);   // same file
```

`..` and `\` are stripped from view names, so a view can't be loaded from outside the view folder.

### File extensions

VLight looks for the first existing file with these extensions, in order: `.php`, `.blade.php`, `.twig`, `.tpl`, `.html`, `.htm`.

A missing view throws `Exception: View file not found`.

### The `title` variable

`View::render()` always defines `$title`. When you don't pass one, it is `'<title>Default Title</title>'`.

## Partials

Include one view inside another with `View::include()`:

```php
<!-- resource/view/posts/index.php -->
<?= View::include('partials/header', ['title' => 'Posts']) ?>

<?php foreach ($posts as $post): ?>
    <?= View::include('posts/_card', ['post' => $post]) ?>
<?php endforeach ?>
```

## Another view folder

Pass a path as the third argument, or to the constructor:

```php
View::render('invoice', $data, ROOT_DIR . 'modules/billing/views');

$view = new View(ROOT_DIR . 'modules/billing/views');
echo $view->view('invoice', $data);
```

## Template engines

Set two keys in `.env` to switch from plain PHP:

```ini
SUPPORT_VIEW_ENGINE=enable
VIEW_ENGINE=twig        # or bladeone
```

Install the engine's package first:

| Engine | Package | Notes |
|--------|---------|-------|
| `twig` | `composer require twig/twig` | `.twig` is added to view names. `route()`, `dump()` and `dd()` are available as Twig functions. |
| `bladeone` | `composer require eftec/bladeone` | Compiled templates go to `temp/cache/view/compiled/`. |

```twig
{# resource/view/home.twig #}
<h1>Hello, {{ name }}</h1>
<a href="{{ route('post.index') }}">Posts</a>
```

### Adding an engine

Implement `VLight\Application\Interfaces\ViewEngine`:

```php
use VLight\Application\Interfaces\ViewEngine;

class MustacheDrive implements ViewEngine
{
    public function __construct(string $viewPath, array $options = []) { /* … */ }

    public function render(string $template, array $data = []): string
    {
        // return the rendered HTML
    }
}
```

Then add it to the list in `View::drives()` (`src/Application/View.php`) under a name you can put in `VIEW_ENGINE`.

## Assets

Link public files with `asset()`, which prefixes the base URL:

```php
<img src="<?= asset('images/logo.png') ?>" alt="Logo">
<script src="<?= asset('js/app.js') ?>"></script>
```

To inline a file from `resource/css` or `resource/js`, use [Resource](../services/files.md#resource):

```php
<style><?= \VLight\Application\Resource::css('main') ?></style>
```

## Status codes

`View::abort(404)` sets the status code only. Render the page body yourself:

```php
View::abort(404);
return view('errors/404');
```
