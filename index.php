<?php
require_once __DIR__.'/includes/app.php';
redirect(isLoggedIn() ? 'dashboard.php' : 'landing.php');
