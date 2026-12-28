<?php
declare(strict_types=1);
// ============================================================
// query.php：首頁總覽，加上查詢區的 5 個功能（對應測試檔的 A1～A5）
// ============================================================
function modes(): array {
    return [
        'home'=>['總覽','所有社團的現況、近期活動和社費繳交情形。'],
        'members'=>['社員名單','選擇社團，查看幹部、社員和學長姊關係。'],
        'student'=>['學生紀錄','選擇學生，查看加入的社團和報名的活動。'],
        'calendar'=>['活動行事曆','選擇月份，查看各社團活動和報名人數。'],
        'types'=>['活動類型統計','比較各類型活動的場次和報名人數。'],
        'finance'=>['社團財務','查看收支明細，以及某學期還沒繳社費的社員。'],
    ];
}
// 下拉選單的內容，全部即時從資料庫讀取
function options(PDO $pdo,string $kind): array {
    $sql=match($kind) {
        'Student'=>"SELECT student_id, CONCAT(student_id,' · ',name,' · ',department) FROM Student ORDER BY student_id",
        'Club'=>"SELECT club_id, CONCAT(club_id,' · ',name) FROM Club ORDER BY club_id",
        'Membership'=>"SELECT m.membership_id, CONCAT(m.membership_id,' · ',s.name,' · ',c.name) FROM Membership m JOIN Student s ON s.student_id=m.student_id JOIN Club c ON c.club_id=m.club_id ORDER BY m.membership_id",
        'Activity'=>"SELECT activity_id, CONCAT(activity_id,' · ',title) FROM Activity ORDER BY activity_id",
        'FinanceRecord'=>"SELECT f.record_id, CONCAT(f.record_id,' · ',c.name,' · ',f.item) FROM FinanceRecord f JOIN Club c ON c.club_id=f.club_id ORDER BY f.record_id",
        'month'=>"SELECT DISTINCT DATE_FORMAT(event_date,'%Y-%m'), DATE_FORMAT(event_date,'%Y 年 %m 月') FROM Activity ORDER BY 1 DESC",
        'semester'=>'SELECT semester, semester FROM MemberFee UNION SELECT semester, semester FROM Officer ORDER BY 1 DESC',
        default=>throw new LogicException('Invalid options'),
    };
    return array_map('array_values',$pdo->query($sql)->fetchAll(PDO::FETCH_NUM));
}
function allowedValue(string $value,array $options,string $label,bool $optional=false): string {
    if ($value==='' && $optional) return '';
    foreach ($options as $o) if ((string)$o[0]===$value) return $value;
    throw new InputError('請選擇有效的'.$label.'。');
}
// 每個查詢的 SQL 都集中在這裡；? 是參數，由 PDO 安全地帶入
function querySql(string $name): string {
    return [
        'home_totals'=>"SELECT (SELECT COUNT(*) FROM Club) AS 社團數,
  (SELECT COUNT(DISTINCT student_id) FROM Membership WHERE status = '在社') AS 在社學生,
  (SELECT COUNT(*) FROM Activity WHERE event_date >= ?) AS 近期活動",
        'home_upcoming'=>"SELECT a.event_date AS 日期, a.title AS 活動, a.activity_type AS 類型, c.name AS 社團, a.location AS 地點, a.deadline AS 報名截止, COUNT(r.student_id) AS 已報名, a.capacity AS 名額
FROM Activity a
JOIN Club c ON c.club_id = a.club_id
LEFT JOIN Registration r ON r.activity_id = a.activity_id AND r.status = '已報名'
WHERE a.event_date >= ?
GROUP BY a.activity_id, a.event_date, a.title, a.activity_type, c.name, a.location, a.deadline, a.capacity
ORDER BY a.event_date, a.activity_id
LIMIT 5",
        'home_clubs'=>"SELECT c.club_id AS 編號, c.name AS 社團, c.category AS 類別, c.balance AS 餘額,
  (SELECT COUNT(*) FROM Membership m WHERE m.club_id = c.club_id AND m.status = '在社') AS 社員,
  (SELECT COUNT(*) FROM Membership m WHERE m.club_id = c.club_id AND m.status = '在社'
    AND NOT EXISTS (SELECT 1 FROM MemberFee f WHERE f.membership_id = m.membership_id AND f.semester = ?)) AS 未繳
FROM Club c
ORDER BY c.club_id",
        'officers'=>"SELECT o.semester AS 學期, o.position AS 職位, s.name AS 姓名, s.department AS 系所
FROM Officer o
JOIN Student s ON s.student_id = o.student_id
WHERE o.club_id = ?
ORDER BY o.semester DESC, o.position = '社長' DESC, o.position",
        'members'=>"SELECT m.membership_id AS 社員編號, s.name AS 社員, s.department AS 系所, ms.name AS 學長姊, m.join_date AS 入社日期, m.status AS 狀態
FROM Membership m
JOIN Student s ON s.student_id = m.student_id
LEFT JOIN Membership mm ON mm.membership_id = m.mentor_id
LEFT JOIN Student ms ON ms.student_id = mm.student_id
WHERE m.club_id = ?
ORDER BY m.membership_id",
        'clubs'=>"SELECT c.name AS 社團, c.category AS 類別, m.join_date AS 入社日期, m.status AS 狀態
FROM Membership m
JOIN Club c ON c.club_id = m.club_id
WHERE m.student_id = ?
ORDER BY m.join_date",
        'registrations'=>"SELECT a.event_date AS 日期, a.title AS 活動, c.name AS 主辦社團, a.activity_type AS 類型, r.status AS 報名狀態, r.attendance AS 出席
FROM Registration r
JOIN Activity a ON a.activity_id = r.activity_id
JOIN Club c ON c.club_id = a.club_id
WHERE r.student_id = ?
ORDER BY a.event_date",
        'calendar'=>"SELECT a.event_date AS 日期, c.name AS 社團, a.title AS 活動, a.activity_type AS 類型, a.location AS 地點, COUNT(r.student_id) AS 已報名, a.capacity AS 名額
FROM Activity a
JOIN Club c ON c.club_id = a.club_id
LEFT JOIN Registration r ON r.activity_id = a.activity_id AND r.status = '已報名'
WHERE a.event_date BETWEEN ? AND LAST_DAY(?)
GROUP BY a.activity_id, a.event_date, c.name, a.title, a.activity_type, a.location, a.capacity
ORDER BY a.event_date",
        'types'=>"SELECT a.activity_type AS 類型, COUNT(DISTINCT a.activity_id) AS 場次, COUNT(r.student_id) AS 報名人次
FROM Activity a
LEFT JOIN Registration r ON r.activity_id = a.activity_id AND r.status = '已報名'
WHERE (? = '' OR a.club_id = ?)
GROUP BY a.activity_type
ORDER BY 場次 DESC",
        'finance'=>"SELECT f.record_date AS 日期, f.type AS 類別, f.item AS 項目, f.amount AS 金額, a.title AS 相關活動, f.note AS 備註
FROM FinanceRecord f
LEFT JOIN ActivityFinance af ON af.record_id = f.record_id
LEFT JOIN Activity a ON a.activity_id = af.activity_id
WHERE f.club_id = ?
ORDER BY f.record_date",
        'unpaid'=>"SELECT m.membership_id AS 社員編號, s.name AS 社員, s.email AS Email
FROM Membership m
JOIN Student s ON s.student_id = m.student_id
LEFT JOIN MemberFee f ON f.membership_id = m.membership_id AND f.semester = ?
WHERE m.club_id = ? AND m.status = '在社' AND f.membership_id IS NULL
ORDER BY m.membership_id",
    ][$name];
}
function runQuery(PDO $pdo,string $name,array $params): array {
    return ['sql'=>querySql($name),'params'=>$params,'rows'=>rows($pdo,querySql($name),$params)];
}
