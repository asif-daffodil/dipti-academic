# Sample Survey — DIPTI Academic Automation

> **Privacy & Location Note:** All findings below were extracted read-only via Python inspection scripts from the 4 real sample files located in the parent directory (`../`, intended to live under git-ignored `docs/samples/`). **No student names, phone numbers, or email addresses are reproduced here.**

---

## 1. Files Inspected

| File                                        | Format           | Scope                                                                                 |
| :------------------------------------------ | :--------------- | :------------------------------------------------------------------------------------ |
| `(2nd Semester) 91st Batch Attendance.xlsx` | XLSX (47 sheets) | Batch 91 (plus 89/90 carryover & follow-up sheets) across multiple programs           |
| `result-sheet.xlsx`                         | XLSX (29 sheets) | Batch 65 & 66 subject sheets, 1st-semester & final tabulations (`legacy-2019` scheme) |
| `Node JS.-Tabulation docx.docx`             | DOCX (1 table)   | Batch 88, 2nd Semester Final (`2026-component` 8-component scheme)                    |
| `REACT-mid-term-Tabulation .docx`           | DOCX (1 table)   | Batch 91, 1st Semester Mid-Term (`2026-component` mid-term only)                      |

---

## 2. `(2nd Semester) 91st Batch Attendance.xlsx` (47 Sheets)

### 2.1 Layout Variants & Header Positions

Across the 47 sheets, there are **6 structural header variants** (plus critical column-order mismatches between headers and actual data rows):

1. **Standard Grid — Header Row 12 (`B=Student Name, C=ID`) — 27 sheets**
    - Sheets: `Machine Learning - M`, `Deep Learning - M`, `Django`, `NLP - M`, `Big Data- M`, `Time Series - M`, `Machine Learning - E`, `Time Series - E`, `NodeJs`, `Follow Up NodeJs`, `Data Mining - E`, `Deep Learning - E`, `Follow UP Deep Learning - E`, `Mongodb`, `Design Materials`, `Max-E`, `Video Editing-E`, `Linux-M`, `NLP- M`, `Linux-E`, `AutoCAD-E`, `Sketch-A`, `CCNA-M`, `CCNA-E`, `Ethical Hacking-M`, `Ethical Hacking-E`, `Digital Forensics & Risk Manage`.
    - **Metadata block (Rows 2–6):**
        - Left block (`B2:C6`): `Teacher's Name` (`B2`), `Course` (`B3`, often comma-separated e.g. `PGD-DDSMLP ,DDSMLP, DSEP`), `Subject` (`B4`), `Batch` (`B5`, e.g. `91th BATCH`, `90th BATCH`, or `89, 90, 91th BATCH`), `Teacher Sign` (`B6`).
        - Right block (`H2:H5` or `I2:I5`): `Shift` (mixed case: `AFTERNOON`, `Afternoon`, `EVENING`, `Evening`), `Course Duration`, `Class Duration`, `Start Date`.
        - Status summary block: `O2` or `P2` (`Student Status`).
    - **Row 8–9:** `B9` holds class schedule string; `H8`/`I8` holds `Regular Class Attendance`; `H9..` hold session dates (mixed Excel `datetime` objects and free-text strings). `Total Classes` and `Attendance Marks` labels appear in Row 8 (e.g., `AB8`/`AC8`, `AA8`/`AB8`, `AK8`/`AL8`, `X8`/`Y8`, `V8`/`W8`, `Q8`/`R8`, `AF8`/`AG8`, `T8`/`U8`, `AO8`/`AP8`).
    - **Header Row 12:** `A12=SL`, `B12=Student Name`, `C12=ID`, `D12=Cell no`, `E12=Email`, `F12=Class Status`, `G12=Accounts Status`, `H12..` = session numbers (`1`, `2`, `3`...), followed by `Class Status`, total, and marks columns.
    - **CRITICAL Header-vs-Data Inversion Anomaly:**
        - In **20 of these 27 sheets**, row 12 labels `B12=Student Name` and `C12=ID`, **yet data rows (Row 14+) actually put `Student ID` in Column `B` and `Student Name` in Column `C`**!
        - Only **6 sheets** (`Big Data- M`, `Time Series - M`, `NodeJs`, `Follow Up NodeJs`, `Mongodb`, `Digital Forensics & Risk Manage`) actually put `Name` in `B` and `ID` in `C` as labeled.
        - **`NLP - M` mid-sheet horizontal shift anomaly:** Row 12 labels `B=Student Name, C=ID`; data puts `ID` before `Name` on every row, with Row 14 and Rows 24, 26–42 at `A=SL, B=ID, C=Name, D=Cell`, while **Rows 15–22 and Row 25 shift 1 column right (`A` blank, `B=SL, C=ID, D=Name`)**.

2. **Swapped Header Grid — Header Row 12 (`B=ID, C=Student Name`) — 9 sheets**
    - Sheets: ` SEO- A`, `Follow UP SEO- A `, `SEM- A`, `Follow Up SEM- A`, `Digital Entrepreneurship Strate`, `SOM-E`, `GD-E.`, ` GD-A`, `Adv Excel & Power BI`. (Note leading/trailing spaces in sheet names `' SEO- A'`, `'Follow UP SEO- A '`, `' GD-A'`, `'GD-E.'`.)
    - **Metadata position variants:** `SEO- A`, `Follow UP SEO- A `, `SEM- A`, and `Follow Up SEM- A` shift right-side metadata up to Row 1 (`G1=Shift`, `N1=Student Status`, `G2=Course Duration`, `G3=Class Duration`, `G4=Start Date`). `GD-E.`, `GD-A`, `Digital Entrepreneurship Strate`, `SOM-E`, `Adv Excel & Power BI` keep `H2`/`O2` or `P2`.
    - Data columns match the header (`B=ID, C=Student Name`).
    - In `SEO- A`, `Follow UP SEO- A `, `SEM- A`, `Follow Up SEM- A`: `Class Status` repeats at `Q12` / `O12`, and `R12` / `P12` / `S12` / `Q12` hold numeric column maxes (`29`, `7`) on Row 12 (`Total Classes` / `Attendance Marks` label sits in Row 8).
    - Header spelling variant: `GD-E.` and ` GD-A` spell `Attendence Mark` in `AH8`.

3. **Shifted Column Variant (`React- A`) — Header Row 12 — 1 sheet**
    - Metadata sits at `G2..G5`, `K2`, and `C5` says `91st BATCH` (vs `91th BATCH` elsewhere).
    - **Header Row 12:** `A12=SL`, `B12=ID`, `C12=Student Name`, `D12=Cell no`, `E12=Email`, `F12=Comments`, `G12=Class Status` (no `Accounts Status` column!).
    - Session numbers begin in Column **`I`** instead of `H`.

4. **Header Row 10 Layout (`Penetration -E`, `Networking -E`) — 2 sheets**
    - Metadata right block shifts far right to `R2:R5` and `X2=Student Status`.
    - **Header Row 10:** `A10=SL`, `B10=Student Name`, `C10=ID`, `D10=Cell no`, `E10=Email`, `F10=Class Status`, `G10=Accounts Status`, `H10..` = session numbers.
    - **Data starts at Row 12** (program divider at Row 11), and data columns again invert `B=ID, C=Name` despite `B10=Student Name, C10=ID`.
    - **Session numbering gap:** Session headers skip `17` (`1..16, 18..24`).

5. **Dedicated Follow-Up Remarks Sheets — Header Row 2 — 5 sheets**
    - Sheets: `Follow Up Deep Learning - M`, `Follow UP Django`, `Follow Up NLP - M`, `Follow up Big Data- M`, `Follow Up  Machine Learning - E` (double space in name).
    - **Row 1:** Call dates in `E1..`.
    - **Row 2 Header:** `A2=SL`, `B2=Student ID`, `C2=Students Name`, `D2=Contact Number`, `E2..=Remarks` (`E`–`G` or `E`–`I`).

6. **Headerless / Stub Follow-Up Sheets — 3 sheets**
    - `Follow Up MongoDB`: No header row; Row 3 `E3='15-11-26'`; Row 4+ has `B=Name, C=ID, D=Phone, E=Remarks` (`E5` has numeric `2.0`).
    - `Follow Up Max-E`: No header row; Row 3 has dates (`E3='27/9/26'`, `F3=datetime`); Row 4+ has `B=ID, C=Name, D=Phone, E+=Remarks`.
    - `Follow up Penetration -E`: Effectively empty stub with only 1 populated cell (`B1='ACS: Accoutunts Departmen'`).

_(Note: 5 other `Follow Up*` sheets — `Follow Up NodeJs`, `Follow UP Deep Learning - E`, `Follow UP SEO- A `, `Follow Up SEM- A` — actually clone the full attendance grid of their parent subject rather than using a follow-up format. In `Follow UP Deep Learning - E`, session columns `H12`/`I12` (`1`, `2`) are missing/blank and headers start at `J12=3.0`.)_

### 2.2 Attendance Encodings & Formula Variations

- **Binary (`0` / `1`):** Used in ML/DL/Django/NLP/Linux/CCNA/Ethical Hacking/Forensics/Penetration/Sketch.
- **Fractional (`0.25`, `0.5`, `1`):** Appears in `Machine Learning - M`, `Deep Learning - M`, `Django`, `NLP - M`, `Big Data- M`, `Time Series - M`.
- **Double-weight / 2-hour units (`0` / `1` / `2`):** Appears in `NodeJs`, `Follow Up NodeJs`, `Mongodb`, `SEO- A`, `SEM- A`, `Max-E`, `Video Editing-E`, `Digital Entrepreneurship Strate`, `React- A`, `GD-E.`, `AutoCAD-E`.
- **Unpopulated / template attendance grids:** `Deep Learning - E`, `Follow UP Deep Learning - E`, `NLP- M`, `Networking -E` have no filled session cells yet.
- **Total & Attendance Marks formulas found across sheets:**
    - Direct division: `=AB14/7`, `=AB14/9 * 7`, `=AA14/17*7`, `=X14/8`, `=Q14/8`, `=AK14/11`, `=AM14/14`, `=R14/24`, `=Z14/24`, `=P14/24`, `=S14/26`, `=AG15/10`, `=AB14/20`, `=U14/...`.
    - Rounded to 7: `=ROUND((R14*7)/18,0)`, `=ROUND((Z14*7)/34,0)`, `=ROUND((AG40*7)/48,0)`.
    - Header-referenced ratio: `=(AD14/AD12)*7` (`Max-E`), `=(AC14/AC12)*7` (`Video Editing-E`).
    - **Broken / anomalous formulas:**
        - `Time Series - E`: `=V14/5 * 7` produces attendance marks **above 7** (`11.2`, `9.8`) on 7 student rows.
        - `Adv Excel & Power BI`: `=AVERAGE(AL14/29%)` divides by `29%` (`0.29`).
        - `Machine Learning - E`, `Data Mining - E`, `AutoCAD-E`: wraps division in `AVERAGE(...)` (`=AVERAGE(X27/8)`, `=AVERAGE(Q19/8)`, `=AVERAGE(AB14/20)`).
        - `Max-E` and `Video Editing-E`: copy-paste relative denominator bug (`=(AD18/AD16)*7`, `=(AC24/AC19)*7`, `=(AC31/AC26)*7`, `=(AC33/AC28)*7`) dividing by another student's row instead of the max-classes row `12`.
        - `GD-E.` and ` GD-A`: rows 40 / 20 compute total using `=SUM(F40:N40)` / `=SUM(F20:N20)` (starting in `Class Status` col `F`!), and `GD-E.` row 33 has `=AVERAGE(AH15:AH32)` in the attendance mark cell.
        - `Linux-E`: Row 22 sums `=SUM(H22:R22)` instead of `=SUM(H22:V22)`.
        - `Machine Learning - M` / `NLP - M`: inconsistent `SUM` end columns within the same sheet (`H:P` vs `H:Z`, `H:M` vs `H:Z`).
        - Literal integers hardcoded in total/mark cells on some rows (e.g., `5`, `6`, `9`, `14`, `33`).

### 2.3 Student IDs, Phones, Emails, Statuses & Structural Anomalies

- **Program Divider Rows inside student tables:** Rows like `PGDDSMLP`, `DDSMLP`, `DSEP`, `DFSWDM`, `DSADM`, `DM-SHORT`, `DAIED`, `D3D`, `D3D - 90`, `DAIED - 89`, `VEBT-36`, `BTEB`, `BTEB-33`, `Short`, `89th DGD`, `COABT`, `PGDCSII`, `DCSII`, `DHNC`, `DHNC-87/88/89/91`, `CCNA`, `91th Batch / 90th Batch / 89th Batch`, `DROP/HOLD`, and `Total Student=` split students vertically inside a single sheet.
- **Student ID Prefixes Observed:**
    - Standard `PROGRAM-YYBBBB-SS`: `PGDDSMLP`, `DDSMLP`, `DSEP`, `DSADM`, `DMSEO`, `DFSWDM`, `DAIED`, `D3D`, `DGDF`, `ADEX`, `DSAR`, `DCSII`, `PGDCSII`, `DIIC`, `SOM`, `DGD`.
    - Batch-transfer / bridging prefixes (`*BT-*`): `COABT`, `BACBT`, `WDDBT` (and sheet divider `VEBT-36`).
- **Phone Number Anomalies:**
    - Only `123` cells are clean `01XXXXXXXXX` strings.
    - `591` cells are stored as Excel numeric floats of 10 digits missing the leading zero (e.g., `17XXXXXXXX.0`), plus `1` 9-digit float and `5` 11-digit floats.
    - `1` multi-line cell containing two numbers separated by `\n`.
    - `45` non-standard string lengths (`10`–`22` chars — `+880` country code, spaces, hyphens, or dual numbers).
- **Email Column Anomalies:**
    - Only `63` entries match `local@domain.tld`.
    - `41` entries are payment-hold warnings (`Do not present this before clearing...` with line breaks).
    - `20` entries are 10-digit numeric floats (phone numbers placed in the Email column).
    - Remaining entries are attendance mode (`Online`, `Offline`), transfer notes (`Tr 92nd Batch...`), status notes (`Course Hold`, `Outside Dhaka`, `Next Class`, `Sick`, `Not Recieve`, `Swithch Off`, `Oparetion`, `h`).
- **Class Status & Accounts Status Values:**
    - Mixed English & Banglish free text: `Online`, `Physical`, `Online Class`, `One to One`, `Drop`, `Drop Out`, `Drop, Continue with 92nd Batch`, `Drop(Family Problem)`, `Drop(Busy with anothers work)`, `Drop, Officical TIming Problem`, `BT to 92 batch`, `Tr to evening Batch`, `Tr to 92nd batch /Online`, `TRs to 92 batch`, `Trs to 92`, `TR To PGDCSII 91`, `Complete the Course`, `Class Stop Due to Payment Issues`, `Dues Follow Up`, `Payments Dues, Please Send him to Student Affairs`, `Do not present this before clearing the dues.`, `OutSide Dhaka`, `continue korbe na`, `ekhon continue korbe na`, `dhakar baire ache tai course korbe na`, plus numeric `1,`, `2,`.
- **Copy-Pasted Sheet Metadata & Trailing Empty Rows:**
    - `Big Data- M` and `Time Series - M` still list `Subject: NLP` in `C4`; `Mongodb` lists `Subject: NodeJs`; `React- A` lists `Subject: WEB DESIGN`; `Follow UP SEO- A ` and `Follow Up SEM- A` list `Subject: SMM & CM`; `Networking -E` has `Subject: None`.
    - 41 of 47 sheets have `947`–`1049` allocated rows when actual data ends between rows `6` and `88` (~950 trailing formatted empty rows).
    - Signatory footer rows (`Executive Director`, `Assistant Director (Academic)`) and a multi-line accounting note (`Note: Every Faculty must submit...`) sit inside the grid below `Total Student=`.

---

## 3. `result-sheet.xlsx` (29 Sheets — `legacy-2019` Scheme)

### 3.1 Sheet Types

- **Weighted Subject Sheets (19 sheets):** `BAC`, `Web Des`, `Java script`, `Bootstrap`, `Oracle`, `A+`, `NF`, `Web Dev`, `CMS`, `Graphic design`, `JAVA`, `Android Apps`, `CCNA`, `Linux`, `Server 12`, `C#.net`, `SQL Server`, `Asp.Net`, `MVC`.
- **Project-Only Sheets (2 sheets):** `Project -DWEC`, `Project -DSE (JAVA TRACK)`.
- **1st Semester Tabulations (4 sheets):** `1st Semister Result-DWEC & CWEC` (note typo `Semister`), `1st Semester Result-DSE (J)`, `1st Semester Result-DHNE & CHNE`, `1st Semester Result-DSE (M)` (Batch 65).
- **Final Tabulations (4 sheets):** `Final Result-DSE (J)`, `Final Result-DWEC, CWEC`, `Final Result-DHNE, CHNE`, `Final Result-DSE (M)` (Batch 65).

### 3.2 Header Positions & Coursework Component Variants

All sheets allocate ~982–1048 rows (actual student data ends at rows `23`–`73`, followed by signatory footers `Asif Mohammed Abir / Lecturer / DIPTI`, `Course Coordinator`, etc.).

1. **Title & Date Rows:**
    - Titles sit in Rows `1`–`3` starting in `B`, `C`, `D`, or `E`.
    - `Start Date` / `End Date` / `Result Published` sit in Rows `4`–`6` (`BAC`, `Java script`, `Bootstrap`, `CMS`, `Graphic design`, `1st/Final` tabulations) or Rows `5`–`7` (`Web Des`, `Oracle`, `A+`, `NF`, `Web Dev`, `JAVA`, `Android Apps`, `CCNA`, `Linux`, `Server 12`, `C#.net`, `SQL Server`, `Asp.Net`, `MVC`).
2. **Table Header / Max Marks / Student Start Rows:**
    - **3-component CW (Attendance + Mid Term + Viva) -> `F=CW_pct, G=CW_35%, H=Final, I=Practical/Assignment, J=SE_sum, K=SE_65%, L=Total, M=Grade`:**
        - `BAC` (44+10+20=74), `Web Des` (32+20+10=62), `CMS` (32+10+20=62), `Graphic design` (32+10+20=62): Headers R8–R9, Max R10, `Student ID` R11, Data R12+.
        - `Web Dev` (32+10+20=62): **Shifted down 1 row** — Headers R9–R10, Max R11, `Student ID` R12, Data R13+.
    - **2-component CW (Attendance + Viva) -> `E=CW_pct, F=CW_35%, G=Final, H=Assignment/Practical, I=SE_sum, J=SE_65%, K=Total, L=Grade`:**
        - `Java script` (10+10=20), `Bootstrap` (12+10=22): **Shifted up 1 row** — Headers R7–R8, Max R9, `Student ID` R10, Data R11+.
        - `Oracle` (10+10=20), `A+` (28+20=48), `NF` (32+20=52), `JAVA` (34+20=54), `Android Apps` (14+20=34), `CCNA` (24+20=44), `Linux` (24+20=44, _buggy divisor 49_), `Server 12` (10+20=30, _buggy divisor 34_), `SQL Server` (24+20=44): Headers R8–R9, Max R10, `Student ID` R11, Data R12+.
    - **1-component CW (Attendance only) -> `D=CW_pct, E=CW_35%, F=Final, G=Assignment, H=SE_sum, I=SE_65%, J=Total, K=Grade`:**
        - `C#.net` (6), `Asp.Net` (12), `MVC` (12): Headers R8, Max R10, `Student ID` R11, Data R12+.
    - **Project-Only Sheets:**
        - `Project -DWEC`, `Project -DSE (JAVA TRACK)`: Header R6 (`C=Total in 100, D=Grade`), Max R8, `Student ID` R9, Data R10+.
    - **Tabulation Sheets:**
        - Headers R8–R9, Data R10+ (`1st Semister Result-DWEC & CWEC`, `1st Semester Result-DSE (J)`, `1st Semester Result-DSE (M)`, `Final Result-DSE (J)`, `Final Result-DWEC, CWEC`, `Final Result-DSE (M)`).
        - `1st Semester Result-DHNE & CHNE` & `Final Result-DHNE, CHNE`: **Shifted down 1 row** — Headers R9–R10, Data R11+.

### 3.3 Legacy Rounding, Grading & Formula Anomalies

- **Subject Calculation Steps:**
    1. `CW_pct = ROUND(SUM(cw_components) * 100 / cw_max, 0)`
    2. `CW_35 = ROUND((CW_pct / 100) * 35, 0)`
    3. `SE_sum = final_exam + assignment_or_practical` (50 + 50 = 100)
    4. `SE_65 = ROUND((SE_sum / 100) * 65, 0)`
    5. `Total = CW_35 + SE_65`
    6. Grade: `IF(CW_35 < 20, "Fail", IF(SE_65 < 30, "Fail", ... >=90 A+, >=80 A, >=70 B+, >=60 B, >=50 C+, >=40 C))` _(missing final `"Fail"` else-branch on all 19 weighted sheets; Project sheets include `"Fail"` else-branch)_.
- **Overall Tabulation Steps:**
    - `Grand Total` = sum of subject totals; `Average = SUM(Grand_Total * 100 / (n * 100))`.
    - Overall grade checks `OR(subject_grade = "FAIL", ...)` then `>=89.5 A+`, `>=80 A`, `>=70 B+`, `>=60 B`, `>=50 C+`, `>=40 C`, `<40 Fail`.
- **Formula Bugs & Discrepancies Found in `result-sheet.xlsx`:**
    1. **CW `<15` vs `<20` inconsistency:** `Android Apps` uses `F<R><15` on some rows and `F<R><20` on other rows in the same sheet. `Final Result-DSE (J)` uses `<15` for `JAVA` (`W<R><15`) and `Android Apps` (`AA<R><15`), while the `JAVA` sheet itself uses `F<R><20`. `Final Result-DSE (M)` uses `<15` for `Asp.Net` (`W<R><15`), `C#.Net` (`AA<R><15`), and `MVC` (`AE<R><15`), whereas the individual `C#.net`, `Asp.Net`, and `MVC` sheets use `<20`.
    2. **Tabulation header label mismatches:** `1st Semister Result-DWEC & CWEC` labels `Web Design`, `Java Script`, `Bootstrap` as `CW 25% | SE 75%`; `Final Result-DSE (J)` labels `Bootstrap` as `CW 25% | SE 75%` and `Java` as `CW 35% | SE 75%`; `Final Result-DSE (M)` labels `SQL Server` as `CW 25% | SE 75%` and `Asp.net` as `CW 35% | SE 75%`. Yet all underlying cells compute `35% / 65%`.
    3. **Overall `FAIL` formula defects:**
        - `Final Result-DWEC, CWEC` Col `AI`: typo `R<R>="FVIL"` (Bootstrap failure ignored).
        - `Final Result-DSE (J)` Col `AI`: `R<R>` (Bootstrap) omitted completely from `OR(...)`.
        - `Final Result-DHNE, CHNE` Col `AC`: includes `AB<R><33` inside `OR(...)` alongside subject fail checks.
        - `Final Result-DSE (M)` Col `AK`: `AD<R><33` instead of `AD<R>="FAIL"` (comparing grade string `"Fail"`/`"A+"` to `33`).
    4. **Divisor & Copy-Paste Bugs:**
        - `Linux` (`E10` & formulas): max `24 + 20 = 44`, divides by `49`.
        - `Server 12` (`E10` & formulas): max `10 + 20 = 30`, divides by `34`.
        - `SQL Server` Row 13 (`I13`): `=G13+I12` adds previous student's `SE_sum` (`83`), yielding total `54` for a `0`-mark `ENA` student.
        - `C#.net`, `Asp.Net`, `MVC` Row 13+: shifted/copy-pasted formulas (`=ROUND((SUM(C13:D13)*100/54),0)` in `E`, `=G13+H13` in `I`, `=ROUND((I13/100)*65,0)` in `J`), reading wrong columns.
    5. **Title Copy-Paste Anomaly:** `Graphic design` R3 says `66th Batch - CMS`; `SQL Server` R2 says `DSE & Short Course (JAVA Track)`.

### 3.4 Status Codes & Student ID Anomalies

- **Status codes found in Status column / summary legends:** `ENA` (Exam not attend), `DO` (Drop out), `BT` (Batch transfer), `VNA` (Viva not attend), `PNS` (Project not submit), `MG` (Mark Grace). (`ANS` appears in project rules.)
- **Student ID Anomalies:**
    - Track suffix: `DSE-190666-01(J)`, `DSE-190365-02(M)`, `DSE-190365-01(J)`, `DSE-181264-14(J)` (carryover from Batch 64).
    - Whitespace before track suffix: `DSE-190666-06 (J)`.
    - Legacy 2006-era ID: `06-0614M-07` (`BAC` row 64).
    - Non-patterned string ID: `BTEBHN` (`A+` row 19).

---

## 4. DOCX Tabulation Files (`2026-component` Scheme)

### 4.1 `Node JS.-Tabulation docx.docx` (Final Tabulation)

- **Metadata Paragraphs:**
    - `P1`: `Daffodil International Professional Training Institute`
    - `P2`: `2nd Semester (Final)`
    - `P3`: `Batch: 88`
    - `P4`: `Subject: Node JS`
    - `P5`: `Date: 13th January, 2026`
    - `P6`: `NAME: ...` (Teacher name; note label is `NAME:` instead of `TEACHER NAME:`)
- **Table (`7 rows x 12 cols`):**
    - Row 0 (Headers): `SL NO | STUDENT ID | STUDENT NAME | ATTENDANCE / MARKS | MID TERM MARKS | VIVA / MARKS | ASSIGNMENT / MARKS | PRESENTATION MARKS | QUIZ / MARKS | FINAL / MARKS | PRACTICAL MARKS | Total Marks`
    - Row 1 (`MARKS ON`): `7 | 20 | 5 | 8 | 10 | 10 | 25 | 15 | 100`
    - Row 2 (`PASS ON`): `40` across every component column and `Total Marks` (40%).
    - Rows 3–6: 4 students (`DFSDMERN-241288-01..04`), integer marks totaling `90`.

### 4.2 `REACT-mid-term-Tabulation .docx` (Mid-Term Only)

- **Metadata Paragraphs:**
    - `P1`: `Daffodil International Professional Training Institute`
    - `P2`: `1st Semester (Mid)`
    - `P3`: `Batch: 91`
    - `P4`: `Subject: REACT`
    - `P5`: `Date: 10th January, 2026`
    - `P6`: `TEACHER NAME: ...`
- **Table (`18 rows x 4 cols`):**
    - Row 0 (Headers): `SL NO | STUDENT ID | STUDENT NAME | MID TERM MARKS`
    - Row 1 (`MARKS ON`): `20` (no `PASS ON` row).
    - Rows 2–17: 16 mixed-program students (`DSEP-250991-01..12` and `DFSWDM-250991-01..04`).
    - **Mark / Absence Encoding:** Integer numeric marks (`12`, `14`, `15`, `16`, `18`) or string `'A'` (Absent).
