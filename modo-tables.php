<?php
/**
 * Plugin Name: Modo Tables
 * Description: Semantyczne tabele z nagłówkiem, podpisem, trybem przewijania lub stosu, paskami, obramowaniem i importem/eksportem CSV. Bez CDN i Composera.
 * Version: 1.0.0
 * Author: multicolor-rgb
 * Author URI: https://ko-fi.com/multicolorplugins
 * Plugin URI: https://github.com/ModoCMS-Plugins/plugin-modo-tables
 * Text Domain: modo-tables
 * Credits: GS Tables by Rusty Hill (functional inspiration).
 *
 * @package ModoTables
 */
declare(strict_types=1);

if (!class_exists('ModoTables')) {
    final class ModoTables
    {
        public const ID             = 'modo-tables';
        public const VERSION        = '1.0.0';
        public const OPT_PREFIX     = 'mtb_';
        public const SCHEMA_KEY     = 'mtb_schema_version';
        public const SCHEMA_VERSION = '1';
        public const MAX_COLUMNS    = 50;
        public const MAX_ROWS       = 1000;
        public const MAX_FILE_SIZE  = 2097152; // 2 MB
        public const REPO_URL       = 'https://github.com/ModoCMS-Plugins/plugin-modo-tables';
        public const DONATE_URL     = 'https://ko-fi.com/multicolorplugins';

        /** @var array<string,string> */
        private static array $defaults = [
            'schema_version' => self::SCHEMA_VERSION,
            'asset_version'  => self::VERSION,
        ];

        /** @var array<string,string>|null */
        private static ?array $settingsCache = null;

        /** @var array<string,string>|null */
        private static ?array $dictionary = null;

        private static string $language = 'pl';

        private static bool $booted = false;

        private static bool $rendered = false;

        private static bool $cssDone = false;

        public static function init(): void
        {
            if (self::$booted) {
                return;
            }
            self::$booted = true;

            self::loadLanguage();
            self::ensureTables();

            if (function_exists('register_plugin')) {
                register_plugin(
                    self::ID,
                    'Modo Tables',
                    self::VERSION,
                    'multicolor-rgb',
                    self::DONATE_URL,
                    self::t('plugin_desc'),
                    'settings',
                    'ModoTables::renderAdmin'
                );
            }

            if (defined('IN_ADMIN') && IN_ADMIN === true
                && function_exists('createSideMenu')
                && class_exists('\Core\Auth')
                && \Core\Auth::can('manage_settings')) {
                createSideMenu(
                    self::ID,
                    self::t('menu'),
                    self::ID,
                    '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18M10 3v18M14 3v18M5 3h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2z"/></svg>'
                );
            }

            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                self::handleAdminRequest();
                if (class_exists('\Core\Hooks')) {
                    \Core\Hooks::addAction('admin_head', [self::class, 'adminAssets']);
                    \Core\Hooks::addAction('admin_footer', [self::class, 'adminFooterAssets']);
                }
            } else {
                if (class_exists('\Core\Hooks')) {
                    \Core\Hooks::addFilter('the_content', [self::class, 'filterContent'], 20);
                    \Core\Hooks::addAction('theme_head', [self::class, 'headAssets']);
                    \Core\Hooks::addAction('theme_footer', [self::class, 'footerAssets']);
                }
            }
        }

        // ---------------------------------------------------------------------
        // Baza danych i ustawienia
        // ---------------------------------------------------------------------

        private static function db(): ?\PDO
        {
            try {
                if (!class_exists('\Core\Database')) {
                    return null;
                }
                return \Core\Database::getConnection();
            } catch (\Throwable $e) {
                return null;
            }
        }

        private static function ensureTables(): void
        {
            $db = self::db();
            if ($db === null) {
                return;
            }

            try {
                $db->exec("CREATE TABLE IF NOT EXISTS modo_tables (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    slug TEXT UNIQUE NOT NULL,
                    name TEXT NOT NULL,
                    data TEXT NOT NULL DEFAULT '{}',
                    settings TEXT NOT NULL DEFAULT '{}',
                    created_by INTEGER,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mtb_tables_slug ON modo_tables(slug)");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mtb_tables_updated ON modo_tables(updated_at)");

                $db->prepare("INSERT INTO settings (key, value) VALUES (:k, :v)
                    ON CONFLICT(key) DO NOTHING")
                    ->execute([':k' => self::SCHEMA_KEY, ':v' => self::SCHEMA_VERSION]);
            } catch (\Throwable $e) {
                // Never block the request on an optional table.
            }
        }

        /** @return array<string,string> */
        public static function settings(): array
        {
            if (self::$settingsCache !== null) {
                return self::$settingsCache;
            }

            $settings = self::$defaults;
            try {
                if (!class_exists('\Core\Database')) {
                    self::$settingsCache = $settings;
                    return $settings;
                }
                $db = \Core\Database::getConnection();
                $rows = $db->query("SELECT key, value FROM settings WHERE key GLOB 'mtb_*'")->fetchAll() ?: [];
                foreach ($rows as $row) {
                    $key = (string) ($row['key'] ?? '');
                    if (str_starts_with($key, self::OPT_PREFIX)) {
                        $name = substr($key, strlen(self::OPT_PREFIX));
                        if ($name !== '') {
                            $settings[$name] = (string) ($row['value'] ?? '');
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Defaults are always safe.
            }

            self::$settingsCache = $settings;
            return $settings;
        }

        public static function clearSettingsCache(): void
        {
            self::$settingsCache = null;
        }

        public static function opt(string $key, ?string $default = null): string
        {
            $settings = self::settings();
            if (array_key_exists($key, $settings)) {
                return (string) $settings[$key];
            }
            return (string) ($default ?? self::$defaults[$key] ?? '');
        }

        private static function setOpt(string $key, string $value): void
        {
            $db = self::db();
            if ($db === null) {
                return;
            }
            try {
                $db->prepare("INSERT INTO settings (key, value) VALUES (:k, :v)
                    ON CONFLICT(key) DO UPDATE SET value = :v2")
                    ->execute([':k' => self::OPT_PREFIX . $key, ':v' => $value, ':v2' => $value]);
                if (self::$settingsCache !== null) {
                    self::$settingsCache[$key] = $value;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        /** @return array<string,string> */
        private static function defaultTableSettings(): array
        {
            return [
                'responsive' => 'scroll', // scroll | stack
                'striped'    => '1',
                'bordered'   => '0',
                'compact'    => '0',
                'align'      => 'left',   // left | center | right
            ];
        }

        // ---------------------------------------------------------------------
        // Administracja: obsługa żądań
        // ---------------------------------------------------------------------

        private static function canManage(): bool
        {
            if (!class_exists('\Core\Auth') || !\Core\Auth::check()) {
                return false;
            }
            return \Core\Auth::can('manage_pages') || \Core\Auth::can('manage_settings');
        }

        private static function handleAdminRequest(): void
        {
            $isPluginPage = (($_GET['id'] ?? '') === self::ID);
            if (!$isPluginPage && !isset($_POST['mtb_action'])) {
                return;
            }
            if (!self::canManage()) {
                return;
            }

            if (isset($_GET['mtb_export'])) {
                self::handleExport(self::queryInt('mtb_export'));
            }

            if (isset($_GET['mtb_delete'])) {
                if (!\Core\Security::verifyCsrfToken(self::queryString('csrf'))) {
                    self::redirectError(['mtb_view' => 'list'], 'csrf');
                }
                self::deleteTable(self::queryInt('mtb_delete'));
                return;
            }

            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                return;
            }

            $actionRaw = $_POST['mtb_action'] ?? '';
            $action = is_scalar($actionRaw) ? (string) $actionRaw : '';
            if ($action === '') {
                return;
            }

            $csrfRaw = $_POST['mtb_csrf'] ?? '';
            if (!\Core\Security::verifyCsrfToken(is_scalar($csrfRaw) ? (string) $csrfRaw : '')) {
                self::redirectError(['mtb_view' => 'list'], 'csrf');
            }

            switch ($action) {
                case 'save_table':
                    self::saveTableFromPost();
                    break;
                case 'import_csv':
                    self::importCsvFromPost();
                    break;
            }
        }

        private static function saveTableFromPost(): void
        {
            $idRaw = $_POST['table_id'] ?? 0;
            $id = is_scalar($idRaw) ? (int) $idRaw : 0;
            $db = self::db();
            if ($db === null) {
                self::redirectError(['mtb_view' => 'edit', 'tid' => $id], 'db');
            }

            $nameRaw = $_POST['table_name'] ?? '';
            $name = self::plainText(is_scalar($nameRaw) ? (string) $nameRaw : '', 200);
            if ($name === '') {
                self::redirectError(['mtb_view' => 'edit', 'tid' => $id], 'name');
            }

            $slugRaw    = $_POST['table_slug'] ?? $name;
            $captionRaw = $_POST['table_caption'] ?? '';
            $slug       = self::uniqueSlug(is_scalar($slugRaw) ? (string) $slugRaw : $name, $id);
            $caption    = self::plainText(is_scalar($captionRaw) ? (string) $captionRaw : '', 500);

            $hasHeader  = !empty($_POST['has_header']);
            $headerRaw  = $_POST['header'] ?? [];
            $cellsRaw   = $_POST['cell'] ?? [];
            $headerRaw  = is_array($headerRaw) ? $headerRaw : [];
            $cellsRaw   = is_array($cellsRaw) ? $cellsRaw : [];

            $columnCount = is_array($headerRaw) ? count($headerRaw) : 0;
            foreach ($cellsRaw as $row) {
                if (is_array($row)) {
                    $columnCount = max($columnCount, count($row));
                }
            }
            $columnCount = max(1, $columnCount);
            if ($columnCount > self::MAX_COLUMNS) {
                self::redirectError(['mtb_view' => 'edit', 'tid' => $id], 'columns');
            }

            $header = [];
            if ($hasHeader) {
                for ($column = 0; $column < $columnCount; $column++) {
                    $value = $headerRaw[$column] ?? '';
                    $header[] = self::cleanCell(is_scalar($value) ? (string) $value : '');
                }
            }

            $rows = [];
            ksort($cellsRaw);
            foreach ($cellsRaw as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $cells = [];
                $empty = true;
                for ($column = 0; $column < $columnCount; $column++) {
                    $raw = $row[$column] ?? '';
                    $value = self::cleanCell(is_scalar($raw) ? (string) $raw : '');
                    if ($value !== '') {
                        $empty = false;
                    }
                    $cells[] = $value;
                }
                if ($empty) {
                    continue;
                }
                $rows[] = $cells;
                if (count($rows) > self::MAX_ROWS) {
                    self::redirectError(['mtb_view' => 'edit', 'tid' => $id], 'rows');
                }
            }

            $data = [
                'caption' => $caption,
                'header'  => $header,
                'rows'    => $rows,
            ];
            $settings = self::readSettingsFromPost();

            $dataJson     = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $settingsJson = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($dataJson === false || $settingsJson === false) {
                self::redirectError(['mtb_view' => 'edit', 'tid' => $id], 'db');
            }

            try {
                if ($id > 0) {
                    $stmt = $db->prepare('UPDATE modo_tables
                        SET name = :n, slug = :s, data = :d, settings = :st, updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id');
                    $stmt->execute([
                        ':n' => $name, ':s' => $slug, ':d' => $dataJson,
                        ':st' => $settingsJson, ':id' => $id,
                    ]);
                } else {
                    $stmt = $db->prepare('INSERT INTO modo_tables
                        (slug, name, data, settings, created_by)
                        VALUES (:s, :n, :d, :st, :by)');
                    $stmt->execute([
                        ':s' => $slug, ':n' => $name, ':d' => $dataJson,
                        ':st' => $settingsJson,
                        ':by' => class_exists('\Core\Auth') ? \Core\Auth::id() : null,
                    ]);
                    $id = (int) $db->lastInsertId();
                }
            } catch (\Throwable $e) {
                self::redirectError(['mtb_view' => 'edit', 'tid' => $id], 'db');
            }

            if (class_exists('\Core\PageCache')) {
                \Core\PageCache::purge();
            }
            if (class_exists('\Core\Audit')) {
                \Core\Audit::log('modo_tables.table.save', 'table:' . $id, ['slug' => $slug]);
            }

            self::redirect(self::adminUrl(['mtb_view' => 'edit', 'tid' => $id, 'mtb_msg' => 'saved']));
        }

        /** @return array<string,string> */
        private static function readSettingsFromPost(): array
        {
            $responsiveRaw = $_POST['responsive'] ?? 'scroll';
            $alignRaw = $_POST['align'] ?? 'left';
            $responsive = is_scalar($responsiveRaw) ? (string) $responsiveRaw : 'scroll';
            if (!in_array($responsive, ['scroll', 'stack'], true)) {
                $responsive = 'scroll';
            }
            $align = is_scalar($alignRaw) ? (string) $alignRaw : 'left';
            if (!in_array($align, ['left', 'center', 'right'], true)) {
                $align = 'left';
            }

            return [
                'responsive' => $responsive,
                'striped'    => !empty($_POST['striped']) ? '1' : '0',
                'bordered'   => !empty($_POST['bordered']) ? '1' : '0',
                'compact'    => !empty($_POST['compact']) ? '1' : '0',
                'align'      => $align,
            ];
        }

        private static function deleteTable(int $id): void
        {
            if ($id <= 0) {
                return;
            }
            $db = self::db();
            if ($db === null) {
                self::redirectError(['mtb_view' => 'list'], 'db');
            }

            try {
                $db->prepare('DELETE FROM modo_tables WHERE id = :id')->execute([':id' => $id]);
            } catch (\Throwable $e) {
                self::redirectError(['mtb_view' => 'list'], 'db');
            }

            if (class_exists('\Core\PageCache')) {
                \Core\PageCache::purge();
            }
            if (class_exists('\Core\Audit')) {
                \Core\Audit::log('modo_tables.table.delete', 'table:' . $id);
            }

            self::redirect(self::adminUrl(['mtb_view' => 'list', 'mtb_msg' => 'deleted']));
        }

        private static function importCsvFromPost(): void
        {
            $returnViewRaw = $_POST['return_view'] ?? 'import';
            $returnIdRaw   = $_POST['table_id'] ?? 0;
            $returnView = is_scalar($returnViewRaw) ? (string) $returnViewRaw : 'import';
            $returnId   = is_scalar($returnIdRaw) ? (int) $returnIdRaw : 0;
            $return     = $returnView === 'edit' && $returnId > 0
                ? ['mtb_view' => 'edit', 'tid' => $returnId]
                : ['mtb_view' => 'import'];

            $file = $_FILES['csv_file'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                self::redirectError($return, 'file');
            }
            if ((int) ($file['size'] ?? 0) > self::MAX_FILE_SIZE) {
                self::redirectError($return, 'too_large');
            }

            $text = (string) file_get_contents((string) ($file['tmp_name'] ?? ''));
            if (trim($text) === '') {
                self::redirectError($return, 'empty');
            }

            $text = self::stripBom($text);
            $delimiterRaw = $_POST['delimiter'] ?? 'auto';
            $delimiter = self::delimiterFromPost(is_scalar($delimiterRaw) ? (string) $delimiterRaw : 'auto', $text);
            $rows = self::parseCsv($text, $delimiter);
            $rows = array_values(array_filter($rows, static function (array $row): bool {
                foreach ($row as $cell) {
                    if (trim((string) $cell) !== '') {
                        return true;
                    }
                }
                return false;
            }));

            if ($rows === []) {
                self::redirectError($return, 'empty');
            }
            if (count($rows) > self::MAX_ROWS + 1) {
                self::redirectError($return, 'rows');
            }

            $headerModeRaw = $_POST['header_mode'] ?? 'auto';
            $headerMode = is_scalar($headerModeRaw) ? (string) $headerModeRaw : 'auto';
            if (!in_array($headerMode, ['auto', 'yes', 'no'], true)) {
                $headerMode = 'auto';
            }

            $hasHeader = $headerMode === 'yes'
                || ($headerMode === 'auto' && self::detectHeader($rows));

            $header = [];
            if ($hasHeader) {
                $firstRow = array_shift($rows) ?? [];
                foreach ($firstRow as $cell) {
                    $header[] = self::cleanCell(is_scalar($cell) ? (string) $cell : '');
                }
            }

            $columnCount = count($header);
            foreach ($rows as $row) {
                $columnCount = max($columnCount, count($row));
            }
            $columnCount = max(1, $columnCount);
            if ($columnCount > self::MAX_COLUMNS) {
                self::redirectError($return, 'columns');
            }
            if (count($rows) > self::MAX_ROWS) {
                self::redirectError($return, 'rows');
            }

            if ($hasHeader) {
                for ($column = count($header); $column < $columnCount; $column++) {
                    $header[] = self::t('column') . ' ' . ($column + 1);
                }
            }

            $dataRows = [];
            foreach ($rows as $row) {
                $cells = [];
                for ($column = 0; $column < $columnCount; $column++) {
                    $cells[] = self::cleanCell((string) ($row[$column] ?? ''));
                }
                $dataRows[] = $cells;
            }

            $db = self::db();
            if ($db === null) {
                self::redirectError($return, 'db');
            }

            $tableIdRaw = $_POST['table_id'] ?? 0;
            $tableId = is_scalar($tableIdRaw) ? (int) $tableIdRaw : 0;
            if ($tableId > 0) {
                $table = self::findTable($tableId);
                if ($table === null) {
                    self::redirectError(['mtb_view' => 'list'], 'not_found');
                }

                $existing = self::decodeData((string) $table['data']);
                $data = [
                    'caption' => (string) ($existing['caption'] ?? ''),
                    'header'  => $hasHeader ? $header : [],
                    'rows'    => $dataRows,
                ];
                $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                if ($json === false) {
                    self::redirectError($return, 'db');
                }

                try {
                    $db->prepare('UPDATE modo_tables SET data = :d, updated_at = CURRENT_TIMESTAMP WHERE id = :id')
                        ->execute([':d' => $json, ':id' => $tableId]);
                } catch (\Throwable $e) {
                    self::redirectError($return, 'db');
                }

                if (class_exists('\Core\PageCache')) {
                    \Core\PageCache::purge();
                }
                if (class_exists('\Core\Audit')) {
                    \Core\Audit::log('modo_tables.import', 'table:' . $tableId, ['rows' => count($dataRows)]);
                }

                self::redirect(self::adminUrl(['mtb_view' => 'edit', 'tid' => $tableId, 'mtb_msg' => 'imported']));
            }

            $nameRaw = $_POST['table_name'] ?? '';
            $name = self::plainText(is_scalar($nameRaw) ? (string) $nameRaw : '', 200);
            if ($name === '') {
                $base = pathinfo((string) ($file['name'] ?? ''), PATHINFO_FILENAME);
                $name = self::plainText($base, 200);
            }
            if ($name === '') {
                $name = self::t('imported_table');
            }

            $slugRaw = $_POST['table_slug'] ?? $name;
            $slug = self::uniqueSlug(is_scalar($slugRaw) ? (string) $slugRaw : $name, 0);
            $data = [
                'caption' => '',
                'header'  => $hasHeader ? $header : [],
                'rows'    => $dataRows,
            ];
            $dataJson = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $settingsJson = json_encode(self::defaultTableSettings(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($dataJson === false || $settingsJson === false) {
                self::redirectError($return, 'db');
            }

            try {
                $stmt = $db->prepare('INSERT INTO modo_tables
                    (slug, name, data, settings, created_by)
                    VALUES (:s, :n, :d, :st, :by)');
                $stmt->execute([
                    ':s' => $slug, ':n' => $name, ':d' => $dataJson, ':st' => $settingsJson,
                    ':by' => class_exists('\Core\Auth') ? \Core\Auth::id() : null,
                ]);
                $newId = (int) $db->lastInsertId();
            } catch (\Throwable $e) {
                self::redirectError($return, 'db');
            }

            if (class_exists('\Core\PageCache')) {
                \Core\PageCache::purge();
            }
            if (class_exists('\Core\Audit')) {
                \Core\Audit::log('modo_tables.import', 'table:' . $newId, ['rows' => count($dataRows)]);
            }

            self::redirect(self::adminUrl(['mtb_view' => 'edit', 'tid' => $newId, 'mtb_msg' => 'imported']));
        }

        private static function handleExport(int $id): void
        {
            if (!\Core\Security::verifyCsrfToken(self::queryString('csrf'))) {
                http_response_code(403);
                echo 'Invalid CSRF token';
                exit;
            }
            if (!self::canManage()) {
                http_response_code(403);
                echo 'Forbidden';
                exit;
            }

            $table = self::findTable($id);
            if ($table === null) {
                http_response_code(404);
                echo 'Table not found';
                exit;
            }

            $data  = self::decodeData((string) $table['data']);
            $rows  = [];
            $header = $data['header'];
            if (self::headerHasContent($header)) {
                $rows[] = $header;
            }
            foreach ($data['rows'] as $row) {
                $rows[] = $row;
            }

            if (class_exists('\Core\Audit')) {
                \Core\Audit::log('modo_tables.export', 'table:' . $id);
            }

            $filename = preg_replace('/[^a-z0-9_-]+/i', '-', (string) $table['slug']);
            if ($filename === '' || $filename === null) {
                $filename = 'table-' . $id;
            }

            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate');

            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            if ($out !== false) {
                foreach ($rows as $row) {
                    $safe = [];
                    foreach ($row as $cell) {
                        $safe[] = self::csvSafe(self::cleanCell((string) $cell));
                    }
                    fputcsv($out, $safe, ',', '"', '');
                }
                fclose($out);
            }
            exit;
        }

        // ---------------------------------------------------------------------
        // Administracja: widoki
        // ---------------------------------------------------------------------

        public static function renderAdmin(): void
        {
            if (!self::canManage()) {
                echo '<div class="card"><p>' . self::esc(self::t('no_access')) . '</p></div>';
                return;
            }

            $view = self::queryString('mtb_view', 'list');
            if (!in_array($view, ['list', 'edit', 'import'], true)) {
                $view = 'list';
            }

            $notice = null;
            $msg = self::queryString('mtb_msg');
            $err = self::queryString('mtb_err');
            $successMap = [
                'saved'    => 'table_saved',
                'deleted'  => 'table_deleted',
                'imported' => 'import_ok',
            ];
            $errorMap = [
                'csrf'      => 'csrf_error',
                'db'        => 'db_error',
                'name'      => 'name_required',
                'columns'   => 'too_many_columns',
                'rows'      => 'too_many_rows',
                'file'      => 'import_file_error',
                'empty'     => 'import_empty',
                'too_large' => 'import_too_large',
                'not_found' => 'table_not_found',
            ];
            if (isset($successMap[$msg])) {
                $notice = ['type' => 'success', 'text' => self::t($successMap[$msg])];
            } elseif (isset($errorMap[$err])) {
                $notice = ['type' => 'error', 'text' => self::t($errorMap[$err])];
            }

            echo '<div class="mtb-admin">';

            echo '<div class="mtb-topbar">';
            echo '<div><h1 class="mtb-title">' . self::esc(self::t('plugin_name')) . '</h1>';
            echo '<p class="mtb-subtitle">' . self::esc(self::t('plugin_desc')) . '</p></div>';
            echo '<div class="mtb-topbar-actions">';
            if ($view !== 'list') {
                echo '<a class="btn btn-secondary" href="' . self::esc(self::adminUrl()) . '">&larr; ' . self::esc(self::t('back_to_tables')) . '</a>';
            }
            echo '<a class="btn btn-primary" href="' . self::esc(self::adminUrl(['mtb_view' => 'edit', 'tid' => 0])) . '">+ ' . self::esc(self::t('new_table')) . '</a>';
            echo '</div></div>';

            echo '<nav class="mtb-tabs" aria-label="' . self::esc(self::t('plugin_name')) . '">';
            foreach ([
                'list'   => self::t('tables'),
                'import' => self::t('import_csv'),
            ] as $tab => $label) {
                $active = ($view === $tab) ? ' is-active' : '';
                echo '<a class="mtb-tab' . $active . '" href="' . self::esc(self::adminUrl(['mtb_view' => $tab])) . '">' . self::esc($label) . '</a>';
            }
            echo '</nav>';

            if ($notice !== null) {
                $class = $notice['type'] === 'success' ? 'mtb-notice--success' : 'mtb-notice--error';
                echo '<div class="mtb-notice ' . $class . '" role="status">' . self::esc($notice['text']) . '</div>';
            }

            switch ($view) {
                case 'edit':
                    self::renderEditor();
                    break;
                case 'import':
                    self::renderImport();
                    break;
                default:
                    self::renderList();
                    break;
            }

            echo '</div>';
        }

        private static function renderList(): void
        {
            $db = self::db();
            if ($db === null) {
                echo '<div class="card mtb-empty">' . self::esc(self::t('db_error')) . '</div>';
                return;
            }

            try {
                $tables = $db->query('SELECT * FROM modo_tables ORDER BY updated_at DESC, id DESC')->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $e) {
                $tables = [];
            }

            if ($tables === []) {
                echo '<div class="card mtb-empty"><p>' . self::esc(self::t('no_tables')) . '</p>';
                echo '<a class="btn btn-primary" href="' . self::esc(self::adminUrl(['mtb_view' => 'edit', 'tid' => 0])) . '">+ ' . self::esc(self::t('new_table')) . '</a></div>';
                return;
            }

            $csrf = \Core\Security::generateCsrfToken();

            echo '<div class="table-container"><table class="pro-table mtb-table">';
            echo '<thead><tr>';
            echo '<th>' . self::esc(self::t('name')) . '</th>';
            echo '<th style="width:120px;">' . self::esc(self::t('dimensions')) . '</th>';
            echo '<th>' . self::esc(self::t('shortcode')) . '</th>';
            echo '<th style="width:150px;">' . self::esc(self::t('updated')) . '</th>';
            echo '<th style="text-align:right;width:240px;">' . self::esc(self::t('actions')) . '</th>';
            echo '</tr></thead><tbody>';

            foreach ($tables as $table) {
                $id    = (int) $table['id'];
                $slug  = (string) $table['slug'];
                $data  = self::decodeData((string) ($table['data'] ?? '{}'));
                $sc    = '[modo_table id="' . $slug . '"]';
                $cols  = count($data['header']);
                foreach ($data['rows'] as $row) {
                    $cols = max($cols, count($row));
                }

                echo '<tr>';
                echo '<td><strong>' . self::esc((string) $table['name']) . '</strong>';
                echo '<div class="mtb-slug">' . self::esc($slug) . '</div>';
                if (trim((string) ($data['caption'] ?? '')) !== '') {
                    echo '<div class="mtb-caption-preview">' . self::esc((string) $data['caption']) . '</div>';
                }
                echo '</td>';
                echo '<td><span class="mtb-count">' . count($data['rows']) . ' × ' . $cols . '</span>';
                echo '<div class="mtb-muted">' . self::esc(self::t('rows_columns')) . '</div></td>';
                echo '<td><div class="mtb-shortcode"><code>' . self::esc($sc) . '</code>';
                echo '<button type="button" class="btn btn-secondary mtb-copy" data-copy="' . self::esc($sc) . '" data-copied="' . self::esc(self::t('copied')) . '">' . self::esc(self::t('copy')) . '</button></div></td>';
                echo '<td><span class="mtb-muted">' . self::esc((string) ($table['updated_at'] ?? '')) . '</span></td>';
                echo '<td style="text-align:right;white-space:nowrap;">';
                echo '<a class="btn btn-secondary" href="' . self::esc(self::adminUrl(['mtb_view' => 'edit', 'tid' => $id])) . '">' . self::esc(self::t('edit')) . '</a> ';
                echo '<a class="btn btn-secondary" href="' . self::esc(self::adminUrl(['mtb_export' => $id, 'csrf' => $csrf])) . '">' . self::esc(self::t('export_csv')) . '</a> ';
                echo '<a class="btn btn-danger-ghost mtb-confirm" href="' . self::esc(self::adminUrl(['mtb_delete' => $id, 'csrf' => $csrf])) . '" data-confirm="' . self::esc(self::t('confirm_delete')) . '">' . self::esc(self::t('delete')) . '</a>';
                echo '</td></tr>';
            }

            echo '</tbody></table></div>';
        }

        private static function renderEditor(): void
        {
            $db  = self::db();
            $tid = self::queryInt('tid');

            $table = null;
            if ($db !== null && $tid > 0) {
                $table = self::findTable($tid);
                if ($table === null) {
                    echo '<div class="card mtb-empty">' . self::esc(self::t('table_not_found')) . '</div>';
                    return;
                }
            }

            $data     = $table !== null
                ? self::decodeData((string) $table['data'])
                : ['caption' => '', 'header' => [self::t('column') . ' 1', self::t('column') . ' 2', self::t('column') . ' 3'], 'rows' => [['', '', ''], ['', '', ''], ['', '', '']]];
            $settings = $table !== null
                ? self::decodeSettings((string) $table['settings'])
                : self::defaultTableSettings();

            $name    = $table !== null ? (string) $table['name'] : '';
            $slug    = $table !== null ? (string) $table['slug'] : '';
            $caption = (string) ($data['caption'] ?? '');
            $header  = $data['header'];
            $rows    = $data['rows'];

            $columnCount = count($header);
            foreach ($rows as $row) {
                $columnCount = max($columnCount, count($row));
            }
            $columnCount = max(1, $columnCount);

            if ($rows === []) {
                $rows = [array_fill(0, $columnCount, '')];
            }

            $csrf = \Core\Security::generateCsrfToken();
            $hasHeaderChecked = $header !== [];

            echo '<form method="post" action="' . self::esc(self::adminUrl()) . '" class="mtb-form">';
            echo '<input type="hidden" name="mtb_action" value="save_table">';
            echo '<input type="hidden" name="mtb_csrf" value="' . self::esc($csrf) . '">';
            echo '<input type="hidden" name="table_id" value="' . $tid . '">';

            echo '<div class="card mtb-card">';
            echo '<h2 class="mtb-card-title">' . self::esc($table !== null ? self::t('edit_table') : self::t('new_table')) . '</h2>';
            echo '<div class="mtb-grid">';
            echo '<div class="form-group"><label class="form-label" for="mtb-name">' . self::esc(self::t('name')) . '</label>';
            echo '<input class="form-control" id="mtb-name" type="text" name="table_name" maxlength="200" required value="' . self::esc($name) . '"></div>';
            echo '<div class="form-group"><label class="form-label" for="mtb-slug">' . self::esc(self::t('slug')) . '</label>';
            echo '<input class="form-control" id="mtb-slug" type="text" name="table_slug" maxlength="200" value="' . self::esc($slug) . '" placeholder="' . self::esc(self::t('slug_help')) . '"></div>';
            echo '</div>';
            echo '<div class="form-group"><label class="form-label" for="mtb-caption">' . self::esc(self::t('caption')) . '</label>';
            echo '<input class="form-control" id="mtb-caption" type="text" name="table_caption" maxlength="500" value="' . self::esc($caption) . '">';
            echo '<p class="mtb-help">' . self::esc(self::t('caption_help')) . '</p></div>';
            echo '</div>';

            echo '<div class="card mtb-card">';
            echo '<div class="mtb-card-head"><h2 class="mtb-card-title">' . self::esc(self::t('data')) . '</h2>';
            echo '<div class="mtb-toolbar">';
            echo '<button type="button" class="btn btn-secondary" data-mtb-add-row>+ ' . self::esc(self::t('add_row')) . '</button>';
            echo '<button type="button" class="btn btn-secondary" data-mtb-add-column>+ ' . self::esc(self::t('add_column')) . '</button>';
            echo '<button type="button" class="btn btn-secondary" data-mtb-remove-column>- ' . self::esc(self::t('remove_column')) . '</button>';
            echo '</div></div>';

            echo '<div class="form-group"><label class="mtb-check"><input type="checkbox" name="has_header" value="1"' . ($hasHeaderChecked ? ' checked' : '') . '> <span>' . self::esc(self::t('header_row')) . '</span></label>';
            echo '<p class="mtb-help">' . self::esc(self::t('header_help')) . '</p></div>';

            echo '<div class="mtb-editor" data-mtb-editor data-remove-row-label="' . self::esc(self::t('remove_row')) . '">';
            echo '<div class="mtb-scroll">';
            echo '<table class="mtb-data-grid" data-mtb-grid>';
            echo '<thead><tr data-mtb-header-row>';
            echo '<th class="mtb-grid-handle">#</th>';
            for ($column = 0; $column < $columnCount; $column++) {
                $value = (string) ($header[$column] ?? '');
                echo '<th><input class="form-control" type="text" name="header[' . $column . ']" value="' . self::esc($value) . '" placeholder="' . self::esc(self::t('header_cell')) . '"></th>';
            }
            echo '<th class="mtb-grid-actions"></th>';
            echo '</tr></thead><tbody>';

            foreach ($rows as $rowIndex => $row) {
                echo '<tr data-mtb-row data-row="' . (int) $rowIndex . '">';
                echo '<td class="mtb-grid-handle"><span data-mtb-row-number>' . ((int) $rowIndex + 1) . '</span></td>';
                for ($column = 0; $column < $columnCount; $column++) {
                    $value = (string) ($row[$column] ?? '');
                    echo '<td><textarea class="form-control mtb-cell" rows="2" name="cell[' . (int) $rowIndex . '][' . $column . ']">' . self::esc($value) . '</textarea></td>';
                }
                echo '<td class="mtb-grid-actions"><button type="button" class="mtb-btn-x" data-mtb-remove-row title="' . self::esc(self::t('remove_row')) . '" aria-label="' . self::esc(self::t('remove_row')) . '">&times;</button></td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
            echo '</div></div>';
            echo '<p class="mtb-help">' . self::esc(self::t('cell_help')) . '</p>';
            echo '</div>';

            echo '<div class="card mtb-card">';
            echo '<h2 class="mtb-card-title">' . self::esc(self::t('appearance')) . '</h2>';
            echo '<div class="mtb-grid">';
            echo '<div class="form-group"><label class="form-label" for="mtb-responsive">' . self::esc(self::t('responsive')) . '</label>';
            echo '<select class="form-control" id="mtb-responsive" name="responsive">';
            foreach (['scroll', 'stack'] as $mode) {
                echo '<option value="' . $mode . '"' . ($settings['responsive'] === $mode ? ' selected' : '') . '>' . self::esc(self::t('responsive_' . $mode)) . '</option>';
            }
            echo '</select></div>';
            echo '<div class="form-group"><label class="form-label" for="mtb-align">' . self::esc(self::t('alignment')) . '</label>';
            echo '<select class="form-control" id="mtb-align" name="align">';
            foreach (['left', 'center', 'right'] as $align) {
                echo '<option value="' . $align . '"' . ($settings['align'] === $align ? ' selected' : '') . '>' . self::esc(self::t('align_' . $align)) . '</option>';
            }
            echo '</select></div>';
            echo '</div>';
            echo '<div class="mtb-checks">';
            foreach (['striped', 'bordered', 'compact'] as $flag) {
                $checked = ($settings[$flag] ?? '0') === '1' ? ' checked' : '';
                echo '<label class="mtb-check"><input type="checkbox" name="' . $flag . '" value="1"' . $checked . '> <span>' . self::esc(self::t($flag)) . '</span></label>';
            }
            echo '</div></div>';

            echo '<div class="mtb-form-actions">';
            echo '<button type="submit" class="btn btn-primary">' . self::esc(self::t('save')) . '</button>';
            echo '<a class="btn btn-secondary" href="' . self::esc(self::adminUrl()) . '">' . self::esc(self::t('cancel')) . '</a>';
            if ($table !== null) {
                echo '<a class="btn btn-danger-ghost mtb-confirm" href="' . self::esc(self::adminUrl(['mtb_delete' => $tid, 'csrf' => $csrf])) . '" data-confirm="' . self::esc(self::t('confirm_delete')) . '">' . self::esc(self::t('delete_table')) . '</a>';
            }
            echo '</div>';
            echo '</form>';

            if ($table !== null) {
                self::renderImportBox($tid, $csrf);
            }
        }

        private static function renderImportBox(int $tableId, string $csrf): void
        {
            echo '<div class="card mtb-card">';
            echo '<h2 class="mtb-card-title">' . self::esc(self::t('import_csv_replace')) . '</h2>';
            echo '<p class="mtb-help">' . self::esc(self::t('import_replace_help')) . '</p>';
            echo '<form method="post" action="' . self::esc(self::adminUrl(['mtb_view' => 'edit', 'tid' => $tableId])) . '" enctype="multipart/form-data" class="mtb-import-inline">';
            echo '<input type="hidden" name="mtb_action" value="import_csv">';
            echo '<input type="hidden" name="mtb_csrf" value="' . self::esc($csrf) . '">';
            echo '<input type="hidden" name="table_id" value="' . $tableId . '">';
            echo '<input type="hidden" name="return_view" value="edit">';
            echo '<div class="mtb-grid">';
            echo '<div class="form-group"><label class="form-label">' . self::esc(self::t('csv_file')) . '</label>';
            echo '<input class="form-control" type="file" name="csv_file" accept=".csv,text/csv" required></div>';
            echo '<div class="form-group"><label class="form-label">' . self::esc(self::t('delimiter')) . '</label>';
            echo '<select class="form-control" name="delimiter">';
            foreach (['auto', 'comma', 'semicolon', 'tab', 'pipe'] as $delimiter) {
                echo '<option value="' . $delimiter . '">' . self::esc(self::t('delimiter_' . $delimiter)) . '</option>';
            }
            echo '</select></div>';
            echo '<div class="form-group"><label class="form-label">' . self::esc(self::t('header_detection')) . '</label>';
            echo '<select class="form-control" name="header_mode">';
            foreach (['auto', 'yes', 'no'] as $mode) {
                echo '<option value="' . $mode . '">' . self::esc(self::t('header_' . $mode)) . '</option>';
            }
            echo '</select></div>';
            echo '</div>';
            echo '<button type="submit" class="btn btn-primary">' . self::esc(self::t('import_csv')) . '</button>';
            echo '</form></div>';
        }

        private static function renderImport(): void
        {
            $csrf = \Core\Security::generateCsrfToken();

            echo '<div class="card mtb-card">';
            echo '<h2 class="mtb-card-title">' . self::esc(self::t('import_csv')) . '</h2>';
            echo '<p class="mtb-help">' . self::esc(self::t('import_help')) . '</p>';
            echo '<form method="post" action="' . self::esc(self::adminUrl(['mtb_view' => 'import'])) . '" enctype="multipart/form-data" class="mtb-form">';
            echo '<input type="hidden" name="mtb_action" value="import_csv">';
            echo '<input type="hidden" name="mtb_csrf" value="' . self::esc($csrf) . '">';
            echo '<input type="hidden" name="return_view" value="import">';
            echo '<div class="mtb-grid">';
            echo '<div class="form-group"><label class="form-label" for="mtb-import-name">' . self::esc(self::t('name')) . '</label>';
            echo '<input class="form-control" id="mtb-import-name" type="text" name="table_name" maxlength="200" placeholder="' . self::esc(self::t('name_from_file')) . '"></div>';
            echo '<div class="form-group"><label class="form-label" for="mtb-import-slug">' . self::esc(self::t('slug')) . '</label>';
            echo '<input class="form-control" id="mtb-import-slug" type="text" name="table_slug" maxlength="200" placeholder="' . self::esc(self::t('slug_help')) . '"></div>';
            echo '<div class="form-group"><label class="form-label" for="mtb-import-file">' . self::esc(self::t('csv_file')) . '</label>';
            echo '<input class="form-control" id="mtb-import-file" type="file" name="csv_file" accept=".csv,text/csv" required></div>';
            echo '<div class="form-group"><label class="form-label" for="mtb-import-delimiter">' . self::esc(self::t('delimiter')) . '</label>';
            echo '<select class="form-control" id="mtb-import-delimiter" name="delimiter">';
            foreach (['auto', 'comma', 'semicolon', 'tab', 'pipe'] as $delimiter) {
                echo '<option value="' . $delimiter . '">' . self::esc(self::t('delimiter_' . $delimiter)) . '</option>';
            }
            echo '</select></div>';
            echo '<div class="form-group"><label class="form-label" for="mtb-import-header">' . self::esc(self::t('header_detection')) . '</label>';
            echo '<select class="form-control" id="mtb-import-header" name="header_mode">';
            echo '<option value="auto">' . self::esc(self::t('header_auto')) . '</option>';
            echo '<option value="yes">' . self::esc(self::t('header_yes')) . '</option>';
            echo '<option value="no">' . self::esc(self::t('header_no')) . '</option>';
            echo '</select></div>';
            echo '</div>';
            echo '<p class="mtb-help">' . self::esc(self::t('limits_help')) . '</p>';
            echo '<button type="submit" class="btn btn-primary">' . self::esc(self::t('import_csv')) . '</button>';
            echo '</form></div>';

            echo '<div class="card mtb-card">';
            echo '<h2 class="mtb-card-title">' . self::esc(self::t('usage')) . '</h2>';
            echo '<p>' . self::esc(self::t('usage_text')) . '</p>';
            echo '<div class="mtb-code-list">';
            echo '<code>[modo_table id=""]</code>';
            echo '<code>&lt;?php echo modo_table(\'\'); ?&gt;</code>';
            echo '</div>';
            echo '</div>';
        }

        // ---------------------------------------------------------------------
        // Frontend
        // ---------------------------------------------------------------------

        public static function filterContent(string $content): string
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                return $content;
            }
            if ($content === '' || stripos($content, '[modo_table') === false) {
                return $content;
            }

            $result = preg_replace_callback('/\[modo_table\b([^\]]*)\]/i', static function (array $matches): string {
                $attrs = self::parseAttributes((string) $matches[1]);
                $slug  = trim((string) ($attrs['id'] ?? $attrs['slug'] ?? ''));
                if ($slug === '') {
                    return '';
                }
                $html = self::renderBySlug($slug, $attrs);
                if ($html !== '') {
                    self::$rendered = true;
                }
                return $html;
            }, $content);

            return $result === null ? $content : $result;
        }

        /** @param array<string,mixed> $args */
        public static function renderBySlug(string $slug, array $args = []): string
        {
            $table = self::findTableBySlug($slug);
            if ($table === null) {
                return '';
            }

            return self::renderTable($table, $args);
        }

        /** @param array<string,mixed> $args */
        public static function renderById(int $id, array $args = []): string
        {
            $table = self::findTable($id);
            if ($table === null) {
                return '';
            }

            return self::renderTable($table, $args);
        }

        /**
         * @param array<string,mixed> $table
         * @param array<string,mixed> $args
         */
        private static function renderTable(array $table, array $args): string
        {
            $data     = self::decodeData((string) ($table['data'] ?? '{}'));
            $settings = self::decodeSettings((string) ($table['settings'] ?? '{}'));

            $responsive = isset($args['responsive']) && is_scalar($args['responsive'])
                ? (string) $args['responsive']
                : $settings['responsive'];
            if (!in_array($responsive, ['scroll', 'stack'], true)) {
                $responsive = 'scroll';
            }

            $align = isset($args['align']) && is_scalar($args['align'])
                ? (string) $args['align']
                : $settings['align'];
            if (!in_array($align, ['left', 'center', 'right'], true)) {
                $align = 'left';
            }

            $striped  = self::argBool($args, 'striped', $settings['striped'] === '1');
            $bordered = self::argBool($args, 'bordered', $settings['bordered'] === '1');
            $compact  = self::argBool($args, 'compact', $settings['compact'] === '1');

            $caption = isset($args['caption']) && is_scalar($args['caption'])
                ? self::plainText((string) $args['caption'], 500)
                : (string) ($data['caption'] ?? '');

            $header = $data['header'];
            $rows   = $data['rows'];

            $columnCount = count($header);
            foreach ($rows as $row) {
                $columnCount = max($columnCount, count($row));
            }
            $columnCount = max(1, $columnCount);

            if ($rows === [] && !self::headerHasContent($header)) {
                return '';
            }

            $classes = ['modo-table'];
            if ($striped) {
                $classes[] = 'modo-table--striped';
            }
            if ($bordered) {
                $classes[] = 'modo-table--bordered';
            }
            if ($compact) {
                $classes[] = 'modo-table--compact';
            }
            $classes[] = 'modo-table--align-' . $align;

            $hasHeaderContent = self::headerHasContent($header);
            $labelHeader = [];
            for ($column = 0; $column < $columnCount; $column++) {
                $labelHeader[$column] = self::cleanCell((string) ($header[$column] ?? ''));
            }

            $regionLabel = $caption !== '' ? $caption : self::plainText((string) ($table['name'] ?? ''), 200);
            $html = '<div class="modo-table-wrap modo-table-wrap--' . $responsive . '" data-modo-table'
                . ($responsive === 'scroll'
                    ? ' tabindex="0" role="region" aria-label="' . self::esc($regionLabel !== '' ? $regionLabel : self::t('table')) . '"'
                    : '')
                . '>';
            $html .= '<table class="' . self::esc(implode(' ', $classes)) . '">';

            if ($caption !== '') {
                $html .= '<caption>' . self::esc($caption) . '</caption>';
            }

            if ($hasHeaderContent) {
                $html .= '<thead><tr>';
                for ($column = 0; $column < $columnCount; $column++) {
                    $html .= '<th scope="col">' . self::outputCell($labelHeader[$column]) . '</th>';
                }
                $html .= '</tr></thead>';
            }

            $html .= '<tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                for ($column = 0; $column < $columnCount; $column++) {
                    $value = (string) ($row[$column] ?? '');
                    $label = $labelHeader[$column] ?? '';
                    $html .= '<td';
                    if ($hasHeaderContent && $label !== '') {
                        $html .= ' data-label="' . self::esc($label) . '"';
                    }
                    $html .= '>' . self::outputCell($value) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></div>';

            if ($html !== '') {
                self::$rendered = true;
            }

            return $html;
        }

        /** @param array<string,mixed> $args */
        private static function argBool(array $args, string $key, bool $default): bool
        {
            if (!array_key_exists($key, $args)) {
                return $default;
            }
            if (is_bool($args[$key])) {
                return $args[$key];
            }
            $value = strtolower(trim((string) $args[$key]));
            if (in_array($value, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($value, ['0', 'false', 'no', 'off'], true)) {
                return false;
            }
            return $default;
        }

        // ---------------------------------------------------------------------
        // Zasoby
        // ---------------------------------------------------------------------

        public static function assetUrl(string $file): string
        {
            $base = class_exists('\Core\Router') ? rtrim(\Core\Router::getBaseSubdirectory(), '/') : '';
            return $base . '/plugins/' . self::ID . '/assets/' . ltrim($file, '/')
                . '?v=' . rawurlencode(self::VERSION);
        }

        public static function headAssets(): void
        {
            if (self::pageMayContain()) {
                self::emitCss();
            }
        }

        public static function footerAssets(): void
        {
            if (self::$rendered || self::pageMayContain()) {
                self::emitCss();
            }
        }

        private static function pageMayContain(): bool
        {
            if (!class_exists('ThemeState')) {
                return false;
            }
            try {
                $content = (string) (\ThemeState::$currentPage['content'] ?? '');
            } catch (\Throwable $e) {
                return false;
            }
            return $content !== '' && stripos($content, '[modo_table') !== false;
        }

        private static function emitCss(): void
        {
            if (self::$cssDone) {
                return;
            }
            self::$cssDone = true;
            echo '<link rel="stylesheet" href="' . self::esc(self::assetUrl('tables.css')) . '">' . PHP_EOL;
        }

        public static function adminAssets(): void
        {
            if (($_GET['id'] ?? '') !== self::ID) {
                return;
            }
            echo '<link rel="stylesheet" href="' . self::esc(self::assetUrl('admin.css')) . '">' . PHP_EOL;
        }

        public static function adminFooterAssets(): void
        {
            if (($_GET['id'] ?? '') !== self::ID) {
                return;
            }
            echo '<script src="' . self::esc(self::assetUrl('admin.js')) . '" defer></script>' . PHP_EOL;
        }

        // ---------------------------------------------------------------------
        // Dane
        // ---------------------------------------------------------------------

        /** @return array<string,mixed>|null */
        private static function findTable(int $id): ?array
        {
            if ($id <= 0) {
                return null;
            }
            $db = self::db();
            if ($db === null) {
                return null;
            }
            try {
                $stmt = $db->prepare('SELECT * FROM modo_tables WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $id]);
                return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        /** @return array<string,mixed>|null */
        private static function findTableBySlug(string $slug): ?array
        {
            $slug = trim($slug);
            if ($slug === '') {
                return null;
            }
            $db = self::db();
            if ($db === null) {
                return null;
            }
            try {
                if (ctype_digit($slug)) {
                    $stmt = $db->prepare('SELECT * FROM modo_tables WHERE id = :id LIMIT 1');
                    $stmt->execute([':id' => (int) $slug]);
                } else {
                    $stmt = $db->prepare('SELECT * FROM modo_tables WHERE slug = :slug COLLATE NOCASE LIMIT 1');
                    $stmt->execute([':slug' => $slug]);
                }
                return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        /** @return array{caption:string,header:array<int,string>,rows:array<int,array<int,string>>} */
        private static function decodeData(string $json): array
        {
            $decoded = json_decode($json, true);
            if (!is_array($decoded)) {
                return ['caption' => '', 'header' => [], 'rows' => []];
            }

            $caption = self::cleanCell((string) ($decoded['caption'] ?? ''));
            $header  = [];
            if (isset($decoded['header']) && is_array($decoded['header'])) {
                foreach (array_slice($decoded['header'], 0, self::MAX_COLUMNS) as $cell) {
                    $header[] = self::cleanCell(is_scalar($cell) ? (string) $cell : '');
                }
            }

            $rows = [];
            if (isset($decoded['rows']) && is_array($decoded['rows'])) {
                foreach (array_slice($decoded['rows'], 0, self::MAX_ROWS) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $cells = [];
                    foreach (array_slice($row, 0, self::MAX_COLUMNS) as $cell) {
                        $cells[] = self::cleanCell(is_scalar($cell) ? (string) $cell : '');
                    }
                    $rows[] = $cells;
                }
            }

            return ['caption' => $caption, 'header' => $header, 'rows' => $rows];
        }

        /** @return array<string,string> */
        private static function decodeSettings(string $json): array
        {
            $settings = self::defaultTableSettings();
            $decoded = json_decode($json, true);
            if (!is_array($decoded)) {
                return $settings;
            }

            $responsive = (string) ($decoded['responsive'] ?? $settings['responsive']);
            if (in_array($responsive, ['scroll', 'stack'], true)) {
                $settings['responsive'] = $responsive;
            }
            $align = (string) ($decoded['align'] ?? $settings['align']);
            if (in_array($align, ['left', 'center', 'right'], true)) {
                $settings['align'] = $align;
            }
            foreach (['striped', 'bordered', 'compact'] as $flag) {
                if (array_key_exists($flag, $decoded)) {
                    $settings[$flag] = !empty($decoded[$flag]) ? '1' : '0';
                }
            }

            return $settings;
        }

        // ---------------------------------------------------------------------
        // CSV
        // ---------------------------------------------------------------------

        private static function stripBom(string $text): string
        {
            if (str_starts_with($text, "\xEF\xBB\xBF")) {
                return substr($text, 3);
            }
            return $text;
        }

        private static function delimiterFromPost(string $mode, string $text): string
        {
            $map = [
                'comma'     => ',',
                'semicolon' => ';',
                'tab'       => "\t",
                'pipe'      => '|',
            ];
            if (isset($map[$mode])) {
                return $map[$mode];
            }
            return self::detectDelimiter($text);
        }

        private static function detectDelimiter(string $text): string
        {
            $line = strtok($text, "\n");
            if ($line === false) {
                $line = $text;
            }

            $candidates = [',' => 0, ';' => 0, "\t" => 0, '|' => 0];
            $inQuotes = false;
            $length = strlen($line);
            for ($i = 0; $i < $length; $i++) {
                $char = $line[$i];
                if ($char === '"') {
                    if ($inQuotes && $i + 1 < $length && $line[$i + 1] === '"') {
                        $i++;
                        continue;
                    }
                    $inQuotes = !$inQuotes;
                    continue;
                }
                if (!$inQuotes && isset($candidates[$char])) {
                    $candidates[$char]++;
                }
            }

            $best = ',';
            $bestCount = 0;
            foreach ($candidates as $delimiter => $count) {
                if ($count > $bestCount) {
                    $best = $delimiter;
                    $bestCount = $count;
                }
            }
            return $best;
        }

        /** @return array<int,array<int,string>> */
        private static function parseCsv(string $text, string $delimiter): array
        {
            $rows = [];
            $row = [];
            $field = '';
            $inQuotes = false;
            $length = strlen($text);

            for ($i = 0; $i < $length; $i++) {
                $char = $text[$i];

                if ($inQuotes) {
                    if ($char === '"') {
                        if ($i + 1 < $length && $text[$i + 1] === '"') {
                            $field .= '"';
                            $i++;
                        } else {
                            $inQuotes = false;
                        }
                    } else {
                        $field .= $char;
                    }
                    continue;
                }

                if ($char === '"' && trim($field) === '') {
                    $field = '';
                    $inQuotes = true;
                    continue;
                }
                if ($char === $delimiter) {
                    $row[] = $field;
                    $field = '';
                    continue;
                }
                if ($char === "\n") {
                    $row[] = $field;
                    $rows[] = $row;
                    $row = [];
                    $field = '';
                    continue;
                }
                if ($char === "\r") {
                    continue;
                }

                $field .= $char;
            }

            if ($field !== '' || $row !== []) {
                $row[] = $field;
                $rows[] = $row;
            }

            foreach ($rows as $index => $values) {
                $rows[$index] = array_map('trim', $values);
            }

            return $rows;
        }

        /** @param array<int,array<int,string>> $rows */
        private static function detectHeader(array $rows): bool
        {
            if (count($rows) < 2) {
                return false;
            }

            $first = $rows[0];
            $nonEmpty = 0;
            $allText = true;
            $unique = [];
            foreach ($first as $cell) {
                $cell = trim((string) $cell);
                if ($cell === '') {
                    continue;
                }
                $nonEmpty++;
                if (preg_match('/^-?\d+(?:[.,]\d+)?$/', $cell)) {
                    $allText = false;
                }
                $unique[$cell] = true;
            }

            if ($nonEmpty === 0 || $nonEmpty < count($first) || !$allText) {
                return false;
            }
            if (count($unique) !== count($first)) {
                return false;
            }

            $second = $rows[1] ?? [];
            foreach ($second as $cell) {
                if (preg_match('/^-?\d+(?:[.,]\d+)?$/', trim((string) $cell))) {
                    return true;
                }
            }

            return true;
        }

        private static function csvSafe(string $value): string
        {
            if ($value === '') {
                return '';
            }
            // Prevent spreadsheet formula injection (=, +, -, @, tab, CR).
            if (preg_match('/^(?:\xEF\xBB\xBF)?[\s]*[=+\-@\t\r]/u', $value)) {
                return "'" . $value;
            }
            return $value;
        }

        // ---------------------------------------------------------------------
        // Sanityzacja i pomocnicze
        // ---------------------------------------------------------------------

        private static function cleanCell(string $value): string
        {
            $value = str_replace(["\r\n", "\r"], "\n", $value);
            if (function_exists('mb_check_encoding') && !mb_check_encoding($value, 'UTF-8')) {
                $value = (string) mb_convert_encoding($value, 'UTF-8', 'UTF-8');
            }
            $value = strip_tags($value);
            $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
            $value = (string) preg_replace("/\n{3,}/", "\n\n", $value);
            return trim($value);
        }

        private static function outputCell(string $value): string
        {
            $value = self::cleanCell($value);
            return nl2br(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
        }

        private static function plainText(string $value, int $maxLength): string
        {
            if (function_exists('mb_check_encoding') && !mb_check_encoding($value, 'UTF-8')) {
                $value = (string) mb_convert_encoding($value, 'UTF-8', 'UTF-8');
            }
            $value = strip_tags($value);
            $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
            $value = trim($value);
            if (function_exists('mb_substr')) {
                $value = mb_substr($value, 0, $maxLength, 'UTF-8');
            } else {
                $value = substr($value, 0, $maxLength);
            }
            return $value;
        }

        private static function headerHasContent(array $header): bool
        {
            foreach ($header as $cell) {
                if (trim((string) $cell) !== '') {
                    return true;
                }
            }
            return false;
        }

        private static function slugify(string $text): string
        {
            if (class_exists('\Core\Slug')) {
                return \Core\Slug::slugify($text, 'table');
            }

            $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
            $map = [
                'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
                'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
                'Ą' => 'a', 'Ć' => 'c', 'Ę' => 'e', 'Ł' => 'l', 'Ń' => 'n',
                'Ó' => 'o', 'Ś' => 's', 'Ź' => 'z', 'Ż' => 'z',
                'ß' => 'ss', 'æ' => 'ae', 'ø' => 'o', 'å' => 'a',
            ];
            $text = strtr($text, $map);
            $text = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT', $text) : $text;
            $text = strtolower($text);
            $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
            $text = trim($text, '-');
            return $text !== '' ? $text : 'table';
        }

        private static function uniqueSlug(string $slug, int $ignoreId): string
        {
            $db = self::db();
            $base = self::slugify($slug);
            $candidate = $base;
            $i = 2;

            while ($db !== null) {
                try {
                    $stmt = $db->prepare('SELECT id FROM modo_tables WHERE slug = :s AND id <> :id LIMIT 1');
                    $stmt->execute([':s' => $candidate, ':id' => $ignoreId]);
                    if ($stmt->fetchColumn() === false) {
                        break;
                    }
                } catch (\Throwable $e) {
                    break;
                }
                $candidate = $base . '-' . $i;
                $i++;
            }

            return $candidate;
        }

        /** @return array<string,string> */
        private static function parseAttributes(string $raw): array
        {
            $attrs = [];
            if (preg_match_all(
                '/([a-zA-Z_][a-zA-Z0-9_-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/',
                $raw,
                $matches,
                PREG_SET_ORDER
            )) {
                foreach ($matches as $match) {
                    $key = strtolower((string) $match[1]);
                    $value = $match[2] ?? '';
                    if ($value === '') {
                        $value = $match[3] ?? '';
                    }
                    if ($value === '') {
                        $value = $match[4] ?? '';
                    }
                    $attrs[$key] = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
            return $attrs;
        }

        private static function queryString(string $key, string $default = ''): string
        {
            $value = $_GET[$key] ?? $default;
            return is_scalar($value) ? (string) $value : $default;
        }

        private static function queryInt(string $key, int $default = 0): int
        {
            $value = $_GET[$key] ?? $default;
            return is_scalar($value) ? (int) $value : $default;
        }

        /** @param array<string,mixed> $params */
        private static function adminUrl(array $params = []): string
        {
            $base = class_exists('\Core\Router') ? rtrim(\Core\Router::getBaseSubdirectory(), '/') : '';
            return $base . '/admin/plugins.php?' . http_build_query(array_merge(['id' => self::ID], $params), '', '&', PHP_QUERY_RFC3986);
        }

        /** @param array<string,mixed> $params */
        private static function redirectError(array $params, string $code): void
        {
            self::redirect(self::adminUrl(array_merge($params, ['mtb_err' => $code])));
        }

        private static function redirect(string $url): void
        {
            if (!headers_sent()) {
                header('Location: ' . $url, true, 303);
            }
            exit;
        }

        private static function esc(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        private static function loadLanguage(): void
        {
            $locale = 'pl';
            if (class_exists('\Core\I18n')) {
                $locale = (defined('IN_ADMIN') && IN_ADMIN === true)
                    ? \Core\I18n::getAdminLocale()
                    : \Core\I18n::getLocale();
            }
            $locale = substr(strtolower($locale), 0, 2);
            self::$language = in_array($locale, ['pl', 'en'], true) ? $locale : 'pl';

            $file = __DIR__ . '/assets/lang/' . self::$language . '.php';
            if (is_file($file)) {
                $dict = include $file;
                self::$dictionary = is_array($dict) ? $dict : [];
            } else {
                self::$dictionary = [];
            }
        }

        public static function t(string $key): string
        {
            if (self::$dictionary === null) {
                self::loadLanguage();
            }
            return (string) (self::$dictionary[$key] ?? $key);
        }
    }

    if (!function_exists('modo_table')) {
        /**
         * Template helper: renders a table by slug (or numeric ID).
         *
         * @param array<string,mixed> $args
         */
        function modo_table(string $slug, array $args = []): string
        {
            if (trim($slug) === '') {
                return '';
            }
            if (ctype_digit(trim($slug))) {
                return ModoTables::renderById((int) trim($slug), $args);
            }
            return ModoTables::renderBySlug($slug, $args);
        }
    }

    ModoTables::init();
}
