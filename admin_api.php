<?php
require __DIR__ . '/bootstrap.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error'=>'POST required.'],405);
verify_csrf();
$pdo = db();
$action = $_POST['action'] ?? '';
try {
    if ($action === 'delete_user') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id) json_out(['error'=>'Invalid user.'],400);
        if ((int)$id === (int)user()['id']) json_out(['error'=>'You cannot delete your own account while signed in.'],400);
        $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
        $check = $pdo->prepare('SELECT role FROM users WHERE id=?'); $check->execute([$id]); $targetRole=$check->fetchColumn();
        if ($targetRole === false) json_out(['error'=>'User not found.'],404);
        if ($targetRole === 'admin' && $adminCount <= 1) json_out(['error'=>'The last administrator cannot be deleted.'],409);
        $files = $pdo->prepare('SELECT original_image,generated_image FROM projects WHERE user_id=?'); $files->execute([$id]); $owned=$files->fetchAll();
        $pdo->beginTransaction();
        $del=$pdo->prepare('DELETE FROM users WHERE id=?'); $del->execute([$id]);
        $pdo->commit();
        $dir=__DIR__.'/uploads/'.(int)$id.'/';
        foreach($owned as $project){foreach(['original_image','generated_image'] as $key){$name=basename((string)$project[$key]);if($name!==''&&is_file($dir.$name))@unlink($dir.$name);}}
        if(is_dir($dir))@rmdir($dir);
        json_out(['ok'=>true]);
    }
    if ($action === 'delete_project') {
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$id)json_out(['error'=>'Invalid project.'],400);
        $q=$pdo->prepare('SELECT user_id,original_image,generated_image FROM projects WHERE id=?');$q->execute([$id]);$project=$q->fetch();
        if(!$project)json_out(['error'=>'Project not found.'],404);
        $del=$pdo->prepare('DELETE FROM projects WHERE id=?');$del->execute([$id]);
        $dir=__DIR__.'/uploads/'.(int)$project['user_id'].'/';
        foreach(['original_image','generated_image'] as $key){$name=basename((string)$project[$key]);if($name!==''&&is_file($dir.$name))@unlink($dir.$name);}
        json_out(['ok'=>true]);
    }
    if ($action === 'role') {
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$role=$_POST['role']??'';
        if(!$id||!in_array($role,['user','admin'],true))json_out(['error'=>'Invalid role update.'],400);
        if((int)$id===(int)user()['id']&&$role!=='admin')json_out(['error'=>'You cannot remove your own administrator access.'],400);
        $check=$pdo->prepare('SELECT role FROM users WHERE id=?');$check->execute([$id]);$old=$check->fetchColumn();
        if($old===false)json_out(['error'=>'User not found.'],404);
        if($old==='admin'&&$role==='user'&&(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn()<=1)json_out(['error'=>'The last administrator cannot be demoted.'],409);
        $st=$pdo->prepare('UPDATE users SET role=? WHERE id=?');$st->execute([$role,$id]);json_out(['ok'=>true]);
    }
    if ($action !== 'load') json_out(['error'=>'Unknown action.'],400);
    $counts=[
        'users'=>(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'projects'=>(int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn(),
        'saved'=>(int)$pdo->query("SELECT COUNT(*) FROM projects WHERE status='Saved'")->fetchColumn(),
        'drafts'=>(int)$pdo->query("SELECT COUNT(*) FROM projects WHERE status='Draft'")->fetchColumn(),
    ];
    $users=$pdo->query('SELECT u.id,u.name,u.email,u.role,u.created_at,COUNT(p.id) project_count FROM users u LEFT JOIN projects p ON p.user_id=u.id GROUP BY u.id ORDER BY u.created_at DESC')->fetchAll();
    foreach($users as &$u){$u['id']=(int)$u['id'];$u['project_count']=(int)$u['project_count'];}unset($u);
    $projects=$pdo->query('SELECT p.id,p.title,p.room_type,p.design_style,p.budget,p.status,p.created_at,p.updated_at,u.name owner_name,u.email owner_email FROM projects p JOIN users u ON u.id=p.user_id ORDER BY p.updated_at DESC')->fetchAll();
    foreach($projects as &$p){$p['id']=(int)$p['id'];$p['budget']=(float)$p['budget'];}unset($p);
    $recentUsers=$pdo->query('SELECT id,name,email,role,created_at FROM users ORDER BY created_at DESC LIMIT 8')->fetchAll();
    $recentProjects=$pdo->query('SELECT p.id,p.title,p.room_type,p.design_style,p.budget,p.status,p.created_at,u.name owner_name FROM projects p JOIN users u ON u.id=p.user_id ORDER BY p.created_at DESC LIMIT 8')->fetchAll();
    json_out(['counts'=>$counts,'users'=>$users,'projects'=>$projects,'recent_users'=>$recentUsers,'recent_projects'=>$recentProjects]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_out(['error'=>'The admin request could not be completed.'],500);
}
