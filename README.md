# [Wordpress Encore](https://github.com/antiseptikk/wordpress-encore)

[![Packagist](https://img.shields.io/packagist/v/antiseptikk/wordpress-encore.svg)](https://packagist.org/packages/antiseptikk/wordpress-encore)

Simple and light script to handle and register Webpack Encore assets to WordPress. 

## Requirements

- PHP 8.2 or newer
- WordPress 6.3 or newer to use a loading strategy (`defer`, `async`)

## Installation

### Using Composer

```bash
composer require antiseptikk/wordpress-encore
```

Then in your `functions.php` file of your theme, load composer auto-loader.

```php
<?php

require_once __DIR__ . '/vendor/autoload.php';

$encore = new \Antiseptikk\Encore('build', '1.0.0', 'https://my-website.com');
```

The third argument is the origin of your website, scheme included and without trailing slash. It is prepended to the
paths found in `entrypoints.json`, so `/build/app.js` becomes `https://my-website.com/build/app.js`. Assets served
from an absolute URL (webpack dev-server, CDN) are left untouched.

#### Using [WPress composer-skeleton](https://github.com/agencearcange/wordpress-composer-skeleton)

We recommend using [WPress composer-skeleton](https://github.com/agencearcange/wordpress-composer-skeleton)  for using this library, 
you can use config constants like `WP_HOME`

```php
<?php

$encore = new \Antiseptikk\Encore('build', '1.0.0', WP_HOME);
```

## Example

```PHP
<?php

use Antiseptikk\Encore;

class Bootstrap
{
    private $encore;   

    public function __construct()
    {
        $this->encore = new Encore('build', '1.0.0', WP_HOME);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function enqueue_assets()
    {
        $this->encore->enqueue('main');
    }
}
```

## Options

The second argument of `register()` and `enqueue()` accepts the following keys:

| Key | Default | Description |
|---|---|---|
| `js` | `true` | Register the JavaScript files of the entry point. |
| `css` | `true` | Register the CSS files of the entry point. |
| `js_dep` | `[]` | Handles the scripts depend on. |
| `css_dep` | `[]` | Handles the styles depend on. |
| `in_footer` | `true` | Passed as is to `wp_register_script()`. |
| `media` | `'all'` | Passed as is to `wp_register_style()`. |
| `integrity` | `true` | Add the integrity hashes of the build to the tags, when it has some. |

### Loading strategy

Since WordPress 6.3, `in_footer` can be an array carrying a loading strategy:

```php
$encore->enqueue('main', [
    'in_footer' => [
        'in_footer' => true,
        'strategy' => 'defer',
    ],
]);
```

The files of an entry point depend on each other, so prefer `defer`, which keeps their execution order, over `async`.

## Handles

The script and the style of an entry point are registered under the handle `encore_<entry point>`, which does not
change between builds. Use `getHandle()` to attach data or inline code to it:

```php
$encore->enqueue('main');

wp_localize_script($encore->getHandle('main'), 'myData', ['ajaxUrl' => admin_url('admin-ajax.php')]);
```

The other files of the entry point (runtime, shared chunks) keep a handle derived from their path, so a chunk shared by
several entry points is only loaded once.

The `encore` prefix can be changed with the fifth constructor argument, which is useful when a theme and a plugin both
use this library:

```php
$encore = new \Antiseptikk\Encore('build', '1.0.0', WP_HOME, __DIR__, 'my_plugin');
```

## Subresource integrity

When the build is made with Encore's `enableIntegrityHashes()`, the `integrity` and `crossorigin="anonymous"`
attributes are added to the script and style tags. Nothing to configure.

Turn it off if a plugin minifies, combines or otherwise rewrites the assets, since the browser would then refuse
the modified files:

```php
$encore->enqueue('main', ['integrity' => false]);
```

## Dev server

`encore dev-server` works without any configuration. Encore still writes `entrypoints.json` to the output directory,
with URLs that point to the dev server (`http://localhost:8080/...`), and these are registered as they are. Hot reloading
is handled by the scripts Encore serves.

Things to know:

- Stopping the dev server leaves that `entrypoints.json` on disk, so the pages keep asking for files nobody serves.
  Run `encore dev` or `encore production` to write it again.
- If the site is served over HTTPS, the browser may block assets loaded from an HTTP dev server. Start it with
  `encore dev-server --server-type https`.
- If the site is not opened on the machine that runs the dev server (Docker, a virtual machine, another device),
  `localhost` is the wrong host for the browser. Give the dev server a reachable one with `--host` and `--public`.

## Missing build

When `entrypoints.json` is missing or invalid, or the entry point does not exist:

- with `WP_DEBUG` enabled, an exception is thrown;
- otherwise the error is written to the PHP error log and nothing is registered, so the page still renders.

The sixth constructor argument forces one behaviour or the other:

```php
$encore = new \Antiseptikk\Encore('build', '1.0.0', WP_HOME, strict: true);
```

## Upgrading from 1.x

- PHP 8.2 or newer is required.
- `register()`, `enqueue()` and `getAssets()` no longer take a name as first argument, and the config is optional:
  `enqueue('app', 'main', [])` becomes `enqueue('main')`.
- Handles changed. The entry point file is now `encore_main` instead of `symfony_encore_app_/build/main.js_script`, and
  `getHandle()` takes the entry point name only.
- `getEntrypoint()` no longer takes an argument.
- `getManifest()` was removed; it was not used by the library.
- A missing build no longer throws unless `WP_DEBUG` is enabled. Pass `strict: true` to keep the 1.x behaviour.

## Contribution

Pull requests are welcome. For major changes, please open an issue first to discuss what you would like to change.

### Running the tests

```bash
composer lint
vendor/bin/phpstan analyse
composer test
```

The integration tests render pages in a real WordPress started with [wp-env](https://www.npmjs.com/package/@wordpress/env),
which needs Docker and Node:

```bash
npm install
npm run env:start
composer test:integration
npm run env:stop
```

## License

[MIT](https://choosealicense.com/licenses/mit/)
