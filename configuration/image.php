<?php
require_once __DIR__.'/../includes/app.php';
$type=textValue($_GET,'type');
if(!in_array($type,['logo','banner'],true))failPage('Image not found.',404);
$file=systemSettings($pdo)[$type.'_filename'];
if(!$file || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D',$file))failPage('Image not found.',404);
$path=__DIR__.'/../uploads/branding/'.$file;
if(!is_file($path))failPage('Image not found.',404);
$info=brandingImageInfo($path);
header('Content-Type: '.$info['mime']);header('Content-Length: '.filesize($path));header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=0, must-revalidate');
$etag='"'.hash_file('sha256',$path).'"';header('ETag: '.$etag);
session_write_close();
if(($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')===$etag){http_response_code(304);exit;}
readfile($path);
