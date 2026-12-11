# Modo Tables

[English version](README.en.md)

Semantyczne tabele dla **Modo CMS 3.x**. Wtyczka przechowuje dane w SQLite,
renderuje poprawny HTML (`caption`, `thead`, `tbody`, `scope="col"`) i oferuje
responsywny tryb przewijania lub stosu. Import i eksport CSV działają bez
Composera i bez CDN.

Repozytorium: [ModoCMS-Plugins/plugin-modo-tables](https://github.com/ModoCMS-Plugins/plugin-modo-tables)

☕ Wsparcie: [ko-fi.com/multicolorplugins](https://ko-fi.com/multicolorplugins)

---

## 1. Instalacja

1. Pobierz repozytorium (**Code → Download ZIP**) albo sklonuj je.
2. Skopiuj **zawartość** archiwum do katalogu `plugins/modo-tables/` w instalacji Modo CMS:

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

3. W panelu otwórz **Wtyczki → Wtyczki** i włącz **Modo Tables**.
4. Otwórz **Wtyczki → Modo Tables** (lub pozycję **Tabele** w menu).
5. Wyczyść cache stron (Panel → Cache), jeśli jest włączony.

Wymagania: PHP 8.0+, Modo CMS 3.0+.

---

## 2. Funkcje

- tworzenie, edycja i usuwanie tabel,
- opcjonalny wiersz nagłówka z `scope="col"`,
- podpis tabeli (`caption`),
- edycja komórek z zachowaniem znaków nowej linii,
- tryb responsywny: poziome przewijanie albo stos kart na wąskich ekranach,
- paski naprzemienne, obramowanie i kompaktowe odstępy,
- wyrównanie tekstu do lewej, środka lub prawej,
- import CSV: BOM UTF-8, automatyczny separator, automatyczne wykrywanie nagłówka,
- eksport CSV z BOM UTF-8 i ochroną przed wstrzykiwaniem formuł,
- shortcode `[modo_table id="slug"]`,
- funkcja szablonu `modo_table(string $slug, array $args = []): string`,
- komórki są czystym tekstem — HTML jest usuwany, nowe linie są zachowane,
- limity importu: 50 kolumn, 1000 wierszy, 2 MB,
- polski i angielski interfejs,
- zero zewnętrznych zależności.

---

## 3. Shortcode

```text
[modo_table id="cennik"]
```

| Atrybut | Znaczenie |
| --- | --- |
| `id` | Slug tabeli (lub ID liczbowe). |
| `responsive` | `scroll` lub `stack` — nadpisuje ustawienie tabeli. |
| `striped` | `1`/`0` — paski naprzemienne. |
| `bordered` | `1`/`0` — obramowanie komórek. |
| `compact` | `1`/`0` — kompaktowe odstępy. |
| `align` | `left`, `center` lub `right`. |
| `caption` | Podpis nadpisujący podpis zapisany w tabeli. |

Przykład:

```text
[modo_table id="cennik" striped="1" bordered="0" responsive="stack"]
```

---

## 4. Funkcja szablonu

```php
<?php echo modo_table('cennik', ['responsive' => 'scroll', 'compact' => true]); ?>
```

Funkcja zwraca gotowy, bezpieczny HTML. Nie należy go ponownie escapować.

---

## 5. Panel administracyjny

- **Tabele** — lista z rozmiarem, shortcode, datą aktualizacji i akcjami.
- **Edycja** — nazwa, slug, podpis, nagłówek, komórki i wygląd.
- **Import CSV** — nowa tabela z pliku CSV.
- **Import w edytorze** — zastąpienie danych istniejącej tabeli, z zachowaniem nazwy, sluga, podpisu i ustawień wyglądu.
- **Eksport CSV** — pobranie tabeli z zachowaniem nagłówka.

Wymagane uprawnienie: `manage_pages` albo `manage_settings`. Każda operacja
zapisująca jest chroniona tokenem CSRF, a po zapisie panel wraca do właściwego
widoku z komunikatem (PRG).

---

## 6. CSV — szczegóły

- Obsługiwany jest BOM UTF-8 na początku pliku.
- Separator: przecinek, średnik, tabulator, pionowa kreska lub automatyczne wykrywanie na podstawie pierwszego wiersza.
- Nagłówek: automatyczne wykrywanie, wymuszenie „tak” lub „nie”.
- Puste wiersze są pomijane.
- Wiersze są uzupełniane do liczby kolumn; brakujące nagłówki otrzymują nazwy `Kolumna N`.
- Import odrzuca pliki większe niż 2 MB oraz dane przekraczające 50 kolumn lub 1000 wierszy.
- Eksport poprzedza znaki `=`, `+`, `-`, `@`, tabulator i CR apostrofem, aby zapobiec wstrzykiwaniu formuł w arkuszach kalkulacyjnych.

---

## 7. Bezpieczeństwo i dane

- Wszystkie komórki są traktowane jako tekst. Tagi HTML są usuwane już przy zapisie, a przy renderowaniu dane są ponownie czyszczone i escapowane.
- Znaki nowej linii są dozwolone i renderowane jako `<br>`.
- Wszystkie atrybuty i treści poza komórkami są escapowane.
- Tabela: `modo_tables` (kolumny `data` i `settings` zawierają JSON). Wersja schematu jest zapisana w kluczu `mtb_schema_version` tabeli `settings`.
- Dezaktywacja wtyczki niczego nie usuwa. Aby usunąć dane, usuń tabelę `modo_tables` oraz klucze `mtb_*` z tabeli `settings`.

---

## 8. Ograniczenia

- Edytor nie obsługuje scalania komórek, zagnieżdżonych tabel ani formatowania WYSIWYG.
- Brak historii wersji tabeli; zmiany są nadpisywane.
- Import CSV nie zapisuje podpisu tabeli — podpis ustawia się w edytorze.
- W trybie stosu tabela zachowuje semantykę tabeli, ale wizualnie zmienia układ na karty.
- Limity 50 kolumn / 1000 wierszy są celowe, aby zachować wydajność SQLite i rozsądny rozmiar HTML.

---

## Inspiracja

- **GS Tables** — **Rusty Hill**, [repo](https://github.com/GetSimpleCMS-CE-plugins/plugin-GS_Tables). Inspiracja funkcjonalna; implementacja dla Modo CMS została napisana od zera i nie kopiuje kodu oryginału.

## 9. Licencja

MIT — szczegóły w pliku [LICENSE](LICENSE).
