# ClubHub 校園社團管理系統

PHP 8.1 以上 + MySQL / MariaDB（XAMPP）。依 EER ver3 的 14 張資料表製作，改寫自課堂提供的 UniversityPHP 範本。

想了解程式流程和學習心得，請看 [app/README.md](app/README.md)。

## 功能

### 查詢（不用登入）
| 功能 | 可以看到什麼 |
|---|---|
| 總覽（首頁） | 各社團的社員、餘額和未繳人數，以及最近 5 場活動的報名狀況 |
| 社員名單 | 某個社團的社員、學長姊和歷屆幹部 |
| 學生紀錄 | 某位學生加入的社團、報名的活動和出席狀況 |
| 活動行事曆 | 某個月的活動、已報名人數和名額 |
| 活動類型統計 | 社課、比賽、出遊、成果發表的場次和報名人次 |
| 社團財務 | 收支明細、餘額，以及某學期未繳社費的社員 |

5 個查詢功能的結果可以匯出 CSV、列印，也可以展開看實際執行的 SQL。

### 異動（要登入）
- 新增、修改、刪除資料，並提供搜尋和分頁。
- 新增社團時，會一起建立第一位社員和社長。
- 新增活動時，會依活動類型一起建立子型資料。
- 刪除前會先列出哪些資料會擋住、一起刪除或被清空。
- 收支有變動時，自動重新計算社團餘額。

## 安裝
1. 把 `ClubPHP` 資料夾放到 `C:\xampp\htdocs\`。
2. XAMPP 啟動 Apache 和 MySQL。
3. phpMyAdmin 匯入 `db2026f_club.sql`（已匯入過就跳過；重新匯入會刪掉舊資料）。
4. 開啟 http://localhost/ClubPHP/

連線設定在 `app/config.local.php`，預設是 XAMPP 的 root、沒有密碼。

### 不搬到 htdocs 的啟動方式
資料庫匯入後，只要 XAMPP 的 MySQL 有開，就可以用 PHP 內建伺服器執行。先切換到專案資料夾，再輸入：

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8000
```

接著開啟 http://127.0.0.1:8000/ ，按 `Ctrl + C` 可以停止。

## 測試帳號（密碼都是 test1234）
| 帳號 | 角色 | 權限 |
|---|---|---|
| admin | admin | 全部資料表 |
| ming | officer | 帳號表以外的資料表 |
| yijun | member | 只能查詢，不能登入異動區 |

## 資料表
| 分類 | 資料表 |
|---|---|
| 基本資料 | Student 學生、UserAccount 帳號、Club 社團 |
| 社員 | Membership 社員關係、MemberFee 社費繳交、Officer 幹部 |
| 活動 | Activity 活動、ClassSession 社課、Contest 比賽、Trip 出遊、Showcase 成果發表、Registration 報名 |
| 財務 | FinanceRecord 收支紀錄、ActivityFinance 活動掛帳 |

## 可以試試看
以下操作使用剛匯入的測試資料，用 `admin` 登入。前四項都會被系統擋下，不會改到資料。

| 操作 | 系統的反應 | 展示的觀念 |
|---|---|---|
| 替 S001 報名 A008，狀態選「已報名」 | 名額已滿（2 人），請改選「候補」 | 名額檢查 |
| 把社員 M001 的學長姊改成 M002 | 學長姊關係形成循環，已拒絕 | 遞迴關聯 |
| 把活動 A002 的類型改成「社課」 | 活動類型建立後不能更改 | 父型與子型 |
| 按活動 A002 的「刪除」 | 列出 2 筆活動掛帳，不能刪除 | RESTRICT |
| 到「社團財務」查籃球社、115-1 | 未繳名單出現 M003 李承恩 | LEFT JOIN 找缺少的資料 |

## 檔案
| 檔案 | 內容 |
|---|---|
| index.php | 入口，決定顯示哪一頁 |
| app/schema.php | 14 張表的欄位、主鍵、17 條外來鍵 |
| app/query.php | 首頁總覽和 5 個查詢功能的 SQL |
| app/maintenance.php | 新增、修改、刪除，I/D/U 規則，Transaction |
| app/views.php | 畫面 |
| app/bootstrap.php | 資料庫連線、登入、安全檢查 |
| setup_accounts.sql | 選做：建立查詢用、異動用兩個資料庫帳號 |

## 常見問題
| 狀況 | 處理方式 |
|---|---|
| 顯示「MySQL 連線或設定失敗」 | 確認 MySQL 已啟動、資料庫已匯入，再檢查 `app/config.local.php` 的帳號密碼 |
| 顯示「尚未設定資料庫」 | 把 `app/config.example.php` 複製成 `app/config.local.php` |
| `http://localhost/ClubPHP/` 找不到網頁 | 確認資料夾在 `C:\xampp\htdocs\`，或改用內建伺服器 |
| 用 `yijun` 不能登入 | 這是一般社員，只能使用查詢功能 |
| 一段時間後要重新登入 | 30 分鐘沒有操作會自動登出 |

## 限制
只供本機使用。officer 目前可以維護所有社團，沒有限制只能管自己的社團。
