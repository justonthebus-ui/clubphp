# 學習筆記：ClubHub 怎麼跑、我學到什麼

這份筆記說明程式的執行流程，以及我從中學到的觀念。安裝步驟和測試帳號請看[專案根目錄的 README](../README.md)。

## 一、程式怎麼跑

### 整體流程

不管點哪一個功能，都是從 `index.php` 進入，再由網址參數決定要做什麼。

```text
瀏覽器
  ↓ 送出網址或表單
index.php          看 area、mode、table，決定要查詢還是異動
  ↓
bootstrap.php      連線資料庫、檢查登入和權限
  ↓
query.php          查詢：執行 SELECT
maintenance.php    異動：檢查規則後新增、修改、刪除
  ↓
MySQL              讀寫資料，並檢查主鍵、外來鍵、CHECK
  ↓
views.php          把結果變成 HTML，送回瀏覽器
```

### 每個檔案負責什麼

| 檔案 | 工作 |
|---|---|
| `../index.php` | 入口，接收網址和表單 |
| `config.example.php` | 連線設定的範本，程式不會讀它 |
| `config.local.php` | 真正使用的連線設定，已列入 `.gitignore` |
| `bootstrap.php` | 資料庫連線、登入、權限、錯誤訊息 |
| `schema.php` | 描述 14 張表的欄位、主鍵和 17 條外來鍵 |
| `query.php` | 首頁總覽和 5 個查詢功能的 SQL |
| `maintenance.php` | 輸入檢查、商業規則、新增、修改、刪除 |
| `views.php` | 產生畫面 |
| `.htaccess` | 讓 Apache 禁止外面直接開啟 `app` 裡的檔案 |

### 例子 1：查詢籃球社的社員

網址是 `?area=query&mode=members&club=C01`。

1. `index.php` 看到 `area=query`，呼叫 `renderQuery()`。
2. `allowedValue()` 確認 `C01` 真的是資料庫裡的社團。
3. `runQuery()` 執行 `members` 和 `officers` 兩段 SQL，把 `C01` 代入 `?`。
4. `resultTable()` 把結果畫成表格。下方可以展開，看實際執行的 SQL。

### 例子 2：新增一場活動

1. 先登入。`login()` 會比對密碼的雜湊值。
2. 送出表單後，`index.php` 檢查 CSRF token 和權限，再呼叫 `saveRecord()`。
3. `transaction()` 開始一筆交易。
4. `validateRecord()` 檢查格式，`checkBusinessRules()` 檢查規則，例如截止日不能晚於活動日期。
5. 先寫入 `Activity`，再依活動類型寫入對應的子型表，例如「社課」寫入 `ClassSession`。
6. 全部成功才 `commit`。只要有一步失敗就 `rollBack`，不會只留下一半的資料。

### 例子 3：刪除一場活動

以比賽 `A002` 為例，按下「刪除」後不會馬上刪掉。

1. `impact()` 檢查 17 條外來鍵，找出有哪些資料連到 `A002`。
2. 畫面會列出影響：1 筆比賽資料和 3 筆報名會一起刪除，但有 2 筆活動掛帳擋住。
3. 因為有 RESTRICT，所以不能刪除，畫面也不會出現「確認刪除」按鈕。
4. 如果沒有資料擋住，勾選確認後才會執行 `deleteRecord()`，而且會在交易裡再檢查一次。

### 為什麼查詢和異動要分開

| | 查詢區 | 異動區 |
|---|---|---|
| 送出方式 | GET，條件會留在網址上 | 用 POST 改資料，內容不放在網址 |
| 登入 | 不用 | 要，而且會檢查角色 |
| 資料庫連線 | `reader` | `writer` |
| 完成後 | 直接顯示結果 | 重新導向，避免重新整理時重複送出 |

## 二、我學到什麼

### 資料庫設計

- **EER 圖可以直接對應到資料表。** 強實體有自己的主鍵；弱實體的主鍵會用到父表的主鍵，例如 `MemberFee` 的主鍵是 `membership_id + semester`。
- **父型和子型可以共用主鍵。** `Activity` 放共同欄位，社課、比賽、出遊、成果發表各自的欄位放在四張子型表。
- **外來鍵可以指回自己的表。** `Membership.mentor_id` 指向另一位社員，用來記錄學長姊關係。
- **刪除規則要依資料的意義決定。**

| 規則 | 效果 | 例子 |
|---|---|---|
| RESTRICT | 還有人在用就不能刪 | 有社費紀錄的社員不能刪除 |
| CASCADE | 跟著一起刪 | 刪除活動，報名紀錄也會刪除 |
| SET NULL | 清空關聯 | 刪除學長姊，學弟妹的 `mentor_id` 變成 NULL |

- **正規化可以減少多餘的欄位。** 不是每筆收支都跟活動有關，所以把關聯拆到 `ActivityFinance`。

- **候選鍵用 UNIQUE 實作。** `Membership` 的主鍵是 `membership_id`，另外規定 `student_id + club_id` 不能重複，所以同一人不會重複加入同一個社團。
- **NULL 代表「還沒有」或「不適用」。** 例如活動還沒舉辦，`attendance` 就是 NULL，不能當成缺席。

### SQL

- **`LEFT JOIN` 會保留對不到的資料。** 沒有學長姊的社員還是會出現在名單上。
- **`LEFT JOIN` 加上 `IS NULL` 可以找出「沒有」的資料。** 未繳社費名單就是這樣查的。
- **條件放在 `ON` 或 `WHERE`，結果會不同。** 行事曆把 `status = '已報名'` 放在 `ON`，沒有人報名的活動才不會消失。

用未繳社費名單來看，重點是這幾行：

```sql
FROM Membership m
LEFT JOIN MemberFee f
  ON f.membership_id = m.membership_id AND f.semester = '115-1'
WHERE m.club_id = 'C01' AND m.status = '在社'
  AND f.membership_id IS NULL
```

1. 先用 `LEFT JOIN` 留下所有社員，不管有沒有繳費。
2. 沒有繳費紀錄的人，`f` 的欄位都會是 NULL。
3. 用 `IS NULL` 篩選，就只剩還沒繳的人。測試資料會查到 M003 李承恩。

「專題成果展」則可以看出 `ON` 和 `WHERE` 的差別。這場活動沒有人報名，行事曆仍然顯示 0 人。如果把 `r.status = '已報名'` 移到 `WHERE`，NULL 不符合條件，這場活動就會從行事曆消失。

### PHP 與交易

- **有些規則需要程式檢查。** 這個專案的外來鍵和 CHECK 沒有處理「名額已滿」、「社團至少要有一位社員」和「學長姊不能形成循環」，所以寫在 `checkBusinessRules()` 和 `keepLastOne()`。
- **Transaction 讓多個步驟一起成功或一起取消。** 新增社團時，社團、第一位社員和社長會一起建立。
- **把表格結構寫成設定，可以少寫很多重複的程式。** 14 張表共用同一套表單和清單，都是讀 `schema.php` 產生的。

- **餘額是推導出來的資料，要保持同步。** `Club.balance` 是收入減支出。查詢比較方便，但收支一有變動就要重算，所以 `refreshBalance()` 和收支異動放在同一筆交易裡。
- **要考慮兩個人同時操作。** 如果只剩一個名額，兩個人可能同時看到「還有位子」。程式用 `GET_LOCK()` 讓異動排隊，再用 `FOR UPDATE` 鎖住正在處理的資料。
- **修改前要確認資料沒有被別人改過。** `lockOriginal()` 會比對打開表單時的內容和目前的內容，不同就要求重新整理，避免蓋掉別人的修改。

### 網站安全

| 做法 | 防止什麼 |
|---|---|
| SQL 用 `?` 帶入參數 | SQL Injection |
| 輸出前用 `h()` 處理 | XSS，也就是輸入的內容被當成網頁程式執行 |
| 表單帶 CSRF token | 別的網站冒用我的登入狀態送出表單 |
| `password_hash()` 和 `password_verify()` | 資料庫外洩時直接看到明碼密碼 |
| 後端檢查角色 | 只靠隱藏按鈕，卻沒有真正擋住操作 |

檢查不只做一次。以「報名截止日不能晚於活動日期」為例，PHP 會先檢查並顯示看得懂的訊息，資料庫的 CHECK 再擋一次。就算有人不透過網頁，直接在 phpMyAdmin 新增資料，資料庫還是會檢查。

## 三、重點整理

| 問題 | 簡短回答 |
|---|---|
| 為什麼 `Officer` 是弱實體？ | 幹部要依附社團才有意義，主鍵包含 `club_id` |
| 為什麼不把四種活動放在同一張表？ | 每種活動的專屬欄位不同，放在一起會有很多 NULL |
| 為什麼收支不能直接存 `activity_id`？ | 可以存，但很多會是 NULL；這裡依 BCNF 拆成 `ActivityFinance` |
| 為什麼密碼不能用解密的方式檢查？ | 雜湊不能還原，只能用 `password_verify()` 比對 |
| 為什麼需要 Transaction？ | 避免只完成一半，例如有活動卻沒有子型資料 |

## 四、目前的限制

- 只能在本機使用。
- `officer` 可以維護所有社團，還沒有限制只能管自己的社團。
- 設定檔分成 `reader` 和 `writer`，但預設都是 `root`。執行 `setup_accounts.sql` 並修改 `config.local.php` 後，才會真正分開權限。
- `.htaccess` 只對 Apache 有效，用 PHP 內建伺服器執行時沒有作用。

## 五、之後可以改進的地方

- 讓 `officer` 只能維護自己擔任幹部的社團。
- 有人取消報名時，自動通知或遞補候補的人。
- 讓一般社員登入後，可以自己報名活動和查看繳費狀況。
- 記錄每次異動是誰做的、改了什麼。
