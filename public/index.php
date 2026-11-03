<?php
declare(strict_types=1);

/**
 * MediFlow front controller.
 * Developed by Web Solute Integrated Ltd — https://websolute.com.ng/
 */

define('MF_ROOT', dirname(__DIR__));
define('MF_START', microtime(true));

require MF_ROOT . '/app/bootstrap.php';

$app = new MediFlow\Core\App();
$app->run();
