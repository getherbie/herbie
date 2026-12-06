<?php

declare(strict_types=1);

use herbie\Application;
use herbie\ApplicationPaths;
use Laminas\Diactoros\ServerRequestFactory;

require_once dirname(__DIR__) . '/vendor/autoload.php';

(new Application(
    applicationPaths: new ApplicationPaths(app: dirname(__DIR__)),
    serverRequest: ServerRequestFactory::fromGlobals(),
))->run();
