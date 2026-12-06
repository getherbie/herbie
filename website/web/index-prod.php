<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use herbie\Application;
use herbie\ApplicationPaths;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\StreamFactory;

$appPath = dirname(__DIR__);

// create application paths
$appPaths = new ApplicationPaths($appPath);

$app = new Application(
    $appPaths,
    serverRequest: ServerRequestFactory::fromGlobals(),
    responseFactory: new ResponseFactory(),
    serverRequestFactory: new ServerRequestFactory(),
    streamFactory: new StreamFactory(),
);

// run application
$app->run();
