<?php
declare(strict_types=1);
// ============================================================
// maintenance.php：新增、修改、刪除，以及 EER 的 I/D/U 規則
// ============================================================

// ---------- 一、檢查輸入 ----------
function validateField(string $raw,array $field): ?string {
    $v=trim($raw);$label=$field['label'];
    if ($v==='') {
        if ($field['nullable']) return null;
        throw new InputError($label.' 不可空白。');
    }
    if (preg_match('/[\x00-\x1F\x7F]/u',$v)!==0) throw new InputError($label.' 含不合法的字元。');
    switch ($field['type']) {
        case 'text':
            if (ulen($v)>$field['max']) throw new InputError($label.' 最多 '.$field['max'].' 個字。');
            if (isset($field['pattern']) && !preg_match($field['pattern'],$v)) throw new InputError($label.' 格式不正確。');
            return $v;
        case 'enum':
            if (!isset($field['options'][$v])) throw new InputError($label.' 選項無效。');
            return $v;
        case 'number':
            if (!preg_match('/^[0-9]{1,10}$/D',$v) || (int)$v<$field['min'] || (int)$v>$field['max'])
                throw new InputError($label.' 必須是 '.$field['min'].' 到 '.$field['max'].' 的整數。');
            return (string)(int)$v;
        case 'date':
            $d=DateTime::createFromFormat('!Y-m-d',$v);
            if (!$d || $d->format('Y-m-d')!==$v) throw new InputError($label.' 不是有效的日期。');
            return $v;
        case 'datetime':
            $v=str_replace('T',' ',$v);if (strlen($v)===16) $v.=':00';
            $d=DateTime::createFromFormat('!Y-m-d H:i:s',$v);
            if (!$d || $d->format('Y-m-d H:i:s')!==$v) throw new InputError($label.' 不是有效的時間。');
            return $v;
    }
    throw new LogicException('Unknown field type');
}

function validateRecord(PDO $pdo,string $table,array $post,?array $old): array {
    $refs=array_column(referencesFor($table),null,'col');
    $out=[];
    foreach (schema()[$table]['f'] as $key=>$field) {
        $raw=input($post,'f_'.$key);
        if ($field['type']==='computed') continue;             // 餘額是算出來的，不讓人輸入
        if ($field['type']==='password') {                     // 密碼只存雜湊值；修改時留空代表不變
            if ($raw==='' && $old!==null) {$out[$key]=$old[$key];continue;}
            if (strlen($raw)<8 || strlen($raw)>72) throw new InputError('密碼長度必須是 8 到 72 個位元組。');
            $out[$key]=password_hash($raw,PASSWORD_DEFAULT);continue;
        }
        if (isset($refs[$key])) allowedValue($raw,options($pdo,$refs[$key]['parent']),$field['label'],$refs[$key]['optional']);
        $out[$key]=validateField($raw,$field);
    }
    return $out;
}

// ---------- 二、資料庫自己管不到的規則 ----------
function checkBusinessRules(PDO $pdo,string $table,array $new,?array $old): void {
    $n=fn(string $sql,array $p)=>countRows($pdo,$sql,$p);
    switch ($table) {
        case 'Membership':
            if ($new['mentor_id']!==null) {
                if ($old!==null && $new['mentor_id']===$old['membership_id']) throw new InputError('不能把自己設成自己的學長姊。');
                if (!$n('SELECT COUNT(*) FROM Membership WHERE membership_id=? AND club_id=?',[$new['mentor_id'],$new['club_id']]))
                    throw new InputError('學長姊必須和學弟妹在同一個社團。');
                if ($old!==null) {                               // 往上找，避免 A 帶 B、B 又帶 A
                    $next=$new['mentor_id'];$seen=[];
                    while ($next!==null && !isset($seen[$next])) {
                        if ($next===$old['membership_id']) throw new InputError('學長姊關係形成循環，已拒絕。');
                        $seen[$next]=true;
                        $next=rows($pdo,'SELECT mentor_id FROM Membership WHERE membership_id=?',[$next])[0]['mentor_id']??null;
                    }
                }
            }
            if ($old!==null && $new['club_id']!==$old['club_id']) {
                if ($n('SELECT COUNT(*) FROM Membership WHERE mentor_id=?',[$old['membership_id']])) throw new InputError('這位社員還有學弟妹，不能換社團。');
                keepLastOne($pdo,$table,$old);
            }
            break;
        case 'Officer':
            if ($old!==null && $new['club_id']!==$old['club_id']) keepLastOne($pdo,$table,$old);
            break;
        case 'Activity':
            if ($new['deadline']>$new['event_date']) throw new InputError('報名截止日不能晚於活動日期。');
            if ($old!==null) {
                if ($new['activity_type']!==$old['activity_type']) throw new InputError('活動類型決定了子型表，建立後不能更改。');
                if ($n("SELECT COUNT(*) FROM Registration WHERE activity_id=? AND status='已報名'",[$old['activity_id']])>(int)$new['capacity'])
                    throw new InputError('名額不能少於目前已報名的人數。');
                if ($new['club_id']!==$old['club_id'] && $n('SELECT COUNT(*) FROM ActivityFinance WHERE activity_id=?',[$old['activity_id']]))
                    throw new InputError('這場活動已有掛帳，不能換社團。');
            }
            break;
        case 'ClassSession': case 'Contest': case 'Trip': case 'Showcase':
            if ($old!==null && $new['activity_id']!==$old['activity_id']) throw new InputError('子型資料不能改到別的活動。');
            break;
        case 'Registration':
            if ($new['status']==='已報名') {
                $cap=(int)rows($pdo,'SELECT capacity FROM Activity WHERE activity_id=? FOR UPDATE',[$new['activity_id']])[0]['capacity'];
                $used=$n("SELECT COUNT(*) FROM Registration WHERE activity_id=? AND status='已報名' AND NOT (student_id<=>? AND activity_id<=>?)",
                    [$new['activity_id'],$old['student_id']??null,$old['activity_id']??null]);
                if ($used>=$cap) throw new InputError('活動名額已滿（'.$cap.' 人），請改選「候補」。');
            }
            break;
        case 'FinanceRecord':
            if ($old!==null && $new['club_id']!==$old['club_id'] && $n('SELECT COUNT(*) FROM ActivityFinance WHERE record_id=?',[$old['record_id']]))
                throw new InputError('這筆收支已掛在活動上，不能換社團。');
            break;
        case 'ActivityFinance':                                  // BCNF 拆表後，兩邊的社團要一致
            if (!$n('SELECT COUNT(*) FROM FinanceRecord f JOIN Activity a ON a.club_id=f.club_id WHERE f.record_id=? AND a.activity_id=?',[$new['record_id'],$new['activity_id']]))
                throw new InputError('收支紀錄和活動必須屬於同一個社團。');
            break;
    }
}
// EER 的 (1,N)：社團至少要留 1 位社員、1 位幹部
function keepLastOne(PDO $pdo,string $table,array $row): void {
    if (countRows($pdo,'SELECT COUNT(*) FROM '.ident($table).' WHERE club_id=?',[$row['club_id']])<=1)
        throw new InputError('這是社團的最後一位'.($table==='Officer'?'幹部':'社員').'。EER 規定社團至少要有 1 位（1,N），所以不能移除。');
}
// 餘額 = 收入 − 支出，收支有變動就重新計算
function refreshBalance(PDO $pdo): void {
    $pdo->exec("UPDATE Club c SET balance=(SELECT COALESCE(SUM(IF(f.type='收入',f.amount,-f.amount)),0) FROM FinanceRecord f WHERE f.club_id=c.club_id)");
}

// ---------- 三、寫入 ----------
function conditions(array $keys,array $record): array {
    $where=[];$params=[];
    foreach ($keys as $key) {$where[]=ident($key).' <=> ?';$params[]=$record[$key]??null;}
    return [implode(' AND ',$where),$params];
}
function insertRow(PDO $pdo,string $table,array $row): void {
    $cols=array_keys($row);
    $pdo->prepare('INSERT INTO '.ident($table).' ('.implode(',',array_map('ident',$cols)).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')')
        ->execute(array_values($row));
}
function updateRow(PDO $pdo,string $table,array $new,array $old): void {
    [$where,$params]=conditions(schema()[$table]['pk'],$old);
    $set=implode(',',array_map(fn($c)=>ident($c).'=?',array_keys($new)));
    $pdo->prepare('UPDATE '.ident($table).' SET '.$set.' WHERE '.$where)->execute(array_merge(array_values($new),$params));
}
// 鎖住原本那筆資料，並確認它沒有被別人改過
function lockOriginal(PDO $pdo,string $table,array $old): array {
    [$where,$params]=conditions(schema()[$table]['pk'],$old);
    $found=rows($pdo,'SELECT * FROM '.ident($table).' WHERE '.$where.' FOR UPDATE',$params);
    if (count($found)!==1) throw new InputError('原始資料已不存在，請重新整理。');
    foreach (schema()[$table]['f'] as $key=>$field)
        if ($field['type']!=='computed' && $found[0][$key]!==$old[$key]) throw new InputError('資料已被其他人修改，請重新整理後再試。');
    return $found[0];
}
// Transaction：全部成功才 commit，任何一步失敗就 rollback
function transaction(PDO $pdo,callable $action): void {
    // 讓網站的異動排隊執行，避免兩個人同時移除最後兩位社員
    if (countRows($pdo,"SELECT GET_LOCK('db2026f_club_web',5)")!==1) throw new InputError('其他異動正在執行，請稍後再試。');
    try {
        $pdo->beginTransaction();
        $action();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('db2026f_club_web')")->fetchColumn();
    }
}
function saveRecord(PDO $pdo,string $table,array $post,?array $old): void {
    if ($old===null && in_array($table,subtypes(),true)) throw new InputError('子型資料請從「活動」頁一起新增。');
    transaction($pdo,function() use ($pdo,$table,$post,$old) {
        if ($old!==null) lockOriginal($pdo,$table,$old);
        $new=validateRecord($pdo,$table,$post,$old);
        checkBusinessRules($pdo,$table,$new,$old);
        if ($old!==null) updateRow($pdo,$table,$new,$old);
        else {
            insertRow($pdo,$table,$new);
            if ($table==='Club') createFirstMember($pdo,$post,$new);
            if ($table==='Activity') createSubtype($pdo,$post,$new);
        }
        if ($table==='FinanceRecord') refreshBalance($pdo);
    });
}
// 新增社團：同時建立第一位社員和社長，滿足 (1,N)
function createFirstMember(PDO $pdo,array $post,array $club): void {
    $m=schema()['Membership']['f'];$o=schema()['Officer']['f'];
    $student=allowedValue(input($post,'x_student_id'),options($pdo,'Student'),'社長');
    insertRow($pdo,'Membership',[
        'membership_id'=>validateField(input($post,'x_membership_id'),$m['membership_id']),
        'student_id'=>$student,'club_id'=>$club['club_id'],'mentor_id'=>null,
        'join_date'=>validateField(input($post,'x_join_date'),$m['join_date']),'status'=>'在社']);
    insertRow($pdo,'Officer',[
        'club_id'=>$club['club_id'],'semester'=>validateField(input($post,'x_semester'),$o['semester']),
        'position'=>'社長','student_id'=>$student]);
}
// 新增活動：依 activity_type 同時建立一筆子型資料
function createSubtype(PDO $pdo,array $post,array $activity): void {
    $child=subtypes()[$activity['activity_type']];
    $row=['activity_id'=>$activity['activity_id']];
    foreach (schema()[$child]['f'] as $key=>$field)
        if ($key!=='activity_id') $row[$key]=validateField(input($post,'s_'.$child.'_'.$key),$field);
    insertRow($pdo,$child,$row);
}

// ---------- 四、刪除：依照 EER 的 Delete 規則 ----------
// 社團只剩 1 位社員、沒有活動、收支和社費時，可以「解散」
function canDissolve(PDO $pdo,string $clubId): bool {
    return countRows($pdo,'SELECT COUNT(*) FROM Membership WHERE club_id=?',[$clubId])===1
        && countRows($pdo,'SELECT COUNT(*) FROM MemberFee f JOIN Membership m ON m.membership_id=f.membership_id WHERE m.club_id=?',[$clubId])===0;
}
// 先算出刪除會影響誰：RESTRICT 擋住、CASCADE 一起刪、SET NULL 清空
function impact(PDO $pdo,string $table,array $row): array {
    $out=['RESTRICT'=>[],'CASCADE'=>[],'SET NULL'=>[]];
    foreach (schema() as $child=>$meta) foreach (referencesFor($child) as $ref) {
        if ($ref['parent']!==$table) continue;
        $count=countRows($pdo,'SELECT COUNT(*) FROM '.ident($child).' WHERE '.ident($ref['col']).'=?',[$row[$ref['parentCol']]]);
        if ($count===0) continue;
        $rule=$ref['delete'];
        if ($table==='Club' && $child==='Membership' && canDissolve($pdo,$row['club_id'])) $rule='CASCADE';
        $out[$rule][]=$meta['name'].'（'.$child.'）'.$count.' 筆';
    }
    return $out;
}
function deleteRecord(PDO $pdo,string $table,array $old): void {
    if (in_array($table,subtypes(),true)) throw new InputError('子型不能單獨刪除（每場活動一定要有子型），請刪除「活動」。');
    if ($table==='UserAccount' && $old['account_id']===(currentUser()['account_id']??null)) throw new InputError('不能刪除目前登入的帳號。');
    transaction($pdo,function() use ($pdo,$table,$old) {
        lockOriginal($pdo,$table,$old);
        $blocked=impact($pdo,$table,$old)['RESTRICT'];
        if ($blocked) throw new InputError('不能刪除（Restrict），還有：'.implode('、',$blocked).'。');
        if ($table==='Membership' || $table==='Officer') keepLastOne($pdo,$table,$old);
        if ($table==='Club') $pdo->prepare('DELETE FROM Membership WHERE club_id=?')->execute([$old['club_id']]);
        [$where,$params]=conditions(schema()[$table]['pk'],$old);
        $pdo->prepare('DELETE FROM '.ident($table).' WHERE '.$where)->execute($params);   // CASCADE / SET NULL 由資料庫執行
        if ($table==='FinanceRecord') refreshBalance($pdo);
    });
}

// ---------- 五、資料清單（搜尋＋分頁） ----------
function listing(PDO $pdo,string $table,string $search,int $page): array {
    $meta=schema()[$table];$where='';$params=[];
    $fields=array_keys(array_filter($meta['f'],fn($f)=>$f['type']!=='password'));
    if ($search!=='') {
        if (ulen($search)>100) throw new InputError('搜尋字串最多 100 字。');
        $pattern='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        $where=' WHERE ('.implode(' OR ',array_map(fn($c)=>'CAST('.ident($c)." AS CHAR) LIKE ? ESCAPE '!'",$fields)).')';
        $params=array_fill(0,count($fields),$pattern);
    }
    $count=countRows($pdo,'SELECT COUNT(*) FROM '.ident($table).$where,$params);
    $pages=max(1,(int)ceil($count/25));$page=min(max(1,$page),$pages);
    $sql='SELECT * FROM '.ident($table).$where.' ORDER BY '.implode(',',array_map('ident',$meta['pk'])).' LIMIT 25 OFFSET '.(($page-1)*25);
    return ['rows'=>rows($pdo,$sql,$params),'count'=>$count,'page'=>$page,'pages'=>$pages];
}
