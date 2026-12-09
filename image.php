<?php
require __DIR__.'/bootstrap.php'; require_login();
$id=(int)($_GET['id']??0);$kind=($_GET['kind']??'')==='original'?'original_image':'generated_image';
$q=db()->prepare("SELECT {$kind} AS filename FROM projects WHERE id=? AND user_id=?");$q->execute([$id,(int)user()['id']]);$row=$q->fetch();
if(!$row){http_response_code(404);exit;}$path=__DIR__.'/uploads/'.(int)user()['id'].'/'.$row['filename'];
if(!is_file($path)){http_response_code(404);exit;}$mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)){http_response_code(415);exit;}
header('Content-Type: '.$mime);header('Content-Length: '.filesize($path));header('Cache-Control: private, max-age=3600');header('X-Content-Type-Options: nosniff');readfile($path);
