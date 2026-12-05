# Official Transcript Visual & PDF Rendering Checklist

## 1. PDF Driver Architecture & Font Compatibility

- **Driver Interface:** All PDF exports (Transcripts, Semester Result Sheets, Offering Tabulations) pass a structured `PdfDocumentSpec` to `App\Domain\Documents\Contracts\PdfRendererInterface`.
- **Drivers:**
    - `DompdfPdfRenderer` (`dompdf`): Laravel 13 adapter targeting `dompdf.wrapper` / `Dompdf\Dompdf` (`barryvdh/laravel-dompdf`). Uses `DejaVu Sans` by default for embedded Unicode glyph metrics and inline base64 SVG QR rendering.
    - `PurePhpPdfRenderer` (`pure_php`): Zero-dependency `%PDF-1.4` engine built with standard Type1 Helvetica (`WinAnsiEncoding`), native GD PNG/JPEG -> Baseline JPEG `/DCTDecode` image embedding, rotated watermark text, double security borders, and vector QR matrices. Selected automatically (`ACADEMIC_PDF_DRIVER=auto`) when external packages have not yet been installed.

### Known Bangla (`bn`) Text Limitation

- **Dompdf (`barryvdh/laravel-dompdf`):** Dompdf uses `CPDF` + `php-font-lib` without a HarfBuzz/ICU OpenType shaping engine. Even with Bengali TrueType fonts (`Noto Sans Bengali`, `Kalpurush`) embedded, multi-glyph conjuncts (_juktakkhor_), _hasanta_ ligatures, and reordering _kar_ vowel signs (e.g. `ি`, `ে`, `ৈ`) do **not** shape properly.
- **Pure-PHP Type1 Fallback:** Standard Type1 `Helvetica` uses single-byte `WinAnsiEncoding`; non-Latin scripts are transliterated or substituted cleanly.
- **Operational Guideline:** Keep student names, program titles, subject titles, and signatory titles on official transcripts in **English (Latin script)**. If bilingual Bangla script is required later, register a Chromium/Headless-Browser renderer behind `PdfRendererInterface` rather than replacing it in controllers.

---

## 2. Manual Visual Inspection Checklist (Pre-Print / Release)

Before distributing printed or digital official transcripts (`TR-YYYY-XXXXXX`), inspect a sample generated PDF at 100% zoom in a desktop PDF viewer:

- [ ] **Page Setup & Margins:** A4 portrait (`595 × 842 pt`), balanced top/bottom/left/right margins, zero overflowing lines or clipped right edges.
- [ ] **Security Frame & Watermark:** Outer navy double border and inner accent rule enclose page content evenly; diagonal `OFFICIAL TRANSCRIPT` watermark sits softly behind body tables without obscuring marks or grades.
- [ ] **Institute Header & Logo:** Uploaded PNG/JPEG logo is crisp, free of black transparency boxes (alpha channels flattened to white), and centered above institute name and address.
- [ ] **Student Identity Block (No Sensitive PII):** Shows `Student ID`, `Student Name`, `Program`, `Batch`, `Transcript No` (`TR-YYYY-000001`), `Issue Date`, and `Version`. **Verify student phone number and personal email never appear on the PDF or QR verification screen.**
- [ ] **Semester Tables:** Every subject row shows `Code`, `Subject Title`, `Marks Obtained`, `Grade`, and `Status`; `Semester Summary` row displays `Grand Total / Max`, `Average (%)`, overall semester `Grade`, and `PASS/FAIL/ENA/DO/BT`. Multi-page splits repeat table column headers cleanly.
- [ ] **Overall Result & Scale Legend:** Displays overall Grand Total, Average, Overall Grade, Final Status, and frozen Grading Scale Legend matching the snapshot's scheme version.
- [ ] **QR Code & Checksum:** QR matrix renders with intact quiet zone and finder corners; scanning resolves `/verify/transcript/{token}` showing `VERIFIED OFFICIAL TRANSCRIPT` and matching `sha256_hash`.
- [ ] **Signatory Block:** Configured signatories from Admin Institute Settings appear left-to-right with flattened signature images neatly positioned above each horizontal signature rule.
