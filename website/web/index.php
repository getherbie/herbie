<?php

declare(strict_types=1);

use herbie\Application;
use herbie\ApplicationPaths;
use Laminas\Diactoros\ServerRequestFactory;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

herbie\handle_internal_webserver_assets(__FILE__);

(new Application(
    applicationPaths: new ApplicationPaths(
        app: dirname(__DIR__, 2),
        site: dirname(__DIR__) . '/site',
        web: __DIR__,
    ),
    serverRequest: ServerRequestFactory::fromGlobals(),
))->run();
