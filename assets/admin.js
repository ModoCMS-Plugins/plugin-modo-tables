/* Modo Tables - admin editor enhancements */
(function () {
    'use strict';

    function each(list, callback) {
        Array.prototype.forEach.call(list, callback);
    }

    function boot() {
        each(document.querySelectorAll('.mtb-copy'), function (button) {
            button.addEventListener('click', function () {
                var text = button.getAttribute('data-copy') || '';
                var copied = button.getAttribute('data-copied') || 'OK';
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(text);
                }
                var original = button.textContent;
                button.textContent = copied;
                window.setTimeout(function () {
                    button.textContent = original;
                }, 1500);
            });
        });

        each(document.querySelectorAll('.mtb-confirm'), function (link) {
            link.addEventListener('click', function (event) {
                if (!window.confirm(link.getAttribute('data-confirm') || 'Are you sure?')) {
                    event.preventDefault();
                }
            });
        });

        var editor = document.querySelector('[data-mtb-editor]');
        if (!editor) {
            return;
        }

        var removeRowLabel = editor.getAttribute('data-remove-row-label') || 'Remove row';
        var tbody = editor.querySelector('tbody');
        var headerRow = editor.querySelector('[data-mtb-header-row]');
        var addRowButton = document.querySelector('[data-mtb-add-row]');
        var addColumnButton = document.querySelector('[data-mtb-add-column]');
        var removeColumnButton = document.querySelector('[data-mtb-remove-column]');

        function columnIndexes() {
            var found = {};

            each(editor.querySelectorAll('input[name^="header["]'), function (input) {
                var match = input.name.match(/\[(\d+)\]/);
                if (match) {
                    found[parseInt(match[1], 10)] = true;
                }
            });

            each(editor.querySelectorAll('textarea[name^="cell["]'), function (area) {
                var match = area.name.match(/\[(\d+)\]\[(\d+)\]/);
                if (match) {
                    found[parseInt(match[2], 10)] = true;
                }
            });

            var indexes = Object.keys(found).map(Number).sort(function (a, b) { return a - b; });
            return indexes.length ? indexes : [0];
        }

        function maxRowIndex() {
            var max = -1;
            each(editor.querySelectorAll('tr[data-mtb-row]'), function (row) {
                var value = parseInt(row.getAttribute('data-row') || '0', 10);
                if (!isNaN(value) && value > max) {
                    max = value;
                }
            });
            return max;
        }

        function renumberRows() {
            if (!tbody) {
                return;
            }
            var rows = tbody.querySelectorAll('tr[data-mtb-row]');
            each(rows, function (row, index) {
                var number = row.querySelector('[data-mtb-row-number]');
                if (number) {
                    number.textContent = String(index + 1);
                }
            });
        }

        function createCell(rowIndex, columnIndex) {
            var td = document.createElement('td');
            var area = document.createElement('textarea');
            area.className = 'form-control mtb-cell';
            area.rows = 2;
            area.name = 'cell[' + rowIndex + '][' + columnIndex + ']';
            td.appendChild(area);
            return td;
        }

        function createRemoveRowButton() {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'mtb-btn-x';
            button.setAttribute('data-mtb-remove-row', '');
            button.setAttribute('aria-label', removeRowLabel);
            button.title = removeRowLabel;
            button.textContent = '\u00d7';
            return button;
        }

        function addRow() {
            if (!tbody) {
                return;
            }

            var rowIndex = maxRowIndex() + 1;
            if (rowIndex < 1) {
                rowIndex = 1;
            }

            var tr = document.createElement('tr');
            tr.setAttribute('data-mtb-row', '');
            tr.setAttribute('data-row', String(rowIndex));

            var handle = document.createElement('td');
            handle.className = 'mtb-grid-handle';
            var number = document.createElement('span');
            number.setAttribute('data-mtb-row-number', '');
            handle.appendChild(number);
            tr.appendChild(handle);

            var columns = columnIndexes();
            each(columns, function (column) {
                tr.appendChild(createCell(rowIndex, column));
            });

            var actions = document.createElement('td');
            actions.className = 'mtb-grid-actions';
            actions.appendChild(createRemoveRowButton());
            tr.appendChild(actions);

            tbody.appendChild(tr);
            renumberRows();

            var first = tr.querySelector('textarea');
            if (first) {
                first.focus();
            }
        }

        function addColumn() {
            var columns = columnIndexes();
            var newColumn = columns[columns.length - 1] + 1;

            if (headerRow) {
                var actionsHeader = headerRow.querySelector('.mtb-grid-actions');
                var th = document.createElement('th');
                var input = document.createElement('input');
                input.type = 'text';
                input.className = 'form-control';
                input.name = 'header[' + newColumn + ']';
                th.appendChild(input);
                headerRow.insertBefore(th, actionsHeader || null);
            }

            each(editor.querySelectorAll('tr[data-mtb-row]'), function (row) {
                var rowIndex = row.getAttribute('data-row') || '0';
                var actions = row.querySelector('.mtb-grid-actions');
                var td = createCell(rowIndex, newColumn);
                row.insertBefore(td, actions || null);
            });
        }

        function removeLastColumn() {
            var columns = columnIndexes();
            if (columns.length <= 1) {
                return;
            }
            var target = columns[columns.length - 1];

            each(editor.querySelectorAll('input[name="header[' + target + ']"]'), function (input) {
                var cell = input.closest('th');
                if (cell) {
                    cell.parentNode.removeChild(cell);
                }
            });

            each(editor.querySelectorAll('textarea[name^="cell["]'), function (area) {
                var match = area.name.match(/\[(\d+)\]\[(\d+)\]/);
                if (!match || parseInt(match[2], 10) !== target) {
                    return;
                }
                var cell = area.closest('td');
                if (cell) {
                    cell.parentNode.removeChild(cell);
                }
            });
        }

        function removeRow(button) {
            var row = button.closest('tr[data-mtb-row]');
            if (!row || !tbody) {
                return;
            }

            var rows = tbody.querySelectorAll('tr[data-mtb-row]');
            if (rows.length <= 1) {
                each(row.querySelectorAll('textarea'), function (area) {
                    area.value = '';
                });
                each(row.querySelectorAll('input[type="text"]'), function (input) {
                    input.value = '';
                });
                return;
            }

            tbody.removeChild(row);
            renumberRows();
        }

        if (addRowButton) {
            addRowButton.addEventListener('click', addRow);
        }
        if (addColumnButton) {
            addColumnButton.addEventListener('click', addColumn);
        }
        if (removeColumnButton) {
            removeColumnButton.addEventListener('click', removeLastColumn);
        }

        editor.addEventListener('click', function (event) {
            var button = event.target.closest('[data-mtb-remove-row]');
            if (button) {
                removeRow(button);
            }
        });

        renumberRows();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
