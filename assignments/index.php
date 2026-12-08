<?php
require_once __DIR__.'/../includes/app.php';
requireLogin();
$id=validId($_GET['boarder_id'] ?? null);
redirect($id ? '../boarders/view.php?id='.$id.'#room-management' : '../boarders/index.php');
