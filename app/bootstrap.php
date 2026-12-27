<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
    http_response_code(403);
    exit('This educational application is restricted to localhost.');
}
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('club_local');
    session_set_cookie_params([
        'lifetime'=>0, 'path'=>'/', 'httponly'=>true, 'samesite'=>'Strict',
        'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
    ]);
    session_start();
}
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; object-src 'none'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
header('Referrer-Policy: no-referrer');

class InputError extends RuntimeException {}
function h(mixed $v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function shown(mixed $v): string { return $v === null ? 'NULL' : (string)$v; }
function input(array $source, string $key, string $default=''): string {
    if (!array_key_exists($key, $source)) return $default;
    if (!is_string($source[$key])) throw new InputError('輸入格式不正確。');
    return $source[$key];
}
function ulen(string $value): int {
    if (!preg_match('//u', $value)) throw new InputError('文字編碼不正確。');
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value);
}
function ident(string $value): string {
    // SQL identifiers are constructed ONLY from hardcoded metadata.
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $value)) throw new LogicException('Invalid identifier');
    return '`'.$value.'`';
}
function cfg(): array {
    static $config = null;
    if ($config === null) {
        $file=__DIR__.'/config.local.php';
        if (!is_file($file)) throw new InputError('尚未設定資料庫。請複製 app/config.example.php 為 app/config.local.php，填入 MySQL 連線資料。');
        $config=require $file;
        if (!is_array($config)) throw new InputError('設定檔格式錯誤。');
    }
    return $config;
}
function db(string $role='reader'): PDO {
    static $connections=[];
    if (!in_array($role, ['reader','writer'], true)) throw new LogicException('Invalid role');
    if (!isset($connections[$role])) {
        if (!extension_loaded('pdo_mysql')) throw new InputError('PHP 尚未啟用 pdo_mysql 擴充套件。');
        $c=cfg(); $account=$c[$role];
        try {
            $connections[$role]=new PDO(
                'mysql:host='.$c['host'].';port='.(int)$c['port'].';dbname='.$c['database'].';charset=utf8mb4',
                $account['user'],$account['password'],
                [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                 PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_STRINGIFY_FETCHES=>true]
            );
            // Strict SQL mode on this connection; don't silently truncate invalid values.
            $connections[$role]->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        } catch (PDOException $e) {
            error_log('Club DB connection failed: '.$role.' / '.$e->getCode());
            throw new InputError('MySQL 連線或設定失敗。請確認服務、帳號、密碼、資料庫及權限。');
        }
    }
    return $connections[$role];
}
function rows(PDO $pdo, string $sql, array $params=[]): array {
    $statement=$pdo->prepare($sql); $statement->execute(array_values($params)); return $statement->fetchAll();
}
function countRows(PDO $pdo, string $sql, array $params=[]): int {
    $statement=$pdo->prepare($sql); $statement->execute(array_values($params)); return (int)$statement->fetchColumn();
}
function csrf(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrfField(): void { echo '<input type="hidden" name="csrf" value="'.h(csrf()).'">'; }
function checkCsrf(): void {
    if (!hash_equals(csrf(),input($_POST,'csrf'))) throw new InputError('表單驗證失敗，請重新整理後再操作。');
}
// 目前登入的帳號；30 分鐘沒有操作就自動登出
function currentUser(): ?array {
    if (empty($_SESSION['user']) || (time()-(int)($_SESSION['last_active']??0))>1800) {
        unset($_SESSION['user'],$_SESSION['last_active'],$_SESSION['row_tokens']);
        return null;
    }
    return $_SESSION['user'];
}
// 帳號表只有 admin 能維護，其他表 admin 和 officer 都可以
function canEdit(?array $user,string $table): bool {
    if ($user===null) return false;
    return $table==='UserAccount' ? $user['role']==='admin' : in_array($user['role'],['admin','officer'],true);
}
// 用 UserAccount 表登入：比對的是雜湊值，資料庫裡沒有明碼
function login(string $account,string $password): array {
    $found=rows(db('writer'),'SELECT u.account_id,u.password_hash,u.role,s.name FROM UserAccount u JOIN Student s ON s.student_id=u.student_id WHERE u.account_id=?',[$account]);
    if (!$found || strlen($password)>72 || !password_verify($password,$found[0]['password_hash'])) throw new InputError('帳號或密碼錯誤。');
    if ($found[0]['role']==='member') throw new InputError('這個帳號是一般社員，只能使用查詢功能。');
    unset($found[0]['password_hash']);
    return $found[0];
}
function flash(string $text): void { $_SESSION['flash']=$text; }
function takeFlash(): ?string { $v=$_SESSION['flash']??null; unset($_SESSION['flash']); return $v; }
function redirect(string $url): never { header('Location: '.$url, true, 303); exit; }
function safeError(Throwable $e): string {
    if ($e instanceof InputError) return $e->getMessage();
    if ($e instanceof PDOException) {
        $n=(int)($e->errorInfo[1]??0);
        if ($n===1062) return '資料重複：主鍵或候選鍵（CK）已經存在，請檢查輸入。（錯誤 1062）';
        if ($n===1451) return '外來鍵限制（Restrict）：還有其他資料在使用這筆紀錄，所以不能刪除或修改。（錯誤 1451）';
        if ($n===1452) return '外來鍵限制：選取的關聯資料不存在。（錯誤 1452）';
        if (in_array($n,[1264,1406,3819,4025,1048],true)) return '資料超出欄位限制或 CHECK 條件，請檢查輸入。';
        if (in_array($n,[1205,1213],true)) return '資料正在被其他操作使用，請稍後再試。';
        error_log('Club SQL error: '.$e->getCode().' / '.$n);
    } else error_log('Club application error: '.get_class($e));
    return '操作失敗，請確認資料庫結構、權限與連線狀態。';
}
function tokenFor(string $table,array $row): string {
    $token=bin2hex(random_bytes(24));
    $_SESSION['row_tokens']??=[];
    foreach ($_SESSION['row_tokens'] as $k=>$v) {
        if (time()-$v['at']>1800) unset($_SESSION['row_tokens'][$k]);
    }
    $_SESSION['row_tokens'][$token]=['table'=>$table,'row'=>$row,'at'=>time()];
    if (count($_SESSION['row_tokens'])>400) array_shift($_SESSION['row_tokens']);
    return $token;
}
function tokenRow(string $table,string $token): array {
    $entry=$_SESSION['row_tokens'][$token]??null;
    if (!$entry || $entry['table']!==$table || time()-$entry['at']>1800) throw new InputError('資料操作已逾時，請重新選擇該筆資料。');
    return $entry['row'];
}
