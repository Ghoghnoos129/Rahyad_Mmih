<?php
declare(strict_types=1);

use App\Core\Auth;

require __DIR__ . '/app/Bootstrap.php';

Auth::logout();
header('Location: login.php');
exit;
