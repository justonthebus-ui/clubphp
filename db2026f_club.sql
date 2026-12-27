-- ============================================================
-- 校園社團管理系統　資料庫建置檔（依 EER ver3，14 張資料表）
-- 匯入方式：phpMyAdmin → 匯入 → 選這個檔案 → 執行
-- 注意：會先刪除舊的 db2026f_club 再重建，重新匯入前請先備份
-- ============================================================
SET NAMES utf8mb4;

DROP DATABASE IF EXISTS db2026f_club;
CREATE DATABASE db2026f_club DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE db2026f_club;

-- ============================================================
-- 第一部分：建立資料表（一定先建父表，再建子表）
-- ============================================================

-- 1. 學生（強實體）：email 不會重複，所以是候選鍵 CK → 用 UNIQUE
CREATE TABLE Student (
  student_id  VARCHAR(10) NOT NULL,
  email       VARCHAR(80) NOT NULL,
  name        VARCHAR(30) NOT NULL,
  department  VARCHAR(30) NOT NULL,
  grade       TINYINT     NOT NULL,
  phone       VARCHAR(20) NULL,
  PRIMARY KEY (student_id),
  CONSTRAINT uk_student_email UNIQUE (email),
  CONSTRAINT ck_student_grade CHECK (grade BETWEEN 1 AND 7)
) ENGINE=InnoDB;

-- 2. 帳號（強實體）：student_id 是 FK 又是 UNIQUE → 一個學生最多一個帳號 (0,1)
CREATE TABLE UserAccount (
  account_id     VARCHAR(20)  NOT NULL,
  student_id     VARCHAR(10)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           ENUM('admin','officer','member') NOT NULL DEFAULT 'member',
  PRIMARY KEY (account_id),
  CONSTRAINT uk_account_student UNIQUE (student_id),
  CONSTRAINT fk_account_student FOREIGN KEY (student_id)
    REFERENCES Student (student_id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. 社團（強實體）
CREATE TABLE Club (
  club_id       VARCHAR(10) NOT NULL,
  name          VARCHAR(40) NOT NULL,
  category      VARCHAR(20) NOT NULL,
  founded_date  DATE        NOT NULL,
  advisor       VARCHAR(30) NULL,
  office        VARCHAR(30) NULL,
  balance       INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (club_id),
  CONSTRAINT uk_club_name UNIQUE (name)
) ENGINE=InnoDB;

-- 4. 社員關係（強實體）：(student_id, club_id) 是複合候選鍵 CK1
--    mentor_id 指回自己這張表 → 遞迴關聯，沒有學長姊就是 NULL
CREATE TABLE Membership (
  membership_id  VARCHAR(10) NOT NULL,
  student_id     VARCHAR(10) NOT NULL,
  club_id        VARCHAR(10) NOT NULL,
  mentor_id      VARCHAR(10) NULL,
  join_date      DATE        NOT NULL,
  status         ENUM('在社','已退社') NOT NULL DEFAULT '在社',
  PRIMARY KEY (membership_id),
  CONSTRAINT uk_membership_ck1 UNIQUE (student_id, club_id),
  CONSTRAINT fk_membership_student FOREIGN KEY (student_id)
    REFERENCES Student (student_id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_membership_club FOREIGN KEY (club_id)
    REFERENCES Club (club_id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_membership_mentor FOREIGN KEY (mentor_id)
    REFERENCES Membership (membership_id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- 5. 社費繳交（弱實體）：主鍵包含父表的 membership_id
CREATE TABLE MemberFee (
  membership_id  VARCHAR(10) NOT NULL,
  semester       CHAR(5)     NOT NULL,          -- 例：115-1
  amount         INT         NOT NULL,
  paid_date      DATE        NOT NULL,
  PRIMARY KEY (membership_id, semester),
  CONSTRAINT ck_fee_amount CHECK (amount >= 0),
  CONSTRAINT fk_fee_membership FOREIGN KEY (membership_id)
    REFERENCES Membership (membership_id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 6. 幹部（弱實體）：同社團、同學期、同職位只有一人
CREATE TABLE Officer (
  club_id     VARCHAR(10) NOT NULL,
  semester    CHAR(5)     NOT NULL,
  position    VARCHAR(20) NOT NULL,
  student_id  VARCHAR(10) NOT NULL,
  PRIMARY KEY (club_id, semester, position),
  CONSTRAINT fk_officer_club FOREIGN KEY (club_id)
    REFERENCES Club (club_id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_officer_student FOREIGN KEY (student_id)
    REFERENCES Student (student_id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 7. 活動（強實體、父型）：activity_type 決定資料要放哪一張子型表
CREATE TABLE Activity (
  activity_id    VARCHAR(10) NOT NULL,
  club_id        VARCHAR(10) NOT NULL,
  title          VARCHAR(60) NOT NULL,
  event_date     DATE        NOT NULL,
  location       VARCHAR(40) NOT NULL,
  capacity       INT         NOT NULL,
  deadline       DATE        NOT NULL,
  fee            INT         NOT NULL DEFAULT 0,
  activity_type  ENUM('社課','比賽','出遊','成果發表') NOT NULL,
  PRIMARY KEY (activity_id),
  CONSTRAINT ck_activity_capacity CHECK (capacity > 0),
  CONSTRAINT ck_activity_fee CHECK (fee >= 0),
  CONSTRAINT ck_activity_deadline CHECK (deadline <= event_date),
  CONSTRAINT fk_activity_club FOREIGN KEY (club_id)
    REFERENCES Club (club_id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 8～11. 四個子型：主鍵就是父型的 activity_id，同時也是 FK
CREATE TABLE ClassSession (
  activity_id  VARCHAR(10)  NOT NULL,
  instructor   VARCHAR(30)  NOT NULL,
  material     VARCHAR(100) NULL,
  PRIMARY KEY (activity_id),
  CONSTRAINT fk_class_activity FOREIGN KEY (activity_id)
    REFERENCES Activity (activity_id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Contest (
  activity_id  VARCHAR(10) NOT NULL,
  organizer    VARCHAR(40) NOT NULL,
  award_rank   VARCHAR(20) NULL,                -- 還沒比賽就是 NULL
  PRIMARY KEY (activity_id),
  CONSTRAINT fk_contest_activity FOREIGN KEY (activity_id)
    REFERENCES Activity (activity_id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Trip (
  activity_id  VARCHAR(10) NOT NULL,
  transport    VARCHAR(30) NOT NULL,
  insurance    VARCHAR(40) NOT NULL,
  PRIMARY KEY (activity_id),
  CONSTRAINT fk_trip_activity FOREIGN KEY (activity_id)
    REFERENCES Activity (activity_id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Showcase (
  activity_id  VARCHAR(10) NOT NULL,
  theme        VARCHAR(60) NOT NULL,
  guest_count  INT         NULL,                -- 還沒舉辦就是 NULL
  PRIMARY KEY (activity_id),
  CONSTRAINT ck_showcase_guest CHECK (guest_count >= 0),
  CONSTRAINT fk_showcase_activity FOREIGN KEY (activity_id)
    REFERENCES Activity (activity_id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- 12. 報名（弱實體）：主鍵由兩個父表的主鍵組成 → 同一人同一活動只能報名一次
CREATE TABLE Registration (
  student_id   VARCHAR(10) NOT NULL,
  activity_id  VARCHAR(10) NOT NULL,
  reg_time     DATETIME    NOT NULL,
  status       ENUM('已報名','候補','已取消') NOT NULL DEFAULT '已報名',
  attendance   ENUM('出席','缺席') NULL,        -- 活動還沒辦就是 NULL
  PRIMARY KEY (student_id, activity_id),
  CONSTRAINT fk_reg_student FOREIGN KEY (student_id)
    REFERENCES Student (student_id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_reg_activity FOREIGN KEY (activity_id)
    REFERENCES Activity (activity_id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- 13. 收支紀錄（強實體）：這裡沒有 activity_id，因為 BCNF 拆到下一張表了
CREATE TABLE FinanceRecord (
  record_id    VARCHAR(10)  NOT NULL,
  club_id      VARCHAR(10)  NOT NULL,
  type         ENUM('收入','支出') NOT NULL,
  item         VARCHAR(60)  NOT NULL,
  amount       INT          NOT NULL,
  record_date  DATE         NOT NULL,
  note         VARCHAR(100) NULL,
  PRIMARY KEY (record_id),
  CONSTRAINT ck_finance_amount CHECK (amount > 0),
  CONSTRAINT fk_finance_club FOREIGN KEY (club_id)
    REFERENCES Club (club_id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 14. 活動掛帳（弱實體）：只有「跟活動有關」的收支才會有一筆
CREATE TABLE ActivityFinance (
  record_id    VARCHAR(10) NOT NULL,
  activity_id  VARCHAR(10) NOT NULL,
  PRIMARY KEY (record_id),
  CONSTRAINT fk_af_record FOREIGN KEY (record_id)
    REFERENCES FinanceRecord (record_id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_af_activity FOREIGN KEY (activity_id)
    REFERENCES Activity (activity_id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- 第二部分：測試資料（人物與聯絡方式都是虛構的）
-- ============================================================

-- S010 沒有加入社團、也沒有帳號 → 用來展示最小基數 0
INSERT INTO Student VALUES
('S001','s001@example.com','王小明','資訊管理學系',3,'0900-000-001'),
('S002','s002@example.com','陳怡君','資訊管理學系',2,'0900-000-002'),
('S003','s003@example.com','李承恩','口語傳播學系',1,'0900-000-003'),
('S004','s004@example.com','張雅婷','新聞學系',4,'0900-000-004'),
('S005','s005@example.com','林志豪','觀光學系',2,'0900-000-005'),
('S006','s006@example.com','黃詩涵','資訊管理學系',3,'0900-000-006'),
('S007','s007@example.com','吳柏翰','資訊傳播學系',2,'0900-000-007'),
('S008','s008@example.com','周佳穎','財務金融學系',1,NULL),
('S009','s009@example.com','鄭宇翔','觀光學系',4,'0900-000-009'),
('S010','s010@example.com','許家瑜','英語學系',1,NULL);

-- 測試密碼一律是 test1234，資料庫只存雜湊值，不存明碼
INSERT INTO UserAccount VALUES
('admin','S006','$2y$10$Csg84nzTlWX7CYGyh.gd2eKZbhQvW7xwM4SrVisguiPuX3OErZoq.','admin'),
('ming','S001','$2y$10$EBqkul4nXoySvs48TLAuJuI8noRiLXRKb64mea2tPYXa8cXHAKEsi','officer'),
('yijun','S002','$2y$10$f2IayKfMtHDyiwyt9hK2Ge9Qoi9B/CIVdntppZLq.hPXquYj8.fiq','member'),
('yating','S004','$2y$10$QJ62EZMlFzte56CwM90mZOe.VE6jF1uPew0VT0mXcxS03e5kYFMpO','officer'),
('bohan','S007','$2y$10$.RWGed/aaZmgPdWA20VWi.Ijsu.b1uJPxqVih8OzjXGQT4B4ZJjx2','member'),
('yuxiang','S009','$2y$10$O.J9hBOITcR1MngZbnoX7ehmOsYKdUAR2nGmzKbGuZBfe4El9EpAW','officer');

INSERT INTO Club (club_id,name,category,founded_date,advisor,office) VALUES
('C01','籃球社','體育','2005-09-01','劉老師','活動中心 201'),
('C02','吉他社','音樂','1998-03-15','蔡老師','活動中心 305'),
('C03','程式設計社','學術','2016-09-20','謝老師','活動中心 402'),
('C04','登山社','體育','1990-10-10',NULL,'活動中心 108');

-- 學長姊要先新增，學弟妹的 mentor_id 才指得到
-- S001 同時在籃球社和吉他社 → 展示一個學生可以加入多個社團
INSERT INTO Membership VALUES
('M001','S001','C01',NULL,'2024-09-20','在社'),
('M002','S002','C01','M001','2025-09-18','在社'),
('M003','S003','C01','M001','2026-09-17','在社'),
('M004','S004','C02',NULL,'2023-09-21','在社'),
('M005','S005','C02','M004','2025-09-18','在社'),
('M006','S001','C02','M004','2026-09-17','在社'),
('M007','S006','C03',NULL,'2024-09-19','在社'),
('M008','S007','C03','M007','2025-09-18','在社'),
('M009','S008','C03','M007','2026-09-17','在社'),
('M010','S009','C04',NULL,'2023-09-21','在社'),
('M011','S002','C04','M010','2026-09-17','在社'),
('M012','S003','C02','M004','2026-09-17','已退社');

-- M003、M009 還沒繳 115-1 社費 → 用來展示「未繳名單」；M006 有減免
INSERT INTO MemberFee VALUES
('M001','114-2',500,'2026-03-02'),
('M004','114-2',600,'2026-03-03'),
('M001','115-1',500,'2026-09-28'),
('M002','115-1',500,'2026-09-29'),
('M004','115-1',600,'2026-09-28'),
('M005','115-1',600,'2026-09-30'),
('M006','115-1',300,'2026-09-30'),
('M007','115-1',300,'2026-09-28'),
('M008','115-1',300,'2026-09-29'),
('M010','115-1',800,'2026-09-28'),
('M011','115-1',800,'2026-09-30');

INSERT INTO Officer VALUES
('C02','114-2','社長','S004'),
('C01','115-1','社長','S001'),
('C01','115-1','副社長','S002'),
('C02','115-1','社長','S004'),
('C02','115-1','總務','S005'),
('C03','115-1','社長','S006'),
('C03','115-1','總務','S007'),
('C04','115-1','社長','S009');

INSERT INTO Activity VALUES
('A001','C01','投籃基本功','2026-10-15','體育館',30,'2026-10-13',0,'社課'),
('A002','C01','三對三籃球賽','2026-11-21','體育館',24,'2026-11-14',100,'比賽'),
('A003','C02','指彈入門','2026-10-20','活動中心 305',20,'2026-10-18',0,'社課'),
('A004','C02','期末音樂會','2026-12-30','演藝廳',100,'2026-12-28',0,'成果發表'),
('A005','C03','Python 爬蟲入門','2026-12-10','電腦教室 A',40,'2026-12-08',0,'社課'),
('A006','C03','校園黑客松','2027-01-09','電腦教室 A',40,'2027-01-02',0,'比賽'),
('A007','C04','陽明山健行','2026-12-05','陽明山',25,'2026-11-28',300,'出遊'),
('A008','C04','合歡山三日行','2027-01-20','合歡山',2,'2027-01-05',3500,'出遊'),
('A009','C03','專題成果展','2027-01-06','圖書館大廳',60,'2027-01-04',0,'成果發表');

INSERT INTO ClassSession VALUES
('A001','王小明',NULL),
('A003','張雅婷','指彈練習譜'),
('A005','黃詩涵','爬蟲講義');
INSERT INTO Contest VALUES
('A002','籃球社','亞軍'),
('A006','程式設計社',NULL);
INSERT INTO Trip VALUES
('A007','公車','旅遊平安險'),
('A008','包車','登山綜合險');
INSERT INTO Showcase VALUES
('A004','冬日絃音',NULL),
('A009','用程式解決校園問題',NULL);

-- A008 名額只有 2 人，第 3 位變成候補
INSERT INTO Registration VALUES
('S001','A001','2026-10-05 10:00:00','已報名','出席'),
('S002','A001','2026-10-06 11:30:00','已報名','出席'),
('S003','A001','2026-10-06 12:10:00','已報名','缺席'),
('S001','A002','2026-11-02 09:15:00','已報名','出席'),
('S002','A002','2026-11-03 14:20:00','已報名','出席'),
('S003','A002','2026-11-05 18:45:00','已報名','出席'),
('S005','A003','2026-10-10 13:00:00','已報名','出席'),
('S001','A004','2026-12-15 20:00:00','已報名',NULL),
('S004','A004','2026-12-15 21:00:00','已報名',NULL),
('S010','A004','2026-12-18 09:30:00','已報名',NULL),
('S007','A005','2026-12-01 10:10:00','已報名','出席'),
('S008','A005','2026-12-02 16:40:00','已報名','缺席'),
('S006','A006','2026-12-20 10:00:00','已報名',NULL),
('S007','A006','2026-12-21 11:00:00','已取消',NULL),
('S009','A007','2026-11-10 08:00:00','已報名','出席'),
('S002','A007','2026-11-12 12:00:00','已報名','出席'),
('S010','A007','2026-11-20 19:00:00','已報名','出席'),
('S009','A008','2026-12-10 08:00:00','已報名',NULL),
('S002','A008','2026-12-11 12:00:00','已報名',NULL),
('S005','A008','2026-12-12 15:00:00','候補',NULL);

INSERT INTO FinanceRecord VALUES
('F001','C01','收入','114-2 社費',500,'2026-03-02',NULL),
('F002','C01','收入','115-1 社費',1000,'2026-09-30','2 人已繳'),
('F003','C01','收入','三對三報名費',300,'2026-11-15','3 人'),
('F004','C01','支出','三對三獎品',800,'2026-11-20',NULL),
('F005','C02','收入','114-2 社費',600,'2026-03-03',NULL),
('F006','C02','收入','115-1 社費',1500,'2026-09-30','1 人減免'),
('F007','C02','支出','音樂會音響租借',1200,'2026-12-20',NULL),
('F008','C03','收入','115-1 社費',600,'2026-09-30',NULL),
('F009','C03','支出','爬蟲講義列印',150,'2026-12-08',NULL),
('F010','C04','收入','115-1 社費',1600,'2026-09-30',NULL),
('F011','C04','收入','陽明山報名費',900,'2026-11-28','3 人'),
('F012','C04','支出','陽明山保險',450,'2026-12-01',NULL),
('F013','C04','支出','社辦急救包',380,'2026-12-03','與活動無關');

INSERT INTO ActivityFinance VALUES
('F003','A002'),('F004','A002'),('F007','A004'),
('F009','A005'),('F011','A007'),('F012','A007');

-- 社團餘額 = 收入總和 − 支出總和
UPDATE Club c SET balance = (
  SELECT COALESCE(SUM(IF(f.type='收入', f.amount, -f.amount)), 0)
  FROM FinanceRecord f WHERE f.club_id = c.club_id
);
