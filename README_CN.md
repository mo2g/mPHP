# mPHP — 轻量级 PHP MVC 框架

<p align="center">
  <strong>一个简约、高性能的 PHP MVC 框架，为学习和实战而生。</strong>
</p>

<p align="center">
  <a href="#特性">特性</a> •
  <a href="#快速开始">快速开始</a> •
  <a href="#目录结构">目录结构</a> •
  <a href="#缓存">缓存</a> •
  <a href="#测试">测试</a> •
  <a href="#开源协议">开源协议</a> •
  <a href="./README.md">English</a>
</p>

---

## 简介

**mPHP** 是一个 2012 年创建的轻量级 PHP MVC 框架，最初用于学习和分享 MVC 架构知识。多年来，它从一个 PHP 5.5 的学习项目，演进为一个实际驱动作者技术博客 [mo2g.com](http://mo2g.com) 的实用框架。

框架强调**简洁**、**低耦合**和**最小开销**，非常适合理解 MVC 架构原理以及构建轻量级 Web 应用。

## 特性

- 🏗️ **MVC 架构** — Controller、Service、DAO、Model 层次分明
- 🔧 **超低耦合** — 不强制命名规范，轻松扩展第三方类
- 📦 **内置组件** — 模板引擎、路由、Redis 缓存、分页、图片处理、邮件、文件上传等
- 🛡️ **安全机制** — 输入过滤、CSRF 令牌、严格的会话 Cookie、文件锁
- 🚀 **模板编译** — 模板编译为 PHP 并原子写入缓存，修改后自动重编译
- 📱 **移动端检测** — 内置 User-Agent 移动设备识别
- 🗄️ **数据库** — PDO 驱动，显式错误处理、读查询断线重连重试、事务支持
- 📊 **调试模式** — 运行时性能统计，包括数据库查询次数和执行时间

## 快速开始

### 环境要求

- PHP 8.1+（已在 PHP 8.3 验证）
- MySQL 5.7+ 或 SQLite（可选，通过 PDO）
- PHP 扩展：`pdo`、`pdo_mysql` 或 `pdo_sqlite`、`fileinfo`，可选 `redis`、`gd`

框架面向标准 PHP 运行时（PHP-FPM / CLI），不支持 Swoole/Webman 等常驻内存适配。

### 1. 创建入口文件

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

### 2. 初始化项目目录

克隆或新建项目后，执行一次幂等的初始化命令（只创建缺失目录，可重复执行）：

```bash
php ../mPHP/bin/mphp-init --root=.   # 框架与项目同级时
vendor/bin/mphp-init --root=.        # 通过 Composer 安装时
```

命令会创建标准 `libs/` 骨架（`controllers`、`models`、`services`、`daos`、`tpl`）与可写目录（`cache`、`cache/html`、`cache/tpl_c`、`logs`）；公开目录会自动识别 `public/` 或 `web/`，也可用 `--web=` 指定。额外的可写目录可用重复的 `--dir=` 传入，或在应用配置中声明 `$CFG['init_dirs']`（相对 `INDEX_PATH`）后由应用 CLI 调用 `initModel::initDirs()`。

`initModel::initDb()` 仍保留用于建库建表（`libs/initdata/tables.sql`），由于会 DROP 并重建表，仅允许 CLI 显式调用。

### 3. 创建控制器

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

### 4. 创建模板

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

## 目录结构

```
你的项目/
├── libs/
│   ├── controllers/           # 控制器
│   ├── services/              # 业务逻辑层
│   ├── daos/                  # 数据访问层
│   ├── models/                # 应用模型
│   ├── tpl/                   # 模板文件 (*.tpl.html)
│   ├── cache/                 # 编译后的模板和缓存
│   ├── logs/                  # 日志文件
│   └── exts/class/            # 第三方类
└── public/                    # 公开目录
    ├── index.php              # 入口文件
    └── static/
        ├── js/                # JavaScript 文件
        ├── css/               # 样式文件
        └── images/            # 图片资源

mPHP/                          # 框架核心
├── mPHP.php                   # 核心类（router, view, controller 等）
├── inc/functions.php          # 辅助函数（U, M, S, D, P）
├── inc/exceptions.php         # HTTP 异常类
├── models/                    # 内置模型组件
│   ├── pdoModel.php           # PDO 数据库驱动
│   ├── sessionModel.php       # 原生 PHP Session 封装
│   ├── imageModel.php         # 图片处理（GD 和 ImageMagick）
│   ├── uploadModel.php        # 文件上传
│   ├── emailModel.php         # SMTP 邮件发送
│   ├── pageModel.php          # 分页组件
│   ├── poolModel.php          # 请求级数据库连接池
│   ├── lockModel.php          # 文件锁
│   ├── initModel.php          # 目录 / 数据库初始化
│   └── cache/
│       └── redisModel.php     # Redis 缓存与队列
└── tpl/error.tpl.html         # 默认错误模板
```

### URL 路由

mPHP 支持三种 URL 风格：

| 风格 | 示例 | 配置 |
|------|------|------|
| 查询字符串 | `?c=article&a=view&id=1` | 默认 |
| 目录式 | `/article/view/id/1.html` | `url_type = 'DIR'` |
| 扁平式 | `/article-view-id-1.html` | `url_type = 'NODIR'` |

还支持自定义路由规则：

```php
$CFG['router']['article'] = [
    ['#^/article/(\d+)\.html$#', '?c=article&a=view&id=$1'],
];
```

### 辅助函数

| 函数 | 说明 |
|------|------|
| `M('model')` | 获取 Model 单例实例 |
| `S('service')` | 获取 Service 单例实例 |
| `D('dao')` | 获取 DAO 单例实例 |
| `U($url)` | 根据路由规则生成 URL |
| `P($var)` | 调试输出（print_r/var_dump）|

## 缓存

内置缓存后端为 Redis：

```php
$cache = M('cache\redis', mPHP::$CFG['redis']);
$cache->set('key', 'value', 3600);
$value = $cache->get('key');
```

HTTP 静态页缓存由 Web 服务器或应用层负责，模板引擎只负责渲染，不再维护独立的页面缓存。

## 测试

mPHP 包含 PHPUnit 单元测试：

```bash
composer install
vendor/bin/phpunit
```

测试覆盖：模板编译与渲染、路由、请求/响应处理、PDO 增删改查、输入过滤（`safe` 类）、字符串工具、目录操作、分页、环境变量加载、SQL 探针、辅助函数。CI 在 PHP 8.1 与 8.3 上执行语法检查与测试。

## 开源协议

本项目基于 [MIT License](./LICENSE) 开源协议。

## 作者

**mo2g** — [mo2g.com](http://mo2g.com) · [GitHub](https://github.com/mo2g)

---

*创建于 2012 年，用 ❤️ 维护超过十年。*
