# Validation

`VLight\Application\Validator` checks an array of data against rules written as `rule|rule:param` strings.

```php
use VLight\Application\Validator;

$validator = new Validator();
$validator->make($_POST, [
    'name'  => 'required|string|max:255',
    'email' => 'required|email',
    'age'   => 'integer',
    'role'  => 'in:user,editor,admin',
]);

if ($validator->fails()) {
    echo $validator->first();        // first error message
    print_r($validator->errors());   // ['field' => ['message', …], …]
}
```

In a controller, type-hint it and the router passes a new instance:

```php
public function store(Validator $validator) { /* … */ }
```

## Custom messages

Key the messages by `field.rule`:

```php
$validator->make($data, [
    'title' => 'required|max:120',
], [
    'title.required' => 'Every post needs a title.',
    'title.max'      => 'Keep the title under 120 characters.',
]);
```

Without one, the message is `"{field} validation failed for {rule}"`.

## Rules

| Rule | Passes when the value… |
|------|------------------------|
| `required` | is not empty (`'0'` counts as filled). |
| `string` | is a string. |
| `email` | is a valid e-mail address. |
| `url` | is a valid URL. |
| `numeric` | is a number or numeric string. |
| `integer` | is an integer or integer string. |
| `boolean` | is `true`, `false`, `1`, `0`, `'1'`, `'0'`, `'true'` or `'false'`. |
| `alpha` | has only ASCII letters. |
| `alpha_num` | has only ASCII letters and digits. |
| `min:n` | is at least *n* characters long. |
| `max:n` | is at most *n* characters long. |
| `in:a,b,c` | is exactly one of the listed strings. |
| `not_in:a,b,c` | is none of the listed strings. |
| `date` | can be parsed by `strtotime()`. |
| `array` | is an array. |

An unknown rule name throws `Exception: Validation rule '…' does not exist.`

!!! note "`min` and `max` count characters"
    On plain values, `min:18` means "at least 18 characters", not "at least 18". Compare numbers yourself after `integer` or `numeric` passes.

!!! note "Every rule runs on every field"
    There is no `nullable` or `sometimes` rule: `'email' => 'email'` fails on an empty value. Validate optional fields only when they're filled:

    ```php
    $rules = ['name' => 'required'];
    if (!empty($_POST['website'])) {
        $rules['website'] = 'url';
    }
    ```

## File rules

When the value is an uploaded file (an entry of `$_FILES`), these rules apply instead:

| Rule | Passes when the file… |
|------|------------------------|
| `file` | was uploaded without error. |
| `image` | is a JPEG, PNG, GIF, WebP, BMP or SVG (by content). |
| `mimes:jpg,png` | has one of these **extensions**. |
| `mimetypes:image/png,application/pdf` | has one of these MIME types (by content). |
| `max:n` | is at most *n* KB. |
| `between:min,max` | is between *min* and *max* KB. |

```php
$validator->make($_FILES, [
    'avatar' => 'required|mimetypes:image/jpeg,image/png|max:2048',
]);
```

!!! warning
    `mimes` trusts the file name, which the client chooses. Prefer `mimetypes`, which reads the file's content. `image` also accepts SVG, which can contain scripts: don't serve uploaded SVGs from your own domain.

## Using a rule directly

Every rule is also a static method:

```php
Validator::email('a@b.co');           // true
Validator::minLength('abc', 5);       // false
Validator::inList('red', 'red,blue'); // true
```

## Re-filling forms

The `old()` helper reads `$GLOBALS['old']`. Set it before rendering the form again:

```php
if ($validator->fails()) {
    $GLOBALS['old'] = $_POST;
    return view('posts/create', ['error' => $validator->first()]);
}
```

```php
<input name="title" value="<?= htmlspecialchars(old('title', '')) ?>">
```
