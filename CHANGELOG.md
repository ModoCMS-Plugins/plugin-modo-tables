# Changelog

## 1.0.0 – 2026-12-11

- First public release.
- Tables stored in SQLite (`modo_tables`) with JSON data and settings.
- Admin CRUD: create, edit, delete, header row, caption and cell editing.
- Responsive modes: horizontal scroll and stacked cards.
- Striped, bordered and compact styles, plus left/center/right alignment.
- CSV import with BOM handling, delimiter detection and header detection.
- CSV export with UTF-8 BOM and spreadsheet formula-injection protection.
- Shortcode `[modo_table id="slug"]` and template helper `modo_table()`.
- Semantic output: `caption`, `thead`, `tbody`, `scope="col"` and responsive wrapper.
- Cell data is plain text; HTML is stripped and line breaks are preserved.
- Limits: 50 columns, 1000 rows and 2 MB per import.
- Polish and English interface.
