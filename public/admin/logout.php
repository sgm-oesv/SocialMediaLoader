<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use SMF\Auth;

Auth::logout();
header('Location: login.php');
exit;
