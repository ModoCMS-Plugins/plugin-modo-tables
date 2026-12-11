# Modo Tables

[Wersja polska](README.md)

Semantic tables for **Modo CMS 3.x**. The plugin stores data in SQLite, renders
correct HTML (`caption`, `thead`, `tbody`, `scope="col"`) and offers responsive
scroll or stack modes. CSV import and export work without Composer or a CDN.

Repository: [ModoCMS-Plugins/plugin-modo-tables](https://github.com/ModoCMS-Plugins/plugin-modo-tables)

☕ Support: [ko-fi.com/multicolorplugins](https://ko-fi.com/multicolorplugins)

---

## 1. Installation

1. Download the repository (**Code → Download ZIP**) or clone it.
2. Copy the **contents** of the archive into `plugins/modo-tables/` in your Modo CMS installation:

   ```text
   plugins/
   └── modo-tables/
       ├── modo-tables.php
       ├── plugin.json
       ├── assets/
       │   ├── tables.css
       │   ├── admin.css
       │   ├── admin.js
       │   └── lang/
       ├── README.md
       ├── README.en.md
       ├── CHANGELOG.md
       └── LICENSE
   ```

3. In the admin, open **Plugins → Plugins** and enable **Modo Tables**.
4. Open **Plugins → Modo Tables** (or the **Tables** sidebar item).
5. Purge the page cache (Dashboard → Cache) if caching is enabled.

Requirements: PHP 8.0+, Modo CMS 3.0+.

---

## 2. Features

- create, edit and delete tables,
- optional header row with `scope="col"`,
- table caption,
- cell editing with preserved line breaks,
- responsive mode: horizontal scroll or stacked cards on narrow screens,
- alternating stripes, borders and compact spacing,
- left, center or right text alignment,
- CSV import: UTF-8 BOM, automatic delimiter and header detection,
- CSV export with UTF-8 BOM and spreadsheet formula-injection protection,
- shortcode `[modo_table id="slug"]`,
- template helper `modo_table(string $slug, array $args = []): string`,
- cells are plain text — HTML is stripped and newlines are preserved,
- import limits: 50 columns, 1000 rows, 2 MB,
- Polish and English interface,
- no external dependencies.

---

## 3. Shortcode

```text
[modo_table id="pricing"]
```

| Attribute | Meaning |
| --- | --- |
| `id` | Table slug (or numeric ID). |
| `responsive` | `scroll` or `stack` — overrides the table setting. |
| `striped` | `1`/`0` — alternating stripes. |
| `bordered` | `1`/`0` — cell borders. |
| `compact` | `1`/`0` — compact spacing. |
| `align` | `left`, `center` or `right`. |
| `caption` | Caption overriding the value stored in the table. |

Example:

```text
[modo_table id="pricing" striped="1" bordered="0" responsive="stack"]
```

---

## 4. Template function

```php
<?php echo modo_table('pricing', ['responsive' => 'scroll', 'compact' => true]); ?>
```

The function returns safe HTML. Do not escape it again.

---

## 5. Admin panel

- **Tables** — list with size, shortcode, update date and actions.
- **Editor** — name, slug, caption, header row, cells and appearance.
- **Import CSV** — create a new table from a CSV file.
- **Import in editor** — replace an existing table’s data while keeping its name, slug, caption and appearance.
- **Export CSV** — download the table including its header.

Required capability: `manage_pages` or `manage_settings`. Every write operation
is CSRF-protected, and after a save the panel redirects back to the correct view
with a notice (PRG).

---

## 6. CSV details

- A UTF-8 BOM at the beginning of the file is supported.
- Delimiter: comma, semicolon, tab, pipe or automatic detection based on the first row.
- Header: automatic detection, forced “yes” or “no”.
- Empty rows are skipped.
- Rows are padded to the column count; missing header labels become `Column N`.
- Import rejects files larger than 2 MB and data exceeding 50 columns or 1000 rows.
- Export prefixes cells starting with `=`, `+`, `-`, `@`, tab or CR with an apostrophe to prevent spreadsheet formula injection.

---

## 7. Security and data

- Every cell is treated as text. HTML tags are stripped on save, and rendered data is cleaned and escaped again.
- Line breaks are allowed and rendered as `<br>`.
- All attributes and content outside cells are escaped.
- Table: `modo_tables` (`data` and `settings` columns hold JSON). The schema version is stored in the `mtb_schema_version` key of the `settings` table.
- Deactivating the plugin removes nothing. To delete all data, drop the `modo_tables` table and remove the `mtb_*` keys from `settings`.

---

## 8. Limitations

- The editor does not support merged cells, nested tables or WYSIWYG formatting.
- There is no table revision history; changes overwrite the previous version.
- CSV import does not set the table caption — set it in the editor.
- In stack mode the table keeps its table semantics but is visually laid out as cards.
- The 50-column / 1000-row limits are intentional to keep SQLite performant and the HTML reasonable.

---

## Credits

- **GS Tables** — **Rusty Hill**, [repo](https://github.com/GetSimpleCMS-CE-plugins/plugin-GS_Tables). Functional inspiration only; the Modo CMS implementation was written independently and does not copy the original code.

## 9. License

MIT — see [LICENSE](LICENSE).
