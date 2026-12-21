# [Wordpress Encore](https://github.com/antiseptikk/wordpress-encore)

[![Packagist](https://img.shields.io/packagist/v/antiseptikk/wordpress-encore.svg)](https://packagist.org/packages/antiseptikk/wordpress-encore)

Simple and light script to handle and register Webpack Encore assets to WordPress. 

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
        $this->encore->enqueue('app', 'main', []);
    }
}
```

## Options

The third argument of `register()` and `enqueue()` accepts the following keys:

| Key | Default | Description |
|---|---|---|
| `js` | `true` | Register the JavaScript files of the entry point. |
| `css` | `true` | Register the CSS files of the entry point. |
| `js_dep` | `[]` | Handles the scripts depend on. |
| `css_dep` | `[]` | Handles the styles depend on. |
| `in_footer` | `true` | Passed as is to `wp_register_script()`. |
| `media` | `'all'` | Passed as is to `wp_register_style()`. |

### Loading strategy

Since WordPress 6.3, `in_footer` can be an array carrying a loading strategy:

```php
$encore->enqueue('app', 'main', [
    'in_footer' => [
        'in_footer' => true,
        'strategy' => 'defer',
    ],
]);
```

The files of an entry point depend on each other, so prefer `defer`, which keeps their execution order, over `async`.

## Contribution

Pull requests are welcome. For major changes, please open an issue first to discuss what you would like to change.

## License

[MIT](https://choosealicense.com/licenses/mit/)
