<?php
require __DIR__ . '/bootstrap.php';
if (user()) { header('Location: index.php'); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals(csrf_token(), $_POST['csrf'] ?? '')) throw new RuntimeException('Please refresh and try again.');
        $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $password = $_POST['password'] ?? '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) throw new RuntimeException('Enter your name (2–120 characters).');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid email address.');
        if (strlen($password) < 10) throw new RuntimeException('Use a password with at least 10 characters.');
        $st = db()->prepare('INSERT INTO users (name,email,password_hash) VALUES (?,?,?)');
        $st->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
        session_regenerate_id(true); $_SESSION['user'] = ['id'=>(int)db()->lastInsertId(),'name'=>$name,'email'=>$email];
        header('Location: index.php'); exit;
    } catch (PDOException $e) { $error = (string)$e->getCode()==='23000' ? 'An account with that email already exists.' : 'Database connection failed. Check config.php and import database.sql.'; }
      catch (Throwable $e) { $error = $e->getMessage(); }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create account — SpaceGenie</title><link rel="stylesheet" href="styles.css"></head><body class="auth-page"><main class="auth-card"><a class="brand" href="login.php"><b>✳</b> spacegenie<span>.</span></a><small class="eyebrow">YOUR HOME, REIMAGINED</small><h1>Create your <em>workspace.</em></h1><p>Save room designs and return to them anytime.</p><?php if($error):?><div class="form-error"><?=h($error)?></div><?php endif?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><label>Your name</label><input name="name" autocomplete="name" required maxlength="120"><label>Email</label><input name="email" type="email" autocomplete="email" required><label>Password</label><input name="password" type="password" minlength="10" autocomplete="new-password" required><button class="primary full">Create account ↗</button></form><p class="auth-switch">Already have an account? <a href="login.php">Log in</a></p></main></body></html>
