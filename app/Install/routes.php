<?php
/**
 * Installer routes — only registered while MediFlow is NOT installed (see App::run()).
 * After installation these URLs return 404.
 * @var MediFlow\Core\Router $router
 */

use MediFlow\Install\InstallController as I;

$router->get('/install', [I::class, 'requirements']);
$router->post('/install/unlock', [I::class, 'unlock']);
$router->get('/install/database', [I::class, 'database']);
$router->post('/install/database', [I::class, 'saveDatabase']);
$router->get('/install/hospital', [I::class, 'hospital']);
$router->post('/install/hospital', [I::class, 'saveHospital']);
$router->get('/install/admin', [I::class, 'admin']);
$router->post('/install/admin', [I::class, 'saveAdmin']);
$router->get('/install/review', [I::class, 'review']);
$router->post('/install/run', [I::class, 'run']);
