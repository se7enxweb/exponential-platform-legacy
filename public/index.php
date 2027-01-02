<?php

use App\Kernel;

// Messages of PHP about packages that are loaded before the error handler go to the log of PHP,
// not into the page or the output: there they would come first, and no session could start.
ini_set('display_errors', '0');

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
