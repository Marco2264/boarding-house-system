<?php
require_once __DIR__.'/../includes/app.php';
requireLogin();
requirePermission('collect_payments');
redirect(userCan('manage_rooms') ? '../rooms/index.php' : '../boarders/index.php');