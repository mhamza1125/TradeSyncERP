<meta charset="UTF-8">
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
{{-- Every print: "Page N of M" bottom right (App\Services\Pdf\PdfPageNumberService draws it). --}}
<meta name="pdf-page-numbers" content="1">
<style>
/* Print palette (every PDF): one brand accent (#004E73, the app's primary-dark) for titles and
   rules, neutral greys for everything else. No light-blue fills: they look informal on paper and
   vanish on a mono printer. Ink #1F2328 · muted #5B6470 · rule #D0D7DE · hairline #E5E7EB · fill #F3F4F6. */
body, body * { box-sizing: border-box; margin: 0; padding: 0; }

body {
    font-family: DejaVu Sans, sans-serif;
    font-size: 9pt;
    color: #1F2328;
    line-height: 1.5;
}

/* No size here: the controller's setPaper() decides A4 portrait or landscape. */
@page {
    margin: 24mm 15mm 28mm 15mm;
}

.page-break { page-break-after: always; }
.no-break   { page-break-inside: avoid; }

/* ── Fixed running header (repeats every page) ─────────── */
.pdf-header {
    position: fixed;
    top: -20mm;
    left: -15mm; right: -15mm;
    border-bottom: 1pt solid #004E73;
    padding: 0 15mm;
    background: #ffffff;
}

/* Centered logo row */
.ph-logo-row { width: 100%; border-collapse: collapse; padding: 4px 0; }
.ph-logo-cell-centered { text-align: center; vertical-align: middle; }
.ph-logo-cell-centered img { height: 42px; width: auto; display: inline-block; }

/* ── Fixed footer ──────────────────────────────────────── */
.pdf-footer {
    position: fixed;
    bottom: -24mm;
    left: -15mm; right: -15mm;
    border-top: 0.75pt solid #D0D7DE;
    padding: 4px 15mm 0;
    background: #ffffff;
}
.pdf-footer table { width: 100%; border-collapse: collapse; }
.pf-center  { text-align: center; vertical-align: middle; }
.pf-address { font-size: 7pt; color: #5B6470; }
.pf-contact { font-size: 6.5pt; color: #5B6470; }
.pf-side    { width: 26%; font-size: 6.5pt; color: #5B6470; vertical-align: middle; }
/* Unposted documents: a light diagonal word across the page (DRAFT, CANCELLED…). */
.pdf-watermark {
    position: fixed; top: 38%; left: 0; right: 0; text-align: center;
    font-size: 78pt; font-weight: bold; color: #000000; opacity: .07;
    transform: rotate(-30deg); letter-spacing: 6px;
}

/* ── Document title (white, an accent rule under it: reads as a letterhead, not a web banner) ── */
.doc-banner {
    border-bottom: 1.5pt solid #004E73;
    padding: 0 0 7px;
    margin-bottom: 14px;
}
.doc-banner table { width: 100%; border-collapse: collapse; }
.doc-banner td { vertical-align: bottom; }
.db-title  { font-size: 15pt; font-weight: bold; color: #004E73; letter-spacing: .3px; }
.db-sub    { font-size: 7.5pt; color: #5B6470; margin-top: 2px; }
.db-right  { text-align: right; vertical-align: bottom; }
.db-code   { font-size: 11pt; font-weight: bold; color: #1F2328; }
.db-date   { font-size: 7.5pt; color: #5B6470; margin-top: 2px; }

/* ── Info section ──────────────────────────────────────── */
.info-section { margin-bottom: 14px; }
.info-section h3 {
    font-size: 8pt;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #004E73;
    border-bottom: 1px solid #D0D7DE;
    padding-bottom: 4px;
    margin-bottom: 8px;
}
/* Record facts (_pdf-facts): label over value, 4 to a row, in a light box. */
.pdf-facts { width: 100%; border-collapse: collapse; border: 1px solid #D0D7DE; margin: 0 0 12px; }
.pdf-facts td { padding: 6px 9px; vertical-align: top; border-bottom: 1px solid #E5E7EB; }
.pdf-facts tr:last-child td { border-bottom: 0; }
.pfa-label { font-size: 6.8pt; color: #5B6470; text-transform: uppercase; letter-spacing: .3px; margin-bottom: 1px; }
.pfa-value { font-size: 8.8pt; font-weight: bold; color: #1F2328; }
.pfa-text  { font-weight: normal; }
.section-heading { font-size: 7.8pt; font-weight: bold; color: #004E73; text-transform: uppercase; letter-spacing: .5px;
    border-bottom: 1px solid #D0D7DE; padding-bottom: 3px; margin: 14px 0 6px; }
.info-grid { width: 100%; border-collapse: collapse; }
.info-grid td { font-size: 8.5pt; padding: 3px 0; vertical-align: top; }
.info-label { color: #5B6470; width: 38%; }
.info-value { font-weight: bold; color: #1F2328; }

/* ── Two-column layout ─────────────────────────────────── */
.two-col { width: 100%; border-collapse: collapse; }
.two-col td { width: 50%; vertical-align: top; padding-right: 12px; }
.two-col td:last-child { padding-right: 0; padding-left: 12px; }

/* ── Data tables ───────────────────────────────────────── */
.data-table { width: 100%; border-collapse: collapse; margin-top: 4px; }
/* Long tables: column headings repeat on every page; a row is never cut in half. */
thead { display: table-header-group; }
tfoot { display: table-row-group; }
tr { page-break-inside: avoid; }
.data-table thead th {
    background: #F3F4F6;
    color: #1F2328;
    font-size: 7.2pt;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: .3px;
    padding: 6px 8px;
    text-align: left;
    border-top: 1px solid #D0D7DE;
    border-bottom: 1.2pt solid #004E73;
}
.data-table thead th.text-right  { text-align: right; }
.data-table thead th.text-center { text-align: center; }
.data-table tbody tr:nth-child(even) { background: #FAFAFB; }
.data-table tbody td {
    padding: 5px 8px;
    font-size: 8.5pt;
    border-bottom: 1px solid #E5E7EB;
    vertical-align: top;
}
.data-table tbody td.text-right  { text-align: right; }
.data-table tbody td.text-center { text-align: center; }
.data-table tfoot td {
    padding: 7px 8px;
    font-size: 9pt;
    font-weight: bold;
    border-top: 1.2pt solid #004E73;
    background: #F3F4F6;
}
.data-table tfoot td.text-right { text-align: right; }

/* ── Fixed-layout data tables (opt-in): guarantees columns never push
   content past the page margin — every <th> must carry a % width that
   sums to 100 across the row. ─────────────────────────────────────── */
.data-table-fixed { table-layout: fixed; }
.data-table-fixed th,
.data-table-fixed td {
    overflow: hidden;
    word-wrap: break-word;
    word-break: break-word;
}
.cell-ellipsis {
    display: block;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* ── Status badges ─────────────────────────────────────── */
.badge           { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 7.5pt; font-weight: bold; }
.badge-success   { background: #d4edda; color: #155724; }
.badge-warning   { background: #fff3cd; color: #856404; }
.badge-danger    { background: #f8d7da; color: #721c24; }
.badge-info      { background: #F3F4F6; color: #1F2328; border: 1px solid #D0D7DE; }
.badge-primary   { background: #F3F4F6; color: #004E73; border: 1px solid #D0D7DE; }
.badge-secondary { background: #e2e3e5; color: #383d41; }

/* ── Headline stat tiles (KPI row under the doc banner) ─── */
.stat-row { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 16px; }
.stat-row td { padding: 0 4px; vertical-align: top; }
.stat-row td:first-child { padding-left: 0; }
.stat-row td:last-child { padding-right: 0; }
.stat-tile {
    border: 1px solid #D0D7DE;
    border-top: 2px solid #004E73;
    border-radius: 2px;
    padding: 8px 10px;
    background: #ffffff;
}
.stat-label {
    display: block;
    font-size: 6.5pt;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #5B6470;
    margin-bottom: 3px;
}
.stat-value { display: block; font-size: 12pt; font-weight: bold; color: #1F2328; }
.stat-value-sm { font-size: 9.5pt; }

/* ── Info panel (bordered card with header bar) ────────────
   Alternative to .info-section for grouping fields into a
   visually separated block — use where a page needs several
   distinct field groups to read as separate cards. ────────── */
.info-panel {
    border: 1px solid #D0D7DE;
    border-top: 2px solid #004E73;
    border-radius: 2px;
    margin-bottom: 14px;
}
.info-panel-header {
    background: #F3F4F6;
    padding: 6px 12px;
    border-bottom: 1px solid #D0D7DE;
    font-size: 7.5pt;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #004E73;
}
.info-panel-body { padding: 10px 12px; }
.info-panel-body p { font-size: 8.5pt; color: #424242; }

/* ── Summary / totals box ──────────────────────────────── */
.summary-box {
    border: 1px solid #D0D7DE;
    border-radius: 2px;
    padding: 10px 12px;
    margin-top: 12px;
    background: #FAFAFB;
}
.summary-box table { width: 100%; border-collapse: collapse; }
.summary-box td { font-size: 8.5pt; padding: 3px 0; }
.summary-row-total td { font-size: 11pt; font-weight: bold; color: #1F2328; border-top: 1.2pt solid #004E73; padding-top: 6px; margin-top: 4px; }

/* ── Stacked record cards (many-field records, e.g. salary lines) ──
   One card per record: a header row + a key/value grid beneath it,
   so wide records never need a single overflowing row. ───────────── */
.record-card {
    border: 1px solid #D0D7DE;
    border-radius: 2px;
    margin-bottom: 8px;
    overflow: hidden;
}
.record-card-header {
    background: #F3F4F6;
    padding: 5px 10px;
    border-bottom: 1px solid #D0D7DE;
}
.record-card-header table { width: 100%; border-collapse: collapse; }
.rch-title { font-size: 8.5pt; font-weight: bold; color: #1F2328; }
.rch-value { text-align: right; font-size: 9pt; font-weight: bold; color: #1F2328; }
.kv-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
.kv-grid td {
    width: 25%;
    padding: 5px 10px;
    font-size: 7.5pt;
    vertical-align: top;
    border-bottom: 1px solid #f1f3f5;
    word-wrap: break-word;
    word-break: break-word;
}
.kv-grid tr:last-child td { border-bottom: none; }
.kv-label { display: block; color: #5B6470; font-size: 6.5pt; text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 1px; }
.kv-value { display: block; color: #212121; font-size: 8pt; font-weight: bold; }

/* ── Utilities ─────────────────────────────────────────── */
.text-right  { text-align: right; }
.text-center { text-align: center; }
.text-muted  { color: #5B6470; }
.fw-bold     { font-weight: bold; }
.fs-italic   { font-style: italic; }
.no-data     { text-align: center; padding: 20px; color: #9e9e9e; font-style: italic; }
.divider     { border: none; border-top: 1px solid #e0e0e0; margin: 12px 0; }
</style>

{{-- "Page X of Y" is drawn by App\Services\Pdf\PdfPageNumberService (dompdf isPhpEnabled is off). --}}
<meta name="pdf-page-numbers" content="1">
