<?php
// 複製成 config.local.php 後再修改。XAMPP 預設是 root、沒有密碼。
// 執行過 setup_accounts.sql 之後，建議改用 club_reader / club_editor。
return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'db2026f_club',
    'reader' => ['user' => 'root', 'password' => ''],   // 查詢區用
    'writer' => ['user' => 'root', 'password' => ''],   // 登入和異動區用
];
