<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../includes/security.php';
require __DIR__.'/../config/database.php';
$username=trim(getenv('BOOTSTRAP_USERNAME') ?: '');
$password=getenv('BOOTSTRAP_PASSWORD') ?: '';
if(!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/D',$username) || strlen($password)<12){fwrite(STDERR,"Set BOOTSTRAP_USERNAME and BOOTSTRAP_PASSWORD (at least 12 characters) in the process environment.\n");exit(1);}
if($pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND status='active'")->fetchColumn()){fwrite(STDERR,"An active administrator already exists; no account created.\n");exit(1);}
$statement=$pdo->prepare("INSERT INTO users(name,username,password,role,status) VALUES (?,?,?,'admin','active')");
$statement->execute(['System Administrator',$username,appPasswordHash($password)]);
echo "Administrator created. Clear the bootstrap environment variables.\n";
