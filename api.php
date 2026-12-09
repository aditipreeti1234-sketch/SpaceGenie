<?php
require __DIR__ . '/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error'=>'POST required.'],405);
verify_csrf();
$action=$_POST['action']??''; $uid=(int)user()['id'];

function project_row(array $p): array {
    $p['id']=(int)$p['id']; $p['budget']=(float)$p['budget'];
    $p['recommendations']=json_decode($p['recommendations']??'[]',true) ?: [];
    $p['generated_extension']=pathinfo($p['generated_image'],PATHINFO_EXTENSION);
    $p['original_url']='image.php?id='.$p['id'].'&kind=original'; $p['generated_url']='image.php?id='.$p['id'].'&kind=generated';
    return $p;
}
function image_upload(array $file, bool $inferenceCopy=false): array {
    if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new RuntimeException('Choose a room photo to continue.');
    if (($file['size']??0)>8*1024*1024) throw new RuntimeException('The room photo must be smaller than 8 MB.');
    $tmp=$file['tmp_name']??''; $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($allowed[$mime]) || !@getimagesize($tmp)) throw new RuntimeException('Upload a valid JPG, PNG, or WEBP image.');
    $size=getimagesize($tmp); if ((!$inferenceCopy&&($size[0]<256||$size[1]<256||$size[0]>12000||$size[1]>12000))||($inferenceCopy&&($size[0]>=512||$size[1]>=512))) throw new RuntimeException($inferenceCopy?'The inference copy must be smaller than 512 by 512 pixels.':'Image dimensions must be between 256 and 12,000 pixels.');
    return [$tmp,$mime,$allowed[$mime]];
}
function cloudflare_request(string $url, string $token, $body, int $timeout, array $headers=[]): array {
    $retryAfter='';
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>array_merge(['Authorization: Bearer '.$token],$headers),CURLOPT_POSTFIELDS=>$body,CURLOPT_TIMEOUT=>$timeout,CURLOPT_CONNECTTIMEOUT=>20,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$retryAfter){if(stripos($line,'Retry-After:')===0)$retryAfter=trim(substr($line,12));return strlen($line);}]);
    $response=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_error($ch); curl_close($ch);
    if ($response===false) {
        if (stripos($err,'timed out')!==false) throw new RuntimeException('timeout|The remote AI request timed out. No result was saved; wait before trying again.');
        throw new RuntimeException('unavailable|Could not connect to Cloudflare Workers AI. Check the network and provider configuration.');
    }
    $json=json_decode($response,true);
    if ($status<200||$status>=300) {
        $detail=is_array($json)?($json['errors'][0]['message']??$json['error']['message']??''):'';
        if($detail&&preg_match('/quota|rate.?limit|too many requests|queue|capacity|overload/i',$detail)) throw new RuntimeException('busy|Cloudflare reports quota exhaustion or a busy inference queue. Try again later. '.mb_substr($detail,0,250).($retryAfter?' Retry after '.$retryAfter.' seconds.':''));
        if($status===429) throw new RuntimeException('busy|Cloudflare is busy or the daily free quota is exhausted. Try again after the quota reset.'.($retryAfter?' Retry after '.$retryAfter.' seconds.':''));
        if($status===401||$status===403) throw new RuntimeException('config|Cloudflare rejected the credentials or token permissions. Verify the account ID and Workers AI API token.');
        if($status===524||$status>=500) throw new RuntimeException('unavailable|Cloudflare Workers AI is temporarily unavailable or timed out. No result was saved; retry later.');
        throw new RuntimeException('provider|Cloudflare Workers AI returned HTTP '.$status.'. '.mb_substr($detail,0,400));
    }
    if(!is_array($json)) throw new RuntimeException('provider|Cloudflare returned an unreadable response.');
    if(($json['success']??true)===false) { $detail=$json['errors'][0]['message']??'The model rejected the request.'; if(preg_match('/quota|rate.?limit|too many requests|queue|capacity|overload/i',$detail))throw new RuntimeException('busy|Cloudflare reports quota exhaustion or a busy inference queue. Try again later. '.mb_substr($detail,0,250)); throw new RuntimeException('provider|'.$detail); }
    return $json;
}

if ($action==='generate'||$action==='diagnostic') {
    $aiFile=__DIR__.'/ai_config.php'; $ai=is_file($aiFile)?require $aiFile:require __DIR__.'/ai_config.example.php';
    $account=trim($ai['account_id']??''); $token=trim($ai['api_token']??'');
    if (($ai['provider']??'')!=='cloudflare_workers_ai'||!preg_match('/^[a-f0-9]{32}$/i',$account)||!$token) json_out(['error'=>'Cloudflare Workers AI is not configured. Set CLOUDFLARE_ACCOUNT_ID and CLOUDFLARE_API_TOKEN server-side or fill in ai_config.php. This app does not enable paid billing.'],503);
    if (!function_exists('curl_init')) json_out(['error'=>'PHP cURL is required. Enable the curl extension in XAMPP php.ini.'],500);
    $timeout=max(30,min(300,(int)($ai['timeout_seconds']??240))); @set_time_limit($timeout+20);
    try {
        [$tmp,$mime,$ext]=image_upload($_FILES['photo']??[]);
        [$inputTmp,$inputMime,$inputExt]=image_upload($_FILES['input_photo']??[],true);
        $room=trim($_POST['room']??''); $roomSize=mb_substr(trim($_POST['size']??''),0,80); $style=trim($_POST['style']??''); $colors=trim($_POST['colors']??''); $notes=trim($_POST['needs']??''); $budget=(float)($_POST['budget']??0);
        $rooms=['Living room','Bedroom','Home office','Dining room','Kitchen','Kids’ room','Other'];
        $styles=['Warm minimal','Modern','Bohemian','Scandinavian','Classic','Eclectic','Industrial','Japandi'];
        if(!in_array($room,$rooms,true)||!in_array($style,$styles,true)||$budget<=0||$budget>100000000) throw new RuntimeException('Choose a room, a style, and a valid budget.');
        $root=__DIR__.'/uploads/'.$uid;
        if($action==='generate'&&!is_dir($root)&&!mkdir($root,0750,true)) throw new RuntimeException('Could not create the project image folder.');
        $base=bin2hex(random_bytes(18)); $original=$base.'-original.'.$ext; $generated=$base.'-design.png';
        if($action==='generate'&&!move_uploaded_file($tmp,$root.'/'.$original) && !copy($tmp,$root.'/'.$original)) throw new RuntimeException('Could not save the uploaded photo.');
        $prompt="Redesign reference image 0 as a {$style} {$room}. Preserve its camera position, architecture, layout, walls, ceiling, floor, doors and windows as closely as possible. Change only interior finishes, furniture, lighting and decorations. Preferred colours: ".($colors?:'choose a harmonious palette').". Budget: INR ".number_format($budget).". Room size: ".($roomSize?:'not specified').". Preferences: ".($notes?:'none').". Make one photorealistic interior design image, with no text or collage.";
        $baseUrl='https://api.cloudflare.com/client/v4/accounts/'.$account.'/ai/run/';
        $model=trim($ai['image_model']??'@cf/black-forest-labs/flux-2-klein-4b','/');
        if(!preg_match('/^@cf\/[a-z0-9-]+\/[a-z0-9.-]+$/i',$model)) throw new RuntimeException('The configured Cloudflare image model name is invalid.');
        $image=cloudflare_request($baseUrl.$model,$token,['prompt'=>$prompt,'input_image_0'=>new CURLFile($inputTmp,$inputMime,'reference.'.$inputExt),'width'=>1024,'height'=>768],$timeout);
        $encoded=$image['result']['image']??$image['result']['b64_json']??$image['image']??'';
        if(is_string($encoded)) $bytes=base64_decode(preg_replace('#^data:image/[^;]+;base64,#','',$encoded),true); else $bytes=false;
        if(!$bytes&&isset($image['result'])&&is_string($image['result'])) $bytes=base64_decode($image['result'],true);
        $dims=$bytes?@getimagesizefromstring($bytes):false;
        if(!$dims) throw new RuntimeException('provider|Cloudflare did not return a valid image. Nothing was saved as an AI result.');
        $outputExtensions=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'];
        if(!isset($outputExtensions[$dims[2]])) throw new RuntimeException('provider|Cloudflare returned an unsupported image format. Nothing was saved as an AI result.');
        if($action==='diagnostic') { json_out(['ok'=>true,'provider'=>'Cloudflare Workers AI','model'=>$model,'message'=>'The model accepted the room-photo reference and returned a valid generated image. This diagnostic did not create a project.','output_width'=>$dims[0],'output_height'=>$dims[1],'output_format'=>$outputExtensions[$dims[2]]]); }
        $generated=$base.'-design.'.$outputExtensions[$dims[2]];
        if(file_put_contents($root.'/'.$generated,$bytes,LOCK_EX)===false) throw new RuntimeException('Could not save the generated image locally.');
        $recPrompt="Return a JSON object only with keys summary, wall_colour, furniture (array of 2 objects with name/detail/estimated_inr), lighting (array of 1 object with name/detail/estimated_inr), decorations (array of 2 objects with name/detail/estimated_inr), and palette (array of 3 colour names). Give practical interior-design recommendations whose approximate total fits INR {$budget}. Room: {$room}; style: {$style}; preferred colours: {$colors}; size: {$roomSize}; preferences: {$notes}. Treat prices as estimates.";
        $recModel=trim($ai['recommendation_model']??'@cf/meta/llama-4-scout-17b-16e-instruct','/');
        if(!preg_match('/^@cf\/[a-z0-9-]+\/[a-z0-9.-]+$/i',$recModel)) throw new RuntimeException('The configured Cloudflare recommendation model name is invalid.');
        $text=cloudflare_request($baseUrl.$recModel,$token,json_encode(['messages'=>[['role'=>'user','content'=>$recPrompt]],'max_tokens'=>700],JSON_UNESCAPED_UNICODE),$timeout,['Content-Type: application/json']);
        $recommendText=trim($text['result']['response']??'');
        $recommend=json_decode($recommendText,true);
        if(!$recommend&&preg_match('/\{.*\}/s',$recommendText,$jsonMatch)) $recommend=json_decode($jsonMatch[0],true);
        if(!$recommend) throw new RuntimeException('provider|The recommendations model returned invalid data. No project was saved.');
        $title=$style.' '.$room;
        $st=db()->prepare('INSERT INTO projects (user_id,title,room_type,room_size,design_style,budget,colors,notes,status,recommendations,original_image,generated_image) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $st->execute([$uid,$title,$room,$roomSize,$style,$budget,mb_substr($colors,0,255),$notes,'Draft',json_encode($recommend,JSON_UNESCAPED_UNICODE),$original,$generated]);
        $id=(int)db()->lastInsertId(); $q=db()->prepare('SELECT * FROM projects WHERE id=? AND user_id=?'); $q->execute([$id,$uid]);
        json_out(['project'=>project_row($q->fetch())]);
    } catch(Throwable $e) {
        if($action==='generate'&&isset($root,$original)) @unlink($root.'/'.$original); if($action==='generate'&&isset($root,$generated)) @unlink($root.'/'.$generated);
        $message=$e->getMessage(); $status=500;
        foreach(['busy'=>429,'timeout'=>504,'unavailable'=>503,'config'=>503,'provider'=>502] as $prefix=>$code) if(str_starts_with($message,$prefix.'|')){$status=$code;$message=substr($message,strlen($prefix)+1);break;}
        json_out(['error'=>$message],$status);
    }
}
try {
    if($action==='list') { $q=db()->prepare('SELECT * FROM projects WHERE user_id=? ORDER BY updated_at DESC');$q->execute([$uid]);json_out(['projects'=>array_map('project_row',$q->fetchAll())]); }
    if($action==='status') { $id=(int)($_POST['id']??0);$status=$_POST['status']??'';if(!in_array($status,['Draft','Saved'],true))throw new RuntimeException('Invalid project status.');$q=db()->prepare('UPDATE projects SET status=? WHERE id=? AND user_id=?');$q->execute([$status,$id,$uid]);if(!$q->rowCount()){$c=db()->prepare('SELECT id FROM projects WHERE id=? AND user_id=?');$c->execute([$id,$uid]);if(!$c->fetch())json_out(['error'=>'Project not found.'],404);}json_out(['ok'=>true]); }
    if($action==='delete') { $id=(int)($_POST['id']??0);$q=db()->prepare('SELECT original_image,generated_image FROM projects WHERE id=? AND user_id=?');$q->execute([$id,$uid]);$p=$q->fetch();if(!$p)json_out(['error'=>'Project not found.'],404);$d=db()->prepare('DELETE FROM projects WHERE id=? AND user_id=?');$d->execute([$id,$uid]);$dir=__DIR__.'/uploads/'.$uid.'/';@unlink($dir.$p['original_image']);@unlink($dir.$p['generated_image']);json_out(['ok'=>true]); }
    json_out(['error'=>'Unknown action.'],400);
} catch(Throwable $e) { json_out(['error'=>$e instanceof PDOException?'Database connection failed. Check config.php and database.sql.':$e->getMessage()],500); }
