# Directory Structure

```text
my-project/
├── app/                    Your application code (namespace App\)
│   ├── Chat/               WebSocket server example
│   ├── Command/            Console command classes
│   ├── Controller/         HTTP controllers
│   ├── database/           SQLite database files
│   ├── Mail/               Mail classes
│   ├── Middleware/         Middleware classes
│   ├── Model/              Database models (Model.php is the base class)
│   └── Router/
│       ├── web/            Web route files (web.php, …)
│       ├── api/            API route files (api.php, …)
│       └── command/        Console command registrations (command.php)
├── public/                 Web root: point your web server here
│   ├── index.php           Web entry point
│   ├── maintenance.php     Page shown in maintenance mode
│   └── source/             Uploaded and public files (see Files & Uploads)
├── resource/
│   ├── view/               View templates
│   ├── css/  js/           Raw assets readable with Resource
├── src/                    The framework itself (namespace VLight\)
│   ├── AI/                 AI providers and response
│   ├── Application/        Core components: App, Router, View, Session, Mail, …
│   ├── Attribute/          #[Route] and other attributes
│   ├── Command/            Built-in vli commands
│   ├── Database/           Adapters, Query Builder, Mapper, traits
│   ├── Helper/             Global helper functions
│   ├── Reports/            Error and exception reporting
│   └── Utils/              AI facade, sorting algorithms
├── temp/                   Logs and caches written at runtime
├── tests/                  PHPUnit tests
├── vendor/                 Composer packages
├── .env                    Environment configuration
├── config-build.json       PHAR build defaults
├── mkdocs.yml              This documentation
└── vli                     Console entry point
```

## Namespaces

`composer.json` maps two PSR-4 roots:

| Namespace | Folder |
|-----------|--------|
| `App\` | `app/` |
| `VLight\` | `src/` |

Files in `src/Helper/` are loaded on every request, so their functions (`route()`, `view()`, `dump()`, …) are always available. See [Helpers](../basics/helpers.md).

## Constants

| Constant | Value |
|----------|-------|
| `ROOT_DIR` | Project root, with a trailing slash |
| `INDEX_DIR` | `public/`, with a trailing slash (web only) |
| `D_RUN` | `microtime(true)` at the start of the web request |
