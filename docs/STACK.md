# Stack

## Used

| Tool | Why |
|---|---|
| PHP 8.4 or later | Every source file uses `declare(strict_types=1)`; the code uses readonly properties, `match`, first-class callables and `new` without parentheses. |
| Composer | Package management and PSR-4 autoloading of the `Trysac\WpHeadlessApiKit` namespace. |
| Standard library only | Runtime dependencies: none. Hashing, JSON and base64 come from PHP core. |
| brain/monkey 2.6 to 3 (dev only) | Test doubles for the WordPress functions used by `Kit::register()`. |
| PHPUnit | Test framework; the tests use attributes such as `DataProvider` and `TestDox`. |

## Discarded

The specification names no discarded tools or alternatives.
