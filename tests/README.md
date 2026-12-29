# Core image tests

These unit tests exercise this checkout directly using a compatible Laravel host's installed PHPUnit and Composer dependencies. They create an isolated container and do not boot the host application, read its environment or connect to a database.

From this repository, run:

```sh
php /path/to/laravel-host/vendor/bin/phpunit --no-configuration \
    --bootstrap /path/to/laravel-host/vendor/autoload.php \
    tests/Unit/AssetImageTransformationTest.php

php /path/to/laravel-host/vendor/bin/phpunit --no-configuration \
    --bootstrap /path/to/laravel-host/vendor/autoload.php \
    tests/Unit/AssetImageDeliveryTest.php
```
