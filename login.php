<?php
require __DIR__ . '/bootstrap.php';
if (user()) { header('Location: '.((user()['role'] ?? '') === 'admin' ? 'admin.php' : 'index.php')); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals(csrf_token(), $_POST['csrf'] ?? '')) throw new RuntimeException('Please refresh and try again.');
        $email = strtolower(trim($_POST['email'] ?? '')); $st=db()->prepare('SELECT id,name,email,password_hash,role FROM users WHERE email=?'); $st->execute([$email]); $row=$st->fetch();
        if (!$row || !password_verify($_POST['password'] ?? '', $row['password_hash'])) throw new RuntimeException('Email or password is incorrect.');
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) { $u=db()->prepare('UPDATE users SET password_hash=? WHERE id=?'); $u->execute([password_hash($_POST['password'],PASSWORD_DEFAULT),$row['id']]); }
        session_regenerate_id(true); $_SESSION['user']=['id'=>(int)$row['id'],'name'=>$row['name'],'email'=>$row['email'],'role'=>$row['role']]; header('Location: '.($row['role']==='admin'?'admin.php':'index.php')); exit;
    } catch (PDOException $e) { $error='Database connection failed. Check config.php and import database.sql.'; } catch(Throwable $e){$error=$e->getMessage();}
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Log in — SpaceGenie</title><link rel="stylesheet" href="styles.css"></head><body class="auth-page"><main class="auth-card"><a class="brand" href="login.php"><b>✳</b> spacegenie<span>.</span></a><small class="eyebrow">WELCOME BACK</small><h1>Your home, <em>reimagined.</em></h1><p>Log in to open your SpaceGenie workspace.</p><?php if($error):?><div class="form-error"><?=h($error)?></div><?php endif?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><label>Email</label><input name="email" type="email" autocomplete="email" required><label>Password</label><input name="password" type="password" autocomplete="current-password" required><button class="primary full">Log in ↗</button></form><p class="auth-switch">New to SpaceGenie? <a href="register.php">Create an account</a></p></main></body></html>
