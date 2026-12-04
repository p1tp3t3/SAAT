import { useMemo, useState } from 'react';

/** The text a rendered cell shows (strings inside elements, or a component's label / primary / value). */
export function textOf(node) {
    if (node === null || node === undefined || typeof node === 'boolean') {
        return '';
    }
    if (typeof node === 'string' || typeof node === 'number') {
        return String(node);
    }
    if (Array.isArray(node)) {
        return node.map(textOf).join(' ').trim();
    }
    if (typeof node === 'object' && node.props) {
        const { children, label, primary, value, title } = node.props;
        return textOf(children ?? label ?? primary ?? value ?? title);
    }
    return '';
}

/** Whether a column can be sorted: every column with a heading, except actions (or `sortable: false`). */
export const isSortable = (column) => column.sortable !== false && column.key !== 'actions' && Boolean(textOf(column.label));

/** What a row is sorted by in a column: column.sortValue(row), else its raw value, else the text it shows. */
export function sortValue(column, row) {
    if (column.sortValue) {
        return column.sortValue(row);
    }
    const raw = row?.[column.key];
    if (typeof raw === 'number' || typeof raw === 'string' || typeof raw === 'boolean') {
        return raw;
    }
    return column.render ? textOf(column.render(row)) : '';
}

const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
const EMPTY = new Set(['', '—', '-', 'N/A', 'n/a']);
const UNITS = { '%': 1, m: 1, km: 1000, s: 1 };

/** "1,250", "85%", "12.5 m", "1.2 km" → a number (null when it is not one). */
function asNumber(value) {
    if (typeof value === 'number') {
        return value;
    }
    if (typeof value === 'boolean') {
        return value ? 1 : 0;
    }
    const match = /^([-+]?[\d,]*\.?\d+)\s*(%|m|km|s)?$/i.exec(String(value).trim());
    return match ? parseFloat(match[1].replace(/,/g, '')) * (UNITS[(match[2] ?? '').toLowerCase()] ?? 1) : null;
}

/** A date written as text ("Dec 03, 2026", "2026-12-03 08:00"); null when it is not one. */
function asDate(value) {
    if (typeof value !== 'string' || !/[a-z]{3}|\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}\/\d{2,4}/i.test(value)) {
        return null;
    }
    const time = Date.parse(value.replace(' · ', ' '));
    return Number.isNaN(time) ? null : time;
}

/** Ascending comparison of two cell values; empty values always go last. */
export function compareValues(a, b) {
    const emptyA = a === null || a === undefined || EMPTY.has(String(a).trim());
    const emptyB = b === null || b === undefined || EMPTY.has(String(b).trim());
    if (emptyA || emptyB) {
        return emptyA === emptyB ? 0 : emptyA ? 1 : -1;
    }
    const [numberA, numberB] = [asNumber(a), asNumber(b)];
    if (numberA !== null && numberB !== null) {
        return numberA - numberB;
    }
    const [dateA, dateB] = [asDate(a), asDate(b)];
    if (dateA !== null && dateB !== null) {
        return dateA - dateB;
    }
    return collator.compare(String(a), String(b));
}

/**
 * Sorting by one column: a click sorts ascending, the next descending, the third goes back to the original order.
 * Returns the sorted rows, the column and direction, and toggle(key).
 */
export function useTableSort(rows, columns) {
    const [sort, setSort] = useState({ key: null, order: 'asc' });

    const sorted = useMemo(() => {
        const column = columns.find((item) => item.key === sort.key);
        if (!column) {
            return rows;
        }
        const direction = sort.order === 'asc' ? 1 : -1;
        return rows
            .map((row, index) => ({ row, index, value: sortValue(column, row) }))
            .sort((a, b) => {
                const result = compareValues(a.value, b.value);
                // empty values stay last in both directions; ties keep their order
                const emptyLast = (a.value === null || EMPTY.has(String(a.value ?? '').trim())) !== (b.value === null || EMPTY.has(String(b.value ?? '').trim()));
                return (emptyLast ? result : result * direction) || a.index - b.index;
            })
            .map((item) => item.row);
    }, [rows, columns, sort]);

    const toggle = (key) => setSort((current) => (current.key !== key ? { key, order: 'asc' } : current.order === 'asc' ? { key, order: 'desc' } : { key: null, order: 'asc' }));

    return { sorted, orderBy: sort.key, order: sort.order, toggle };
}
