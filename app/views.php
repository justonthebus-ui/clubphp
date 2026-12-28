<?php
declare(strict_types=1);
// ============================================================
// views.php：把資料變成 HTML 畫面
// ============================================================
function notice(?string $text,string $kind='info'): void {
    if ($text!==null && $text!=='') echo '<div class="notice '.h($kind).'" role="status">'.h($text).'</div>';
}
function sidebar(string $area,string $mode,string $table,?array $user): void {
    echo '<aside class="sidebar"><a class="brand" href="?area=query"><span class="brand-icon" aria-hidden="true">社</span><span><strong>ClubHub</strong><small>校園社團管理系統</small></span></a>';
    echo '<nav aria-label="網站功能"><div class="nav-heading">資料查詢</div>';
    foreach (modes() as $key=>$m) {
        $on=$area==='query'&&$key===$mode;
        echo '<a class="nav-item'.($on?' active':'').'" href="?area=query&amp;mode='.h($key).'"'.($on?' aria-current="page"':'').'><span>'.h($m[0]).'</span><span aria-hidden="true">›</span></a>';
    }
    echo '<div class="nav-heading maintenance-nav">資料異動</div>';
    $group='';
    foreach (schema() as $key=>$m) {
        if ($user!==null && !canEdit($user,$key)) continue;
        if ($m['group']!==$group) {$group=$m['group'];echo '<div class="nav-group">'.h($group).'</div>';}
        $on=$area==='maintenance'&&$key===$table;
        echo '<a class="nav-item table-nav'.($on?' active':'').'" href="?area=maintenance&amp;table='.h($key).'"'.($on?' aria-current="page"':'').'><span>'.h($m['name']).'</span><code>'.h($key).'</code></a>';
    }
    echo '</nav></aside>';
}

// ---------- 共用小元件 ----------
function selectHtml(string $name,string $label,array $options,string $selected='',bool $required=true,string $empty='請選擇'): void {
    echo '<label class="field"><span>'.h($label).($required?' <em>*</em>':'').'</span><select name="'.h($name).'" id="'.h($name).'"'.($required?' required':'').'><option value="">'.h($empty).'</option>';
    foreach ($options as [$value,$text]) echo '<option value="'.h($value).'"'.((string)$value===$selected?' selected':'').'>'.h($text).'</option>';
    echo '</select></label>';
}
function fieldHtml(string $name,array $field,string $value,bool $editing=false,bool $required=true): void {
    $need=$required&&!$field['nullable'];
    if ($field['type']==='enum') {
        selectHtml($name,$field['label'],array_map(fn($v)=>[$v,$v],array_keys($field['options'])),$value,$need,$field['nullable']?'未設定（NULL）':'請選擇');
        return;
    }
    $hint=$field['hint']??($field['nullable']?'可留空（NULL）':'');
    $attr=match($field['type']) {
        'number'=>'type="number" step="1" min="'.h($field['min']).'" max="'.h($field['max']).'"',
        'date'=>'type="date"',
        'datetime'=>'type="datetime-local" step="1"',
        'password'=>'type="password" minlength="8" maxlength="72" autocomplete="new-password"',
        default=>'type="text" maxlength="'.h($field['max']).'"',
    };
    if ($field['type']==='datetime') $value=str_replace(' ','T',$value);
    if ($field['type']==='password') {$value='';if ($editing) {$need=false;$hint='留空表示不更改密碼';} else $hint='至少 8 個字元，只會儲存雜湊值';}
    echo '<label class="field"><span>'.h($field['label']).($need||($editing===false&&!$field['nullable'])?' <em>*</em>':'').'</span><input '.$attr.' name="'.h($name).'" value="'.h($value).'"'.($need?' required':'').'><small>'.h($hint).'</small></label>';
}
function statsCards(array $items): void {
    echo '<section class="stats" aria-label="統計">';
    foreach ($items as [$label,$value,$unit]) echo '<div class="stat"><span>'.h($label).'</span><strong>'.h($value).' <small>'.h($unit).'</small></strong></div>';
    echo '</section>';
}
function chartBars(array $values,string $title,string $unit): void {
    if (!$values) return;
    $max=max(1,max($values));
    echo '<section class="panel"><div class="panel-header"><h2>'.h($title).'</h2><span class="muted">單位：'.h($unit).'</span></div><div class="bars">';
    foreach ($values as $label=>$v) echo '<div class="bar-row"><span>'.h($label).'</span><div class="bar-track" aria-hidden="true"><div class="bar-fill" style="width:'.number_format($v/$max*100,2,'.','').'%"></div></div><b>'.h(number_format((float)$v)).'</b></div>';
    echo '</div></section>';
}
// 查詢結果表格，下方可以展開看實際執行的 SQL
function resultTable(string $title,array $result,string $emptyText): void {
    $data=$result['rows'];
    echo '<section class="panel"><div class="panel-header"><h2>'.h($title).' <span class="pill">'.count($data).' 筆</span></h2>';
    if ($data) echo '<div class="result-actions"><button class="btn secondary export-query" type="button" data-name="'.h($title).'">匯出 CSV</button><button class="btn secondary print" type="button">列印</button></div>';
    echo '</div>';
    if (!$data) echo '<div class="empty">'.h($emptyText).'</div>';
    else {
        echo '<div class="table-scroll"><table><thead><tr>';
        foreach (array_keys($data[0]) as $head) echo '<th scope="col">'.h($head).'</th>';
        echo '</tr></thead><tbody>';
        foreach ($data as $r) {
            echo '<tr>';
            foreach ($r as $head=>$v) echo '<td'.(in_array($head,['金額','已報名','名額','場次','報名人次'],true)?' class="number"':'').'>'.($v===null?'<span class="null">—</span>':h($head==='金額'?number_format((float)$v):$v)).'</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
    sqlDetails($result);
    echo '</section>';
}
function sqlDetails(array $result): void {
    echo '<details class="sql"><summary>查看這個查詢的 SQL</summary><pre>'.h($result['sql']).';</pre><p>? 代入的值：'.h(implode('、',array_map(fn($p)=>$p===''?"''（全部）":"'".$p."'",$result['params']))).'</p></details>';
}
function monthCalendar(string $month,array $data): void {
    $first=new DateTimeImmutable($month.'-01');$days=(int)$first->format('t');$lead=(int)$first->format('N')-1;
    $events=[];foreach ($data as $r) $events[$r['日期']][]=$r;
    echo '<section class="panel"><div class="panel-header"><h2>'.h($first->format('Y 年 n 月')).'</h2></div><div class="month-scroll"><div class="month">';
    foreach (['一','二','三','四','五','六','日'] as $d) echo '<div class="month-head">'.$d.'</div>';
    for ($i=0;$i<$lead;$i++) echo '<div class="month-day blank"></div>';
    for ($d=1;$d<=$days;$d++) {
        $key=sprintf('%s-%02d',$month,$d);
        echo '<div class="month-day"><span>'.$d.'</span>';
        foreach ($events[$key]??[] as $e) echo '<div class="month-event"><b>'.h($e['活動']).'</b><small>'.h($e['社團']).' · '.h($e['已報名']).'/'.h($e['名額']).' 人</small></div>';
        echo '</div>';
    }
    for ($i=($lead+$days)%7;$i>0&&$i<7;$i++) echo '<div class="month-day blank"></div>';
    echo '</div></div></section>';
}

// ---------- 首頁總覽 ----------
function renderHome(PDO $pdo): void {
    $today=date('Y-m-d');
    $semester=(string)(options($pdo,'semester')[0][0]??'');          // 最新的學期
    $total=runQuery($pdo,'home_totals',[$today])['rows'][0];
    $upcoming=runQuery($pdo,'home_upcoming',[$today]);
    $clubs=runQuery($pdo,'home_clubs',[$semester]);
    $unpaid=array_sum(array_map('intval',array_column($clubs['rows'],'未繳')));

    echo '<section class="stats home-stats" aria-label="統計">';
    foreach ([['社團',$total['社團數'],'個'],['在社學生',$total['在社學生'],'人'],['近期活動',$total['近期活動'],'場'],
              [trim($semester.' 未繳社費'),$semester===''?'—':$unpaid,$semester===''?'':'人次']] as $i=>[$label,$value,$unit])
        echo '<div class="stat'.($i===3&&$semester!==''&&$unpaid>0?' alert':'').'"><span>'.h($label).'</span><strong>'.h($value).' <small>'.h($unit).'</small></strong></div>';
    echo '</section>';

    echo '<section class="panel"><div class="panel-header"><h2>近期活動</h2><a class="btn secondary" href="?area=query&amp;mode=calendar">看行事曆</a></div>';
    if (!$upcoming['rows']) echo '<div class="empty">目前沒有即將舉辦的活動。</div>';
    else {
        echo '<ul class="upcoming">';
        foreach ($upcoming['rows'] as $r) {
            $day=new DateTimeImmutable($r['日期']);$used=(int)$r['已報名'];$cap=(int)$r['名額'];
            [$state,$class]=$r['報名截止']<$today?['已截止','closed']:($used>=$cap?['額滿','full']:['報名中','open']);
            echo '<li><div class="date-box"><small>'.h($day->format('n')).' 月</small><b>'.h($day->format('j')).'</b><small>週'.['日','一','二','三','四','五','六'][(int)$day->format('w')].'</small></div>';
            echo '<div class="up-main"><strong>'.h($r['活動']).'</strong><span class="tag '.$class.'">'.$state.'</span><p>'.h($r['社團'].' · '.$r['類型'].' · '.$r['地點']).'</p></div>';
            echo '<div class="up-count"><span>'.$used.' / '.$cap.' 人</span><div class="bar-track" aria-hidden="true"><div class="bar-fill" style="width:'.min(100,round($used/max(1,$cap)*100)).'%"></div></div><small>'.h($r['報名截止']).' 截止</small></div></li>';
        }
        echo '</ul>';
    }
    sqlDetails($upcoming);
    echo '</section>';

    echo '<section class="panel"><div class="panel-header"><h2>各社團現況</h2></div>';
    if (!$clubs['rows']) echo '<div class="empty">目前沒有社團。</div>';
    else {
        echo '<div class="club-grid">';
        foreach ($clubs['rows'] as $c) {
            $id=rawurlencode($c['編號']);
            echo '<article class="club-card"><h3>'.h($c['社團']).' <span class="pill">'.h($c['類別']).'</span></h3><dl>';
            echo '<div><dt>在社社員</dt><dd>'.h($c['社員']).' 人</dd></div><div><dt>餘額</dt><dd>'.h(number_format((float)$c['餘額'])).' 元</dd></div>';
            if ($semester!=='') echo '<div><dt>未繳社費</dt><dd'.((int)$c['未繳']>0?' class="danger-text"':'').'>'.h($c['未繳']).' 人</dd></div>';
            echo '</dl><p><a href="?area=query&amp;mode=members&amp;club='.h($id).'">社員名單</a><a href="?area=query&amp;mode=finance&amp;club='.h($id).'">社團財務</a></p></article>';
        }
        echo '</div>';
    }
    sqlDetails($clubs);
    echo '</section>';
}

// ---------- 查詢區 ----------
function renderQuery(PDO $pdo,string $mode,array $get): void {
    if ($mode==='home') {renderHome($pdo);return;}
    // 1. 查詢條件；第一次進來先帶第一個選項，直接看得到結果
    $fields=match($mode) {
        'members'=>['club'=>['社團','Club']],
        'student'=>['student'=>['學生','Student']],
        'calendar'=>['month'=>['月份','month']],
        'types'=>['club'=>['社團','Club']],
        'finance'=>['club'=>['社團','Club'],'semester'=>['社費學期','semester']],
    };
    $value=[];$message=null;$optional=$mode==='types';
    echo '<section class="panel"><form method="get" class="query-form"><input type="hidden" name="area" value="query"><input type="hidden" name="mode" value="'.h($mode).'"><div class="form-grid query-grid">';
    foreach ($fields as $name=>[$label,$kind]) {
        $list=options($pdo,$kind);
        $default=$optional?'':(string)($list[0][0]??'');
        if ($kind==='month') {$now=date('Y-m');foreach ($list as $o) if ($o[0]===$now) $default=$now;}
        $value[$name]=input($get,$name,$default);
        try {allowedValue($value[$name],$list,$label,$optional);} catch (InputError $e) {$message=$e->getMessage();}
        selectHtml($name,$label,$list,$value[$name],!$optional,$optional?'全部社團':'請選擇');
    }
    echo '<div class="query-submit"><button class="btn primary" type="submit">查詢</button></div></div></form></section>';
    if ($message!==null) {notice($message,'error');return;}

    // 2. 執行 SQL 並顯示
    if ($mode==='members') {
        $officers=runQuery($pdo,'officers',[$value['club']]);$members=runQuery($pdo,'members',[$value['club']]);
        $active=count(array_filter($members['rows'],fn($r)=>$r['狀態']==='在社'));
        statsCards([['在社社員',$active,'人'],['已退社',count($members['rows'])-$active,'人'],['歷屆幹部紀錄',count($officers['rows']),'筆']]);
        resultTable('社員與學長姊',$members,'這個社團沒有社員。');
        resultTable('幹部名單',$officers,'這個社團沒有幹部。');
    } elseif ($mode==='student') {
        $clubs=runQuery($pdo,'clubs',[$value['student']]);$regs=runQuery($pdo,'registrations',[$value['student']]);
        $attended=count(array_filter($regs['rows'],fn($r)=>$r['出席']==='出席'));
        statsCards([['參加過的社團',count($clubs['rows']),'個'],['活動報名',count($regs['rows']),'筆'],['實際出席',$attended,'次']]);
        resultTable('加入的社團',$clubs,'這位學生沒有加入社團。');
        resultTable('報名的活動',$regs,'這位學生沒有報名活動。');
    } elseif ($mode==='calendar') {
        $first=$value['month'].'-01';$result=runQuery($pdo,'calendar',[$first,$first]);
        monthCalendar($value['month'],$result['rows']);
        resultTable('活動清單',$result,'這個月沒有活動。');
    } elseif ($mode==='types') {
        $result=runQuery($pdo,'types',[$value['club'],$value['club']]);
        chartBars(array_map('intval',array_column($result['rows'],'場次','類型')),'各類型活動場次','場');
        chartBars(array_map('intval',array_column($result['rows'],'報名人次','類型')),'各類型報名人次','人次');
        resultTable('統計表',$result,'沒有活動資料。');
    } else {
        $ledger=runQuery($pdo,'finance',[$value['club']]);$unpaid=runQuery($pdo,'unpaid',[$value['semester'],$value['club']]);
        $sum=fn(string $t)=>array_sum(array_map(fn($r)=>$r['類別']===$t?(int)$r['金額']:0,$ledger['rows']));
        $in=$sum('收入');$out=$sum('支出');
        statsCards([['總收入',number_format($in),'元'],['總支出',number_format($out),'元'],['目前餘額',number_format($in-$out),'元']]);
        resultTable($value['semester'].' 未繳社費',$unpaid,'大家都繳了。');
        resultTable('收支明細',$ledger,'這個社團沒有收支紀錄。');
    }
}

// ---------- 異動區 ----------
function loginForm(string $table): void {
    echo '<section class="panel login-panel"><div class="panel-header"><h2>登入後才能異動資料</h2></div><form class="record-body" method="post" action="?area=maintenance&amp;table='.h($table).'">';
    csrfField();
    echo '<input type="hidden" name="action" value="login"><label class="field"><span>帳號</span><input name="account" required maxlength="20" autocomplete="username"></label><br><label class="field"><span>密碼</span><input name="password" type="password" required maxlength="72" autocomplete="current-password"></label><div class="form-actions"><button class="btn primary" type="submit">登入</button></div></form></section>';
}
function recordForm(PDO $pdo,string $table,array $record,?string $token,?array $post): void {
    $meta=schema()[$table];$editing=$token!==null;
    if (!$editing && in_array($table,subtypes(),true)) {
        notice('這是「活動」的子型。要新增請到「活動」頁，系統會同時建立父型和子型；這裡可以修改內容。');return;
    }
    $refs=array_column(referencesFor($table),null,'col');
    $val=fn(string $name,?string $default)=>$post!==null?input($post,$name):(string)($default??'');
    echo '<section class="panel" id="record-form"><div class="panel-header"><h2>'.($editing?'修改':'新增').h($meta['name']).'</h2>';
    if ($editing) echo '<a class="btn secondary" href="?area=maintenance&amp;table='.h($table).'">取消修改</a>';
    echo '</div><form method="post" action="?area=maintenance&amp;table='.h($table).'" class="record-body">';
    csrfField();
    echo '<input type="hidden" name="action" value="'.($editing?'update':'insert').'">';
    if ($editing) echo '<input type="hidden" name="token" value="'.h($token).'">';
    echo '<div class="form-grid">';
    foreach ($meta['f'] as $key=>$field) {
        if ($field['type']==='computed') continue;
        $value=$val('f_'.$key,$record[$key]??null);
        if (isset($refs[$key])) selectHtml('f_'.$key,$field['label'],options($pdo,$refs[$key]['parent']),$value,!$refs[$key]['optional'],$refs[$key]['optional']?'沒有（NULL）':'請選擇');
        else fieldHtml('f_'.$key,$field,$value,$editing);
    }
    echo '</div>';
    if (!$editing && $table==='Club') {
        echo '<fieldset><legend>第一位社員（同時擔任社長）</legend><p class="muted">社團至少要有 1 位社員和 1 位幹部，所以三筆資料會一起新增，一筆失敗就全部取消。</p><div class="form-grid">';
        selectHtml('x_student_id','社長',options($pdo,'Student'),$val('x_student_id',null));
        fieldHtml('x_membership_id',schema()['Membership']['f']['membership_id'],$val('x_membership_id',null));
        fieldHtml('x_join_date',schema()['Membership']['f']['join_date'],$val('x_join_date',date('Y-m-d')));
        fieldHtml('x_semester',schema()['Officer']['f']['semester'],$val('x_semester',null));
        echo '</div></fieldset>';
    }
    if (!$editing && $table==='Activity') foreach (subtypes() as $type=>$child) {
        echo '<fieldset data-subtype="'.h($type).'"><legend>'.h($type).'的專屬資料（'.h($child).'）</legend><div class="form-grid">';
        foreach (schema()[$child]['f'] as $key=>$field) if ($key!=='activity_id') fieldHtml('s_'.$child.'_'.$key,$field,$val('s_'.$child.'_'.$key,null),false,false);
        echo '</div></fieldset>';
    }
    echo '<div class="form-actions"><button class="btn primary" type="submit">'.($editing?'儲存修改':'新增').'</button></div></form></section>';
}
function maintenanceTable(PDO $pdo,string $table,array $list,string $q): void {
    $meta=schema()[$table];$names=[];
    foreach (referencesFor($table) as $ref) $names[$ref['col']]=array_column(options($pdo,$ref['parent']),1,0);
    echo '<section class="panel"><div class="panel-header"><div><h2>資料清單 <span class="pill">'.h($list['count']).' 筆</span></h2><p>'.h($meta['kind']).'　主鍵：'.h(implode(' + ',$meta['pk'])).'</p></div></div>';
    echo '<form method="get" class="search-row"><input type="hidden" name="area" value="maintenance"><input type="hidden" name="table" value="'.h($table).'"><label class="sr-only" for="q">搜尋資料</label><input type="search" id="q" name="q" value="'.h($q).'" maxlength="100" placeholder="搜尋這張表"><button class="btn secondary" type="submit">搜尋</button></form>';
    if (!$list['rows']) echo '<div class="empty">沒有資料。</div>';
    else {
        echo '<div class="table-scroll"><table class="records"><thead><tr>';
        foreach (array_keys($meta['f']) as $col) echo '<th scope="col">'.h($col).(in_array($col,$meta['pk'],true)?' <span class="pk">PK</span>':'').(isset($names[$col])?' <span class="pk">FK</span>':'').'</th>';
        echo '<th scope="col">操作</th></tr></thead><tbody>';
        foreach ($list['rows'] as $r) {
            $token=tokenFor($table,$r);echo '<tr>';
            foreach ($meta['f'] as $col=>$field) {
                if ($field['type']==='password') {echo '<td><span class="null">已加密</span></td>';continue;}
                if ($r[$col]===null) {echo '<td><span class="null">NULL</span></td>';continue;}
                $label=$names[$col][$r[$col]]??null;                 // 外來鍵旁邊顯示名稱，比較好讀
                echo '<td>'.h($r[$col]).($label!==null?'<small class="fk-name">'.h(explode(' · ',$label,2)[1]??'').'</small>':'').'</td>';
            }
            echo '<td><form class="row-actions" method="post" action="?area=maintenance&amp;table='.h($table).'">';
            csrfField();
            echo '<input type="hidden" name="token" value="'.h($token).'"><button class="text-btn" name="action" value="edit" type="submit">修改</button>';
            if (!in_array($table,subtypes(),true)) echo '<button class="text-btn danger-text" name="action" value="delete_review" type="submit">刪除</button>';
            echo '</form></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    if ($list['pages']>1) {
        echo '<div class="pagination"><span>第 '.h($list['page']).' / '.h($list['pages']).' 頁</span>';
        foreach (['上一頁'=>$list['page']-1,'下一頁'=>$list['page']+1] as $label=>$page) if ($page>=1&&$page<=$list['pages']) echo '<a class="btn secondary" href="?'.h(http_build_query(['area'=>'maintenance','table'=>$table,'q'=>$q,'page'=>$page])).'">'.h($label).'</a>';
        echo '</div>';
    }
    echo '</section>';
}
function deletePanel(string $table,array $record,string $token,array $impact): void {
    echo '<section class="panel delete-panel" id="record-form"><div class="panel-header"><h2>確認刪除</h2><a class="btn secondary" href="?area=maintenance&amp;table='.h($table).'">取消</a></div><div class="record-body"><dl class="record-preview">';
    foreach ($record as $k=>$v) echo '<div><dt>'.h($k).'</dt><dd>'.h(schema()[$table]['f'][$k]['type']==='password'?'已加密':shown($v)).'</dd></div>';
    echo '</dl><ul class="impact">';
    if ($impact['RESTRICT']) echo '<li><b>Restrict 擋住：</b>'.h(implode('、',$impact['RESTRICT'])).'</li>';
    if ($impact['CASCADE']) echo '<li><b>Cascade 一起刪除：</b>'.h(implode('、',$impact['CASCADE'])).'</li>';
    if ($impact['SET NULL']) echo '<li><b>Set Null 清空：</b>'.h(implode('、',$impact['SET NULL'])).'</li>';
    if (!array_filter($impact)) echo '<li>沒有其他資料受影響。</li>';
    echo '</ul>';
    if ($impact['RESTRICT']) notice('不能刪除。請先處理上面擋住的資料。','error');
    else {
        echo '<form method="post" action="?area=maintenance&amp;table='.h($table).'">';csrfField();
        echo '<input type="hidden" name="token" value="'.h($token).'"><input type="hidden" name="action" value="delete"><label class="confirm"><input type="checkbox" name="confirm" value="yes" required> 我確認要刪除，刪除後無法復原</label><div class="form-actions"><button class="btn danger" type="submit">確認刪除</button></div></form>';
    }
    echo '</div></section>';
}
