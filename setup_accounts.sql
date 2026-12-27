-- 選做：建立兩個資料庫帳號（用 root 在 phpMyAdmin 執行）
-- 執行前先把兩個 REPLACE_... 換成自己的密碼，再把同樣的密碼填進 app/config.local.php
CREATE USER 'club_reader'@'127.0.0.1' IDENTIFIED BY 'REPLACE_READER_PASSWORD';
CREATE USER 'club_editor'@'127.0.0.1' IDENTIFIED BY 'REPLACE_EDITOR_PASSWORD';

-- club_reader：只能查詢，而且完全沒有 UserAccount（帳號密碼）的權限
GRANT SELECT ON db2026f_club.Student         TO 'club_reader'@'127.0.0.1';
GRANT SELECT ON db2026f_club.Club            TO 'club_reader'@'127.0.0.1';
GRANT SELECT ON db2026f_club.Membership      TO 'club_reader'@'127.0.0.1';
GRANT SELECT ON db2026f_club.MemberFee       TO 'club_reader'@'127.0.0.1';
GRANT SELECT ON db2026f_club.Officer         TO 'club_reader'@'127.0.0.1';
GRANT SELECT ON db2026f_club.Activity        TO 'club_reader'@'127.0.0.1';
GRANT SELECT ON db2026f_club.Registration    TO 'club_reader'@'127.0.0.1';
GRANT SELECT ON db2026f_club.FinanceRecord   TO 'club_reader'@'127.0.0.1';
GRANT SELECT ON db2026f_club.ActivityFinance TO 'club_reader'@'127.0.0.1';

-- club_editor：可以增修刪資料，但不能建表、改表、刪表
GRANT SELECT, INSERT, UPDATE, DELETE ON db2026f_club.* TO 'club_editor'@'127.0.0.1';

SHOW GRANTS FOR 'club_reader'@'127.0.0.1';
SHOW GRANTS FOR 'club_editor'@'127.0.0.1';
