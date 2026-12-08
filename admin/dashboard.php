<?php
require_once __DIR__.'/../includes/app.php';
requireRole('admin');
redirect('../dashboard.php');
