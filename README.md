# mPHP — Lightweight PHP MVC Framework

<p align="center">
  <strong>A minimalist, high-performance PHP MVC framework built for learning and production use.</strong>
</p>

<p align="center">
  <a href="#features">Features</a> •
  <a href="#quick-start">Quick Start</a> •
  <a href="#architecture">Architecture</a> •
  <a href="#caching">Caching</a> •
  <a href="#testing">Testing</a> •
  <a href="#license">License</a> •
  <a href="./README_CN.md">中文文档</a>
</p>

---

## Introduction

**mPHP** is a lightweight PHP MVC framework originally created in 2012 for learning and sharing purposes. Over the years, it has evolved from a PHP 5.5 learning project into a practical framework that powers the author's personal tech blog at [mo2g.com](http://mo2g.com).

The framework emphasizes **simplicity**, **low coupling**, and **minimal overhead**, making it ideal for understanding MVC architecture internals and building lightweight web applications.

## Features

- 🏗️ **MVC Architecture** — Clean separation of Controllers, Services, DAOs, and Models
- 🔧 **Ultra-Low Coupling** — No forced naming conventions; easily extensible with third-party classes
- 📦 **Built-in Components** — Template engine, routing, Redis cache, pagination, image processing, email, file uploads, and more
- 🛡️ **Security** — Input filtering, CSRF token generation, strict session cookies, file-lock mechanism
- 🚀 **Template Compilation** — Templates are compiled to PHP and cached atomically, with automatic recompilation on change
- 📱 **Mobile Detection** — Built-in user-agent based mobile device detection
- 🗄️ **Database** — PDO driver with explicit error handling, connection-loss retry for reads, and transactions
- 📊 **Debug Mode** — Runtime performance stats including DB query counts and execution time

## Quick Start

### Requirements

- PHP 8.1+ (tested on PHP 8.3)
- MySQL 5.7+ or SQLite (optional, via PDO)
- PHP extensions: `pdo`, `pdo_mysql` or `pdo_sqlite`, `fileinfo`, optional `redis`, `gd`

The framework targets standard PHP runtimes (PHP-FPM / CLI). Long-running Swoole/Webman adapters are not supported.

### 1. Create Your Entry Point

```php
<?php
// index.php
define('INIT_MPHP', 'my-app');
define('INDEX_PATH', __DIR__.'/');
define('WEB_PATH',   __DIR__.'/');
define('MPHP_PATH',  realpath(INDEX_PATH.'../../mPHP/').'/');

include MPHP_PATH . 'mPHP.php';
$mPHP = mPHP::init();
$mPHP->run();
```

### 2. Initialize Project Directories

After creating or cloning a project, run the idempotent initializer once (it only creates missing directories and can be re-run safely):

```bash
php ../mPHP/bin/mphp-init --root=.   # framework alongside the project
vendor/bin/mphp-init --root=.        # installed via Composer
```

It creates the standard `libs/` skeleton (`controllers`, `models`, `services`, `daos`, `tpl`) and writable directories (`cache`, `cache/html`, `cache/tpl_c`, `logs`). The public directory is auto-detected (`public/` or `web/`) and can be overridden with `--web=`. Pass repeated `--dir=` options for extra writable directories, or declare `$CFG['init_dirs']` (relative to `INDEX_PATH`) and call `initModel::initDirs()` from your own CLI entry.

`initModel::initDb()` remains available for schema bootstrap (`libs/initdata/tables.sql`). Because it drops and recreates tables, it is CLI-only.

### 3. Create a Controller

```php
<?php
// libs/controllers/indexController.php
class indexController extends controller {
    public function indexAction() {
        self::$view->data['title'] = 'Hello mPHP';
        self::$view->loadTpl('index');
    }
}
```

### 4. Create a Template

```html
<!-- libs/tpl/index.tpl.html -->
<!DOCTYPE html>
<html>
<head><title><!--# echo $title #--></title></head>
<body>
    <h1><!--# echo $title #--></h1>
</body>
</html>
```

## Architecture

```
your-project/
├── libs/
│   ├── controllers/           # Controller classes
│   ├── services/              # Business logic layer
│   ├── daos/                  # Data access layer
│   ├── models/                # Application models
│   ├── tpl/                   # Template files (*.tpl.html)
│   ├── cache/                 # Compiled templates & caches
│   ├── logs/                  # Log files
│   └── exts/class/            # Third-party classes
└── public/                    # Public directory
    ├── index.php              # Entry point
    └── static/
        ├── js/                # JavaScript files
        ├── css/               # Stylesheets
        └── images/            # Images

mPHP/                          # Framework core
├── mPHP.php                   # Core classes (router, view, controller, etc.)
├── inc/functions.php          # Helper functions (U, M, S, D, P)
├── inc/exceptions.php         # HTTP exception classes
├── models/                    # Built-in model components
│   ├── pdoModel.php           # PDO database driver
│   ├── sessionModel.php       # Native PHP session wrapper
│   ├── imageModel.php         # Image processing (GD & ImageMagick)
│   ├── uploadModel.php        # File upload handling
│   ├── emailModel.php         # SMTP email sending
│   ├── pageModel.php          # Pagination
│   ├── poolModel.php          # Per-request DB connection pool
│   ├── lockModel.php          # File-lock mechanism
│   ├── initModel.php          # Directory / schema initializer
│   └── cache/
│       └── redisModel.php     # Redis cache & queue
└── tpl/error.tpl.html         # Default error template
```

### URL Routing

mPHP supports three URL styles:

| Style | Example | Config |
|-------|---------|--------|
| Query String | `?c=article&a=view&id=1` | Default |
| Directory | `/article/view/id/1.html` | `url_type = 'DIR'` |
| Flat | `/article-view-id-1.html` | `url_type = 'NODIR'` |

Custom routing rules can be defined in the config:

```php
$CFG['router']['article'] = [
    ['#^/article/(\d+)\.html$#', '?c=article&a=view&id=$1'],
];
```

### Helper Functions

| Function | Description |
|----------|-------------|
| `M('model')` | Get singleton Model instance |
| `S('service')` | Get singleton Service instance |
| `D('dao')` | Get singleton DAO instance |
| `U($url)` | Generate URL with routing rules |
| `P($var)` | Debug output (print_r/var_dump) |

## Caching

Redis is the built-in cache backend:

```php
$cache = M('cache\redis', mPHP::$CFG['redis']);
$cache->set('key', 'value', 3600);
$value = $cache->get('key');
```

HTTP/static page caching is the responsibility of the web server or application layer; the template engine only renders and does not maintain a separate page cache.

## Testing

mPHP includes a PHPUnit test suite:

```bash
composer install
vendor/bin/phpunit
```

Test coverage includes: template compilation and rendering, routing, request/response handling, PDO CRUD, safe input filtering, string utilities, directory operations, pagination, environment loading, SQL profiler, and helper functions. CI runs lint + tests on PHP 8.1 and 8.3.

## License

This project is licensed under the [MIT License](LICENSE).

## Author

**mo2g** — [mo2g.com](http://mo2g.com) · [GitHub](https://github.com/mo2g)

---

*Originally created in 2012, maintained with ❤️ for over a decade.*
