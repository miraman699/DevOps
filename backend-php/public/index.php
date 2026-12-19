<?php

declare(strict_types=1);

use App\Http\Request;
use App\Kernel;

require dirname(__DIR__) . '/vendor/autoload.php';

$kernel = Kernel::fromEnvironment();
$kernel->handle(Request::fromGlobals())->send();
