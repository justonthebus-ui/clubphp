<?php
declare(strict_types=1);
// ============================================================
// schema.php：把 EER ver3 的 14 張表寫成設定。
// 異動區的表單、清單、檢查都是讀這份設定自動產生的。
// ============================================================

// ---- 欄位型別 ----
function txt(string $label,int $max,bool $nullable=false): array {
    return ['label'=>$label,'type'=>'text','max'=>$max,'nullable'=>$nullable];
}
function num(string $label,int $min,int $max,bool $nullable=false): array {
    return ['label'=>$label,'type'=>'number','min'=>$min,'max'=>$max,'nullable'=>$nullable];
}
function enumField(string $label,array $values,bool $nullable=false): array {
    return ['label'=>$label,'type'=>'enum','options'=>array_combine($values,$values),'nullable'=>$nullable];
}
function dateField(string $label,bool $time=false): array {
    return ['label'=>$label,'type'=>$time?'datetime':'date','nullable'=>false];
}
function semesterField(): array {
    return ['label'=>'學期（semester，例如 115-1）','type'=>'text','max'=>5,'nullable'=>false,'pattern'=>'/^[0-9]{3}-[12]$/D','hint'=>'格式：115-1'];
}

// ---- 14 張表：name 中文名、kind 強弱、pk 主鍵、f 欄位 ----
function schema(): array {
    static $meta=null;
    if ($meta!==null) return $meta;
    $student=txt('學生（student_id）',10);
    $club=txt('社團（club_id）',10);
    $activity=txt('活動（activity_id）',10);
    $meta=[
        'Student'=>['name'=>'學生','group'=>'基本資料','kind'=>'強實體','pk'=>['student_id'],'f'=>[
            'student_id'=>txt('學號（student_id）',10),'email'=>txt('Email（CK）',80),'name'=>txt('姓名（name）',30),
            'department'=>txt('系所（department）',30),'grade'=>num('年級（grade）',1,7),'phone'=>txt('電話（phone）',20,true)
        ]],
        'UserAccount'=>['name'=>'帳號','group'=>'基本資料','kind'=>'強實體','pk'=>['account_id'],'f'=>[
            'account_id'=>txt('帳號（account_id）',20),'student_id'=>$student,
            'password_hash'=>['label'=>'密碼','type'=>'password','nullable'=>false],
            'role'=>enumField('角色（role）',['admin','officer','member'])
        ]],
        'Club'=>['name'=>'社團','group'=>'基本資料','kind'=>'強實體','pk'=>['club_id'],'f'=>[
            'club_id'=>txt('社團編號（club_id）',10),'name'=>txt('社團名稱（CK）',40),'category'=>txt('類別（category）',20),
            'founded_date'=>dateField('成立日期（founded_date）'),'advisor'=>txt('指導老師（advisor）',30,true),'office'=>txt('社辦（office）',30,true),
            'balance'=>['label'=>'餘額（balance）','type'=>'computed','nullable'=>false]
        ]],
        'Membership'=>['name'=>'社員關係','group'=>'社員','kind'=>'強實體','pk'=>['membership_id'],'f'=>[
            'membership_id'=>txt('社員編號（membership_id）',10),'student_id'=>$student,'club_id'=>$club,
            'mentor_id'=>txt('學長姊（mentor_id）',10,true),'join_date'=>dateField('入社日期（join_date）'),
            'status'=>enumField('狀態（status）',['在社','已退社'])
        ]],
        'MemberFee'=>['name'=>'社費繳交','group'=>'社員','kind'=>'弱實體','pk'=>['membership_id','semester'],'f'=>[
            'membership_id'=>txt('社員（membership_id）',10),'semester'=>semesterField(),
            'amount'=>num('金額（amount）',0,1000000),'paid_date'=>dateField('繳費日期（paid_date）')
        ]],
        'Officer'=>['name'=>'幹部','group'=>'社員','kind'=>'弱實體','pk'=>['club_id','semester','position'],'f'=>[
            'club_id'=>$club,'semester'=>semesterField(),'position'=>txt('職位（position）',20),'student_id'=>$student
        ]],
        'Activity'=>['name'=>'活動','group'=>'活動','kind'=>'父型','pk'=>['activity_id'],'f'=>[
            'activity_id'=>txt('活動編號（activity_id）',10),'club_id'=>$club,'title'=>txt('活動名稱（title）',60),
            'event_date'=>dateField('活動日期（event_date）'),'location'=>txt('地點（location）',40),'capacity'=>num('名額（capacity）',1,100000),
            'deadline'=>dateField('報名截止（deadline）'),'fee'=>num('費用（fee）',0,1000000),
            'activity_type'=>enumField('活動類型（activity_type）',array_keys(subtypes()))
        ]],
        'ClassSession'=>['name'=>'社課','group'=>'活動','kind'=>'子型','pk'=>['activity_id'],'f'=>[
            'activity_id'=>$activity,'instructor'=>txt('講師（instructor）',30),'material'=>txt('教材（material）',100,true)
        ]],
        'Contest'=>['name'=>'比賽','group'=>'活動','kind'=>'子型','pk'=>['activity_id'],'f'=>[
            'activity_id'=>$activity,'organizer'=>txt('主辦單位（organizer）',40),'award_rank'=>txt('名次（award_rank）',20,true)
        ]],
        'Trip'=>['name'=>'出遊','group'=>'活動','kind'=>'子型','pk'=>['activity_id'],'f'=>[
            'activity_id'=>$activity,'transport'=>txt('交通（transport）',30),'insurance'=>txt('保險（insurance）',40)
        ]],
        'Showcase'=>['name'=>'成果發表','group'=>'活動','kind'=>'子型','pk'=>['activity_id'],'f'=>[
            'activity_id'=>$activity,'theme'=>txt('主題（theme）',60),'guest_count'=>num('來賓人數（guest_count）',0,100000,true)
        ]],
        'Registration'=>['name'=>'報名','group'=>'活動','kind'=>'弱實體','pk'=>['student_id','activity_id'],'f'=>[
            'student_id'=>$student,'activity_id'=>$activity,'reg_time'=>dateField('報名時間（reg_time）',true),
            'status'=>enumField('報名狀態（status）',['已報名','候補','已取消']),'attendance'=>enumField('出席（attendance）',['出席','缺席'],true)
        ]],
        'FinanceRecord'=>['name'=>'收支紀錄','group'=>'財務','kind'=>'強實體','pk'=>['record_id'],'f'=>[
            'record_id'=>txt('收支編號（record_id）',10),'club_id'=>$club,'type'=>enumField('收入或支出（type）',['收入','支出']),
            'item'=>txt('項目（item）',60),'amount'=>num('金額（amount）',1,100000000),'record_date'=>dateField('日期（record_date）'),'note'=>txt('備註（note）',100,true)
        ]],
        'ActivityFinance'=>['name'=>'活動掛帳','group'=>'財務','kind'=>'弱實體','pk'=>['record_id'],'f'=>[
            'record_id'=>txt('收支紀錄（record_id）',10),'activity_id'=>$activity
        ]],
    ];
    return $meta;
}

// activity_type 的值 → 對應的子型表
function subtypes(): array {
    return ['社課'=>'ClassSession','比賽'=>'Contest','出遊'=>'Trip','成果發表'=>'Showcase'];
}

// ---- 17 條外來鍵：delete 就是 EER 上的 Delete 規則 ----
function referencesFor(string $table): array {
    $fk=fn(string $col,string $parent,string $parentCol,string $delete,bool $optional=false)=>
        ['col'=>$col,'parent'=>$parent,'parentCol'=>$parentCol,'delete'=>$delete,'optional'=>$optional];
    $toActivity=[$fk('activity_id','Activity','activity_id','CASCADE')];
    $map=[
        'UserAccount'=>[$fk('student_id','Student','student_id','CASCADE')],
        'Membership'=>[
            $fk('student_id','Student','student_id','RESTRICT'),
            $fk('club_id','Club','club_id','RESTRICT'),
            $fk('mentor_id','Membership','membership_id','SET NULL',true)],
        'MemberFee'=>[$fk('membership_id','Membership','membership_id','RESTRICT')],
        'Officer'=>[$fk('club_id','Club','club_id','CASCADE'),$fk('student_id','Student','student_id','RESTRICT')],
        'Activity'=>[$fk('club_id','Club','club_id','RESTRICT')],
        'ClassSession'=>$toActivity,'Contest'=>$toActivity,'Trip'=>$toActivity,'Showcase'=>$toActivity,
        'Registration'=>[$fk('student_id','Student','student_id','CASCADE'),$fk('activity_id','Activity','activity_id','CASCADE')],
        'FinanceRecord'=>[$fk('club_id','Club','club_id','RESTRICT')],
        'ActivityFinance'=>[$fk('record_id','FinanceRecord','record_id','CASCADE'),$fk('activity_id','Activity','activity_id','RESTRICT')],
    ];
    return $map[$table]??[];
}
