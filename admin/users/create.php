<?php
require_once __DIR__.'/../../includes/app.php';
requireRole('admin');
if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='GET') redirect('index.php#create-user');
require __DIR__.'/form.php';
