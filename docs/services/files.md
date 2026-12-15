# Files & Uploads

VLight has three file helpers:

| Class | For |
|-------|-----|
| [`File`](#file-storage) | Reading and writing files on local disk or FTP. |
| [`Source`](#uploads) | Uploads and public files in `public/source/`. |
| [`Resource`](#resource) | Reading raw assets from `resource/`. |

## File storage

`VLight\Application\File` gives the same API for a local folder and an FTP server. Paths are relative to a `root` folder.

```php
use VLight\Application\File;

$storage = new File([
    'driver' => 'local',
    'root'   => ROOT_DIR . 'temp/storage',
]);

$storage->put('reports/2026-12.txt', "Total: 42\n");   // folders are created
$storage->append('reports/2026-12.txt', "Checked\n");
echo $storage->read('reports/2026-12.txt');
```

### FTP

Needs `ext-ftp`:

```php
$storage = new File([
    'driver'   => 'ftp',
    'host'     => 'ftp.example.com',
    'port'     => 21,
    'username' => 'user',
    'password' => env('FTP_PASSWORD'),
    'root'     => '/public_html/storage',
    'passive'  => true,
    'timeout'  => 10,
]);
```

The connection opens in the constructor and closes when the object is destroyed (or with `close()`).

### Methods

| Method | Description |
|--------|-------------|
| `exists($path)` | Whether a file or folder exists. |
| `isDirectory($path)` | Whether it's a folder. |
| `read($path)` | File content. |
| `write($path, $content)` / `put(…)` | Create or replace a file. |
| `append($path, $content)` | Add to the end of a file. |
| `delete($path)` | Delete a file. |
| `copy($from, $to)` / `move($from, $to)` | Copy or move. |
| `size($path)` | Size in bytes. |
| `lastModified($path)` | Unix timestamp. |
| `makeDirectory($path)` | Create a folder. |
| `files($dir = '')` / `directories($dir = '')` | List a folder. |
| `url($path)` | Public URL when `public_url` is configured, else the full path. |
| `driver()` / `root()` | The driver name and root folder. |

```php
$storage = new File(['driver' => 'local', 'root' => INDEX_DIR . 'files', 'public_url' => asset('files')]);
echo $storage->url('logo.png');   // http://localhost:8000/files/logo.png
```

## Uploads

The global `Source` class stores uploads in `public/source/`, where they can be served directly.

```php
$path = Source::upload($_FILES['avatar'], 'avatars');   // e.g. 'avatars/9f2c….jpg', or false

if ($path === false) {
    return 'Upload rejected';
}

echo '<img src="' . source($path) . '">';
```

By default only these types are accepted, **detected from the file's content**, with a size limit of 8 MiB:

| MIME type | Stored as |
|-----------|-----------|
| `image/jpeg` | `.jpg` |
| `image/png` | `.png` |
| `image/gif` | `.gif` |
| `image/webp` | `.webp` |
| `application/pdf` | `.pdf` |

The stored extension always comes from this map, never from the uploaded name, so a renamed script can't keep a `.php` extension. SVG is not allowed by default because it can carry scripts.

Pass your own list and limit:

```php
Source::upload($_FILES['doc'], 'docs', [
    'application/pdf' => 'pdf',
    'text/plain'      => 'txt',
], 2 * 1024 * 1024);   // 2 MiB
```

A small JSON metadata file (original name, MIME type, category, image resolution) is written next to each upload.

### Other methods

| Method | Description |
|--------|-------------|
| `Source::url($file)` / `source($path)` | Public URL of a file. |
| `Source::path($file)` | Full filesystem path. |
| `Source::check($file, $showInfo = false)` | Whether it exists; with `true`, its info. |
| `Source::getMeta($file)` | Its metadata array, or `null`. |
| `Source::rename($old, $new)` | Rename. |
| `Source::remove($file)` | Delete. |
| `Source::change($old, $_FILES['f'])` | Upload a replacement, then delete the old file. |

Validate uploads first with the [file rules](../basics/validation.md#file-rules).

## Resource

`VLight\Application\Resource` reads files from `resource/` (CSS, JS, SCSS, TS sources), for inlining or build steps:

```php
use VLight\Application\Resource;

Resource::css('main');      // resource/css/main.css
Resource::js('app');        // resource/js/app.js
Resource::scss('theme');    // resource/scss/theme.scss
Resource::ts('index');      // resource/ts/index.ts

(new Resource())->get('data/countries.json');
```

Paths can't leave the `resource/` folder; a missing file throws `RuntimeException`.
