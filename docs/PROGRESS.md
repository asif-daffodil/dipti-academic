# Progress Log — DIPTI Academic Automation

## Done

- **Sample Survey & Legacy Decisions:**
    - [docs/SAMPLE-SURVEY.md](SAMPLE-SURVEY.md): Complete read-only audit of all 4 sample files without copying PII.
    - [docs/LEGACY-DISCREPANCIES.md](LEGACY-DISCREPANCIES.md): Cataloged 7 formula/threshold/header discrepancies across `result-sheet.xlsx` and `Node JS.-Tabulation docx.docx`.
    - [docs/TRANSCRIPT-VISUAL-CHECKLIST.md](TRANSCRIPT-VISUAL-CHECKLIST.md): Official transcript PDF visual QA checklist and Dompdf/Unicode Bangla shaping documentation.
- **Milestone 1 — Foundation, RBAC, Audit & Roster Import:**
    - Migrations, models, factories, and 100% synthetic seeders (`AssessmentSchemeSeeder`, `UserSeeder`, `AcademicCatalogSeeder`, `StudentRosterSeeder`, `InstituteSettingSeeder`).
    - Native enum + Policy RBAC across all 6 roles (`Super Admin`, `Academic Section`, `Course Coordinator`, `Teacher`, `Follow-up Team`, `Accounts` read-only) with strict teacher offering isolation and Academic-Section-only marks unlock.
    - Reusable `Auditable` trait + `AuditContext` recording `who, when, old, new, reason` in `audit_logs`.
    - `PhoneNormalizer`, `StudentCodeParser`, pure-PHP `XlsxReader`/`XlsxWriter`, `RosterFileParser`, dry-run preview & commit actions, atomic `BT` enrollment transfers (`TransferEnrollmentAction`).
    - `shadcn/ui` CRUD pages with search/filters, roster importer wizard, audit log viewer, and role-aware sidebar/dashboard.
- **Milestone 2 — DB-Driven Pure Grading Engine:**
    - `app/Domain/Grading/` (`SubjectResultCalculator`, `OverallResultCalculator`, `RoundingHelper`, `GradeBandResolver`) with zero hardcoded rule numbers outside seeders/tests and golden verification against `result-sheet.xlsx`.
- **Milestone 3 — Teacher Marks Entry, Workflow & Tabulation:**
    - Keyboard-navigable spreadsheet React marks grid (`marks/edit.tsx`) supporting Excel TSV paste, `0..max` & `A/ENA/ANS/DO/BT` validation, debounced autosave, server-authoritative totals, `AttendanceMarksProvider` interface (`NullAttendanceMarksProvider`), and mandatory override reasons.
    - Full state machine (`Draft -> Submitted -> Verified -> Approved -> Locked`, comment-required `Return`, Academic-Section-only reason-required `Unlock`) with `OfferingWorkflowLog` + `AuditLog`.
    - Tabulation sheet builder & exporters (`DOCX`, `XLSX`, `PDF`) modeled on the sample `Node JS` (Final Landscape) and `REACT` (Mid-Term Portrait) files.
- **Milestone 4 — Semester Result Generation & Immutable Snapshots:**
    - Queued idempotent `GenerateSemesterResultsJob` aggregating strictly `Approved`/`Locked` offerings and reporting missing/unapproved offerings cleanly.
    - Immutable `PublishedResultSnapshot` freezing schemes, inputs, outputs, grade legend, Fail/ENA lists, and statistics (`DO`, `ENA`, `Appeared`, `Pass Rate`, `Fail Rate`, distribution); versioned republish requires a reason.
    - `ResultSheetXlsxExporter` & `ResultSheetPdfExporter` replicating `Final Result-*` with multi-tab Statistics / Fail List / ENA List workbooks.
- **Milestone 5 — Official Transcripts, QR Verification & Institute Settings:**
    - Official transcripts (`TR-YYYY-000001`+) issued strictly from published snapshots via `PdfRendererInterface` (`DompdfPdfRenderer` adapter + `PurePhpPdfRenderer` fallback), ISO 18004 pure-PHP QR matrix encoder (`QrCodeMatrixGenerator`), security borders, watermarks, SHA-256 storage & verification, versioned reissue with reason, bulk queued ZIP (`GenerateBulkTranscriptsJob`), PII-free public `/verify/transcript/{token}`, and Admin Institute & Signatory settings.
- **Milestone 6 — Certificates, Tamper Evidence & Public Verification:**
    - Configurable graduation eligibility (`CertificateEligibilityChecker`, `institute_settings.certificate_eligibility`), Academic-Section-only issuance (`IssueCertificateAction`), `CERT-{PROGRAM}-{YEAR}-{SEQ}` numbering, 16-char verification codes, and canonical `HMAC-SHA256` tamper signing (`CertificateHmacSigner`).
    - Distinct `Diploma` (Landscape A4, navy/gold security border) and `Certificate` (Portrait A4, teal/slate security border) PDF templates (`CertificatePdfExporter`) embedding QR verification URLs, printed codes/URLs, branding, and signatories, plus queued bulk ZIP issuance (`GenerateBulkCertificatesJob`).
    - Rate-limited, PII-free public verification endpoints (`/verify` and `/verify/{code}`) displaying `VALID`, `REVOKED`, `SUPERSEDED`, `NOT FOUND`, or `TAMPERED` with uniform non-enumerating responses, plus Admin governance UI for reason-required revoke/reissue, reprint tracking, issue logs, and verification attempt logs.
- **Milestone 7 — Attendance Capture, Workbook Importer & Monthly Accounts:**
    - `ClassSession` (`held/cancelled/makeup`, sequential per offering, duration, session credit), `AttendanceRecord` (`present/absent/late/excused`, credit, remarks), and `AttendanceMonthlySubmission` models with full `Auditable` audit trails and Teacher-offering isolation policies.
    - Teacher one-tap attendance UI (`attendance/index.tsx`, `attendance/show.tsx`) with Today's Session launch, default all-present checklist (active students), bulk actions, configurable 48h edit window requiring audit reason afterwards (and optional teacher post-window lock), and auto-derived `Total`, `BT` (`BT To` / `BT From`), and `Dout` counters.
    - Configurable formula & rounding calculator (`AttendanceMarksCalculator`, bound via `SessionAttendanceMarksProvider` into `AttendanceMarksProvider`) feeding directly into the Marks module's Attendance component with manual override support.
    - Resilient multi-variant XLSX attendance importer (`AttendanceWorkbookParser`, `PreviewAttendanceImportAction`, `CommitAttendanceImportAction`, `attendance/import.tsx`) supporting dry-run reconciliation, per-class credit mapping (`cell_value`, `fixed_1`, `fixed_2`), swapped ID/Name alignment, summary column filtering, and automatic skipping of `'Follow Up'` sheets.
    - Monthly Accounts submission workflow (`SubmitMonthlyAttendanceAction`) due on day `10` (configurable), locking submitted months and flagging late submissions (`is_late`, `days_late`), with reason-required Academic-Section/Super-Admin unlock.
- **Milestone 8 — Reports, Absentee Threshold Detection & Follow-Up Module:**
    - Attendance analytics and compliance reports (`AttendanceReportService`, `AttendanceReportExporter`, `reports/index.tsx`) filterable by program, batch, offering, teacher, date range, and shift: class-wise attendance sheet (DIPTI header block, `Total Stu.`/`BT To`/`BT From`/`Dout` counters, date grid, totals), student-wise summary, configurable low-attendance (`%`), `N` consecutive absences, teacher monthly submission compliance (`On Time`, `Submitted Late`, `Overdue`, `Pending`), and day/week absent reports with PDF and XLSX exports.
    - Configurable absentee threshold detection and auto-close (`EvaluateAttendanceFollowUpsAction`, hooked into `SaveSessionAttendanceAction` and `CommitAttendanceImportAction`) automatically opening cases when absences reach `N` and optionally resolving active cases upon return, dispatching in-app notifications (`FollowUpAlertNotification`, `FollowUpNotificationDispatcher`, sidebar bell popover) alongside off-by-default `SmsChannelInterface` and `EmailAlertChannelInterface` drivers.
    - Follow-Up case management (`FollowUpCase`, `FollowUpLog`, `FollowUpCasePolicy`, `ManageFollowUpAction`, `follow-ups/index.tsx`, `follow-ups/show.tsx`) with `open`/`in_progress`/`resolved`/`drop_out_risk` statuses, outcome codes (`ACS`, `SAS`, `CRS`, `PHR`, `WAN`, `DO`), Bangla/English UTF-8 remarks, assignees, next-action dates, and multi-variant `'Follow Up ...'` XLSX historical case-log importer (`FollowUpWorkbookParser`, `ImportFollowUpSheetsAction`).
- **Milestone 9 — Class Activities, Component Mapping & Role-Aware Performance Dashboards:**
    - `ClassActivity`, `ActivitySubmission`, and `ActivityComponentMapping` models/migrations with composite 3,000-student performance indexes across `class_activities`, `activity_submissions`, `enrollments`, `assessment_marks`, `class_sessions`, and `offerings`, plus full `Auditable` trails and configurable thresholds/lateness rules (`config/academic.php` + `institute_settings.activity_settings`).
    - Teacher activities workspace (`activities/index.tsx`, `activities/show.tsx`, `ClassActivityController`, `ActivityLatenessEvaluator`, `SaveActivitySubmissionsAction`) supporting Homework, Assignment, Project, Presentation, Quiz, and Lab Task creation, submission grading grid with status (`Submitted`/`Late`/`Missing`/`Graded`), timestamps, feedback, `ANS` codes, late penalties, and bulk "Not Submitted (ANS)".
    - Explicit teacher-confirmed 2026 component mapping (`ActivityComponentMapperService`) scaling activity averages into `Assignment`, `Presentation`, `Quiz`, and `Practical` with non-mutating preview and audit logging (never modifies marks silently).
    - Class activity & combined participation reports (`ClassActivityReportService`, `ClassActivityReportExporter`, `reports/activities.tsx`) with XLSX and PDF exports, and role-aware analytics dashboards (`PerformanceDashboardService`, `dashboard.tsx`) using official shadcn/ui chart components (`ChartContainer` + Recharts) for attendance %, activity completion, marks trend, combined risk flags, and top/bottom lists verified across 3,000 seeded students with constant O(1) indexed SQL queries.

## Next

- Review & approve optional external packages if native third-party drivers are desired over the zero-dependency PHP implementations (`barryvdh/laravel-dompdf`, `phpoffice/phpspreadsheet`, `phpoffice/phpword`, `@playwright/test`).
- Run [docs/TRANSCRIPT-VISUAL-CHECKLIST.md](TRANSCRIPT-VISUAL-CHECKLIST.md) against a printed/viewer-opened transcript PDF after uploading final institute logo and signatory PNGs.

## Open Questions

1. Confirm decisions on the 7 items documented in [docs/LEGACY-DISCREPANCIES.md](LEGACY-DISCREPANCIES.md).
2. Confirm whether to add `barryvdh/laravel-dompdf` (`^3.1`) or Browsershot for PDF rendering alongside `PurePhpPdfRenderer`, and `@playwright/test` to execute [tests/e2e/teacher-marks.spec.ts](../tests/e2e/teacher-marks.spec.ts).
