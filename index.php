<?php
require __DIR__.'/bootstrap.php';
require_login();
$page=file_get_contents(__DIR__.'/workspace.html');
$page=str_replace('Your name',h(user()['name']),$page);
$initial=mb_strtoupper(mb_substr(user()['name'],0,1));
$page=str_replace('>A</span>', '>'.$initial.'</span>', $page);
$page=str_replace('class="userdot">A</span>', 'class="userdot">'.$initial.'</span>', $page);
$page=str_replace('<body>', '<body><script>window.SPACEGENIE='.json_encode(['csrf'=>csrf_token(),'user'=>user()['name']],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP).';</script>', $page);
echo $page;
