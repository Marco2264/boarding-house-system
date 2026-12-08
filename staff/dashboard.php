<?php
require_once __DIR__.'/../includes/app.php';
requireRole('staff');
redirect('../dashboard.php');
