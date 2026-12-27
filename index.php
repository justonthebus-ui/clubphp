<?php
declare(strict_types=1);
// 網站入口：看網址決定要查詢還是異動，再呼叫對應的函式
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/app/schema.php';
require __DIR__.'/app/query.php';
require __DIR__.'/app/maintenance.php';
require __DIR__.'/app/views.php';
date_default_timezone_set('Asia/Taipei');

$area='query';$mode='members';$table='Club';$error=null;$pdo=null;$list=null;$q='';
$record=[];$editToken=null;$deleteToken=null;$affected=[];$post=null;
try {
    $area=input($_GET,'area','query');
    if (!in_array($area,['query','maintenance'],true)) {$area='query';throw new InputError('功能不存在。');}
    $mode=input($_GET,'mode','members');
    if (!isset(modes()[$mode])) {$mode='members';throw new InputError('查詢功能不存在。');}
    $table=input($_GET,'table','Club');
    if (!isset(schema()[$table])) {$table='Club';throw new InputError('資料表不存在。');}   // 白名單，不接受任意表名

    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if ($area!=='maintenance') throw new InputError('查詢區不接受異動。');
        checkCsrf();
        $action=input($_POST,'action');$back='?area=maintenance&table='.rawurlencode($table);
        if ($action==='logout') {$_SESSION=[];session_regenerate_id(true);redirect('?area=query');}
        if ($action==='login') {
            $tries=array_values(array_filter($_SESSION['tries']??[],fn($t)=>time()-$t<60));
            if (count($tries)>=5) throw new InputError('登入失敗太多次，請等一分鐘。');
            try {$user=login(input($_POST,'account'),input($_POST,'password'));}
            catch (InputError $e) {$tries[]=time();$_SESSION['tries']=$tries;throw $e;}
            session_regenerate_id(true);$_SESSION=['user'=>$user,'last_active'=>time()];
            redirect($back);
        }
        if (!canEdit(currentUser(),$table)) throw new InputError('沒有權限，請先用有權限的帳號登入。');
        $_SESSION['last_active']=time();$pdo=db('writer');
        if ($action==='insert') {
            $post=array_filter($_POST,'is_string');
            saveRecord($pdo,$table,$post,null);
            flash('新增成功。');redirect($back);
        }
        $token=input($_POST,'token');$old=tokenRow($table,$token);
        switch ($action) {
            case 'edit':$record=$old;$editToken=$token;break;
            case 'update':
                $record=$old;$editToken=$token;$post=array_filter($_POST,'is_string');
                saveRecord($pdo,$table,$post,$old);
                unset($_SESSION['row_tokens'][$token]);flash('修改成功。');redirect($back);
            case 'delete_review':
                $record=$old;$deleteToken=$token;break;
            case 'delete':
                if (input($_POST,'confirm')!=='yes') throw new InputError('請先勾選確認。');
                $record=$old;$deleteToken=$token;
                deleteRecord($pdo,$table,$old);
                unset($_SESSION['row_tokens'][$token]);flash('刪除成功。');redirect($back);
            default:throw new InputError('操作無效。');
        }
    }
} catch (Throwable $e) {$error=safeError($e);}

$user=currentUser();$allowed=canEdit($user,$table);
if ($area==='maintenance' && $allowed) {
    try {
        $_SESSION['last_active']=time();$pdo=db('writer');
        if ($deleteToken!==null) $affected=impact($pdo,$table,$record);
        $q=input($_GET,'q');$page=input($_GET,'page','1');
        $list=listing($pdo,$table,$q,ctype_digit($page)?(int)$page:1);
    } catch (Throwable $e) {$error=safeError($e);}
}
$title=$area==='maintenance'?schema()[$table]['name'].'資料維護':modes()[$mode][0];
$description=$area==='maintenance'?'資料表 '.$table:modes()[$mode][1];
?>
<!doctype html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h($title)?>｜校園社團管理系統</title>
<link rel="stylesheet" href="assets/style.css"><script src="assets/app.js" defer></script>
</head>
<body>
<div class="shell">
<?php sidebar($area,$mode,$table,$user); ?>
<main>
<header class="topbar">
  <div class="breadcrumbs"><span><?= $area==='maintenance'?'資料異動':'資料查詢' ?></span></div>
  <div class="top-actions">
    <a class="top-tab <?= $area==='query'?'on':'' ?>" href="?area=query">查詢</a>
    <a class="top-tab <?= $area==='maintenance'?'on':'' ?>" href="?area=maintenance">異動</a>
    <?php if ($user): ?><span class="readonly"><?=h($user['name'].'（'.$user['role'].'）')?></span><form method="post" action="?area=maintenance"><?php csrfField(); ?><button class="btn secondary small" name="action" value="logout">登出</button></form><?php endif; ?>
  </div>
</header>
<div class="content">
  <div class="heading"><div><h1><?=h($title)?></h1><p><?=h($description)?></p></div></div>
  <?php notice(takeFlash(),'success');notice($error,'error');
  try {
      if ($area==='query') renderQuery(db('reader'),$mode,$_GET);
      elseif ($user===null) loginForm($table);
      elseif (!$allowed) notice('只有 admin 可以維護帳號資料。','error');
      elseif ($pdo!==null && $list!==null) {
          if ($deleteToken!==null) deletePanel($table,$record,$deleteToken,$affected);
          else recordForm($pdo,$table,$record,$editToken,$post);
          maintenanceTable($pdo,$table,$list,$q);
      }
  } catch (Throwable $e) {notice(safeError($e),'error');}
  ?>
</div>
</main>
</div>
</body>
</html>
