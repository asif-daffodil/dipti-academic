# Legacy Discrepancies — `result-sheet.xlsx` & Tabulation Templates

Before locking final production grading rules and publishing results/transcripts, please confirm which behavior you want the grading engine to keep for each discrepancy found in `result-sheet.xlsx` (and `Node JS.-Tabulation docx.docx`).

> **Note:** No student names or personal contact details appear here; examples cite only sheet/cell coordinates and anonymized Student IDs.

---

## 1. Missing `"Fail"` Else-Branch in Subject Grade Formulas

- **Where:** All 19 weighted subject sheets (`BAC`, `Web Des`, `Java script`, `Bootstrap`, `Oracle`, `A+`, `NF`, `Web Dev`, `CMS`, `Graphic design`, `JAVA`, `Android Apps`, `CCNA`, `Linux`, `Server 12`, `SQL Server`, `C#.net`, `Asp.Net`, `MVC`) and the subject columns in all 8 `1st Semester Result-*` / `Final Result-*` sheets.
- **Sheet Formula:**
  `=IF(F12<20,"Fail",IF(J12<30,"Fail",IF(K12>=90,"A+",IF(K12>=80,"A",IF(K12>=70,"B+",IF(K12>=60,"B",IF(K12>=50,"C+",IF(K12>=40,"C"))))))))`
- **Issue:** There is no fallback `"Fail"` after the `>=40 -> "C"` branch; if `CW` and `SE` minimums were lowered or removed, Excel would return boolean `FALSE` for totals `< 40`. Meanwhile, `Project -DWEC` and `Project -DSE (JAVA TRACK)` **do** include `"Fail"` as the else-branch.
- **Engine Behavior & Question 1:** `SubjectResultCalculator` currently falls back to `fail_grade` (`"Fail"`) for scores below `40`. **Confirm you want to keep `"Fail"` as the fallback below `"C"` (`< 40`).**

---

## 2. Subject `A+` Cutoff (`>= 90`) vs. Overall `A+` Cutoff (`>= 89.5`)

- **Where:**
    - Individual subject sheets and subject grade columns: require `>= 90` for `A+`.
    - Overall `Final Result-*` sheets (`Final Result-DSE (J)`, `Final Result-DWEC, CWEC`, `Final Result-DHNE, CHNE`, `Final Result-DSE (M)`): award `A+` from `>= 89.5`.
    - **Real rows affected in `'Final Result-DSE (J)'`:** Rows 18 (`DSE-190666-10(J)`: avg `89.75` -> `A+`), 19 (`DSE-190666-11(J)`: avg `89.5` -> `A+`), and 24 (`DSE-181264-14(J)`: avg `89.625` -> `A+`), whereas `'Final Result-DWEC, CWEC'` Row 11 (`DWEC-190666-03`: avg `89.0`) receives `A`.
- **Engine Behavior & Question 2:** `OverallResultCalculator` configures `aplus_cutoff` independently from subject `grade_bands` (`89.5` on `legacy-2019` overall vs `90` on subject). **Confirm keeping `>= 90` for subjects and `>= 89.5` for overall results (and confirm whether `2026-component` overall `A+` should be `89.5` or `90.0`).**

---

## 3. Header Labels (`25% / 75%`, `35% / 75%`) vs. Actual Cached Weights (`35% / 65%`)

- **Where:**
    - `1st Semister Result-DWEC & CWEC` Row 9 labels `Web Design`, `Java Script`, and `Bootstrap` as `CW 25% | SE 75%`.
    - `Final Result-DWEC, CWEC` Row 9 labels `Web Design`, `Java Script`, `Bootstrap`, `Web Dev`, `CMS`, and `Graphic design` as `CW 25% | SE 75%`.
    - `Final Result-DSE (J)` Row 9 labels `Bootstrap` as `CW 25% | SE 75%` and `Java` as `CW 35% | SE 75%` (sums to 110%).
    - `Final Result-DSE (M)` Row 9 labels `SQL Server` as `CW 25% | SE 75%` and `Asp.net` as `CW 35% | SE 75%`.
- **Issue:** Every underlying subject sheet (`Bootstrap`, `Web Des`, `Java script`, `JAVA`, `Web Dev`, `CMS`, `Graphic design`, `SQL Server`, `Asp.Net`) and every cached value linked into those tabulation sheets actually computes **`35% / 65%`**!
- **Impact if `Bootstrap` is switched to `25% / 75%`:** In `'Final Result-DSE (J)'`, if `Bootstrap` used `25/75` while keeping `CW < 20` as the pass rule, student `DSE-190666-04(J)` (Row 12) would score `CW = 17, SE = 71, Total = 88` instead of `24 + 61 = 85`, **failing Bootstrap (`17 < 20`) and flipping their overall result from `A+` (`90.25`) to `FAIL`**!
- **Engine Behavior & Question 3:** Both `legacy-2019` (`bootstrap-35-65` matching cached sheet totals) and `legacy-2019-bootstrap-25-75` (`25/75`) are seeded. **Confirm whether production Bootstrap offerings should use `35/65` (matching cached results) or `25/75` (and if `25/75`, what CW pass threshold applies instead of `< 20`, e.g., `< 14` or `< 15`).**

---

## 4. Inconsistent `CW < 15` vs. `CW < 20` Thresholds Inside `Android Apps`, `JAVA`, and Microsoft Sheets

- **Where:**
    - `Android Apps` Col `L` uses `F<R><20` on Rows 12–24 (`DSE-190666-*`) and `F<R><15` on Row 26 (`DSE-181264-14(J)`) inside the **same sheet**.
    - `JAVA` sheet Col `L` uses `F<R><20` across all rows, whereas `Final Result-DSE (J)` Col `Z` (`Java`) and Col `AD` (`Android Apps`) both use `< 15` (`W<R><15`, `AA<R><15`).
    - `C#.net`, `Asp.Net`, `MVC` sheets use `< 20`, whereas `Final Result-DSE (M)` uses `< 15` (`W<R><15`, `AA<R><15`, `AE<R><15`).
- **Impact in `result-sheet.xlsx`:** Zero students in Batch 65/66 scored in `15 <= CW < 20` on those sheets, so cached grades match under both rules.
- **Engine Behavior & Question 4:** `legacy-2019-java-android` enforces `CW < 15` uniformly per `project.md`. **Confirm whether `CW < 15` should apply uniformly to all Java/Android (and Microsoft `C#/Asp.Net/MVC`) offerings.**

---

## 5. Overall `FAIL` Check Typos & Omissions in `Final Result-*`

- **Where:**
    - `Final Result-DWEC, CWEC` Col `AI`: `OR(..., R10="FVIL", ...)` — typo `"FVIL"` ignores failing `Bootstrap`.
    - `Final Result-DSE (J)` Col `AI`: `R10` (`Bootstrap`) is omitted completely from `OR(...)`.
    - `Final Result-DHNE, CHNE` Col `AC`: includes `AB11<33` inside `OR(...)` alongside subject fail checks.
    - `Final Result-DSE (M)` Col `AK`: `AD10<33` compares string grade (`"A+"`/`"Fail"`) to `33` instead of `AD10="FAIL"`.
- **Impact in `result-sheet.xlsx`:** In `Final Result-DSE (J)` and `Final Result-DWEC, CWEC`, every student who failed `Bootstrap` also failed other subjects, so cached `AI` values still show `FAIL`.
- **Engine Behavior & Question 5:** `OverallResultCalculator` checks **every** non-excluded subject (`any_fail_forces_fail: true`). **Confirm we should NOT replicate those spreadsheet formula typos/omissions.**

---

## 6. Copy-Paste & Divisor Bugs Outside the 5 Golden Tabs

- **`Linux` (`E10` & formulas):** Attendance max `24` + Viva max `20` = `44`, yet `E10` and formulas divide by `49` (`*100/49`), lowering totals by 3–4 marks (`94 -> 90`, `84 -> 81`, `95 -> 92`).
- **`Server 12` (`E10` & formulas):** Attendance max `10` + Viva max `20` = `30`, yet `E10` and formulas divide by `34` (`*100/34`), lowering totals by 4 marks (`94 -> 90`, `88 -> 84`, `96 -> 92`).
- **`SQL Server` Row 13 (`I13`):** `=G13+I12` adds previous student's `SE_sum` (`83`) to an `ENA` student with `0` marks, producing `Total = 54` instead of `0` (also distorting `Final Result-DSE (M)` Row 11 `Grand Total = 54`).
- **`C#.net`, `Asp.Net`, `MVC` Row 13+:** Copy-pasted 2-component formulas (`SUM(C13:D13)*100/54`, `G13+H13`, `I13/100*65`) point to shifted columns on `ENA` rows.
- **Question 6:** **Confirm we never replicate these copy-paste/divisor bugs in the grading engine.**

---

## 7. `2026-component` (`Node JS.-Tabulation docx.docx`) `PASS ON = 40` Header Row

- **Where:** Table Row 2 prints `40` under all 8 component columns (`Attendance` max `7`, `Mid` max `20`, ..., `Practical` max `15`) and under `Total Marks` (`100`).
- **Question 7:** Per `project.md` (`pass 40`), `2026-component` currently enforces `min_total: 40` on the total out of `100` (with no per-component 40% minimum). **Confirm whether `2026-component` only requires `Total >= 40`, or if individual components also enforce a 40% minimum.**
