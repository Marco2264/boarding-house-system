<?php
require_once __DIR__.'/../includes/app.php';
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
requireLogin();
if ($_SERVER['REQUEST_METHOD']==='POST') { postGuard();logoutSession();redirect('login.php'); }
pageStart('Logout'); ?><p>Log out of this account?</p><form method="post"><?php csrfField(); ?><button>Logout</button></form><?php pageEnd(); ?>
