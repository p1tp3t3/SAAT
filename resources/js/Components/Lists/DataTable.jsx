import { isSortable, useTableSort } from '@/Components/Lists/tableSort';
import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import IconButton from '@mui/material/IconButton';
import InputAdornment from '@mui/material/InputAdornment';
import Paper from '@mui/material/Paper';
import Table from '@mui/material/Table';
import TableBody from '@mui/material/TableBody';
import TableCell from '@mui/material/TableCell';
import TableContainer from '@mui/material/TableContainer';
import TableHead from '@mui/material/TableHead';
import TablePagination from '@mui/material/TablePagination';
import TableRow from '@mui/material/TableRow';
import TableSortLabel from '@mui/material/TableSortLabel';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useTheme } from '@mui/material/styles';
import useMediaQuery from '@mui/material/useMediaQuery';
import { useEffect, useMemo, useState } from 'react';

/** Every text / number in a row (and one level of nested objects), lower-cased, for the search box. */
function rowText(row, depth = 0) {
    if (row === null || row === undefined) {
        return '';
    }
    if (typeof row === 'string' || typeof row === 'number') {
        return String(row).toLowerCase();
    }
    if (depth > 2 || typeof row !== 'object') {
        return '';
    }
    return Object.values(row)
        .map((value) => rowText(value, depth + 1))
        .join(' ');
}

/** A sortable column heading (MUI TableSortLabel): ascending, descending, then back to the original order. */
export function SortHeading({ column, orderBy, order, onSort }) {
    if (!isSortable(column)) {
        return column.label;
    }
    const active = orderBy === column.key;

    return (
        <TableSortLabel active={active} direction={active ? order : 'asc'} onClick={() => onSort(column.key)}>
            {column.label}
        </TableSortLabel>
    );
}

/** The "#" heading and cell: the row's position in the list as shown (after search and sort). */
export const numberHeadSx = { width: 56, whiteSpace: 'nowrap', color: 'text.secondary' };
export const numberCellSx = { width: 56, color: 'text.secondary', fontVariantNumeric: 'tabular-nums' };

/**
 * Reusable table (MUI Table) for every list in SAAT. It searches, sorts and pages its rows itself (in the browser).
 * Every table starts with a "#" column, and every column with a heading sorts (click: ascending, again: descending,
 * a third time: the original order).
 *
 * columns: [{ key, label, render?: (row) => node, width?, sx?, cellSx?, sortValue?: (row) => value, sortable? }]
 *          without `render`, row[key] is shown. Sorting uses sortValue, else row[key], else the text the cell shows.
 *          Every column starts on the left, with its heading.
 * rows:    every row (the table filters and pages them); getRowKey picks the React key (default row.id).
 * empty:   text or node shown when there are no rows.
 * title / action: toolbar content on the left / right (after the search box); filter: a control before the search box
 * (e.g. the program picker).
 * countLabel: text in place of "N records" (e.g. when a row is a total).
 * searchable: show the search box (default on). searchText(row): the text a row is searched by (default: all its values).
 * pageSize: rows per page (default 10); `paginated={false}` shows every row.
 * bare:    no Paper (when the table sits inside another card).
 * rowProps(row): extra props for a <TableRow> (sx, onClick...).
 * numbered: the "#" column (default on).
 * stackBelow: a breakpoint ('sm', 'md'); on screens narrower than it each row is a card instead (a phone): the first
 *          column as its title, the 'actions' column beside it, every other column a label and its value under it.
 */
export default function DataTable({
    columns,
    rows = [],
    getRowKey = (row) => row.id,
    empty = 'No records found.',
    title,
    action,
    filter,
    searchable = true,
    searchPlaceholder = 'Search...',
    countLabel,
    searchText = rowText,
    paginated = true,
    pageSize = 10,
    bare = false,
    maxHeight,
    size = 'medium',
    rowProps,
    numbered = true,
    stackBelow,
    sx,
}) {
    const theme = useTheme();
    const stacked = useMediaQuery(theme.breakpoints.down(stackBelow ?? 'xs'), { noSsr: true }) && Boolean(stackBelow);
    const [term, setTerm] = useState('');
    const [page, setPage] = useState(0);
    const [perPage, setPerPage] = useState(pageSize);

    const query = term.trim().toLowerCase();
    const filtered = useMemo(() => (query ? rows.filter((row) => searchText(row).includes(query)) : rows), [rows, query, searchText]);

    const { sorted, orderBy, order, toggle } = useTableSort(filtered, columns);

    // Back to the first page when the search or the sort changes; stay on a page that still exists when rows change.
    useEffect(() => setPage(0), [query, orderBy, order]);
    const lastPage = Math.max(0, Math.ceil(filtered.length / perPage) - 1);
    const currentPage = Math.min(page, lastPage);
    const offset = paginated ? currentPage * perPage : 0;
    const visible = paginated ? sorted.slice(offset, offset + perPage) : sorted;

    const toolbar = (title || action || filter || searchable) && (
        <Box
            sx={{
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'space-between',
                gap: 2,
                flexWrap: 'wrap',
                px: { xs: 2, sm: 3 },
                py: 2,
                borderBottom: 1,
                borderColor: 'divider',
            }}
        >
            <Box sx={{ display: 'flex', alignItems: 'baseline', gap: 1, minWidth: 0 }}>
                {typeof title === 'string' ? (
                    <Typography sx={{ fontWeight: 600, fontSize: '1rem' }} component="h3">
                        {title}
                    </Typography>
                ) : (
                    title
                )}
                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                    {countLabel ?? `${query ? `${filtered.length} of ${rows.length}` : rows.length} ${rows.length === 1 ? 'record' : 'records'}`}
                </Typography>
            </Box>
            <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5, flexWrap: 'wrap', flex: { xs: '1 1 100%', sm: '0 1 auto' } }}>
                {filter}
                {searchable && (
                    <TextField
                        size="small"
                        value={term}
                        onChange={(event) => setTerm(event.target.value)}
                        placeholder={searchPlaceholder}
                        sx={{ width: { xs: '100%', sm: 280 } }}
                        slotProps={{
                            htmlInput: { 'aria-label': searchPlaceholder },
                            input: {
                                startAdornment: (
                                    <InputAdornment position="start">
                                        <Icon name="search" className="h-4 w-4" />
                                    </InputAdornment>
                                ),
                                endAdornment: term && (
                                    <InputAdornment position="end">
                                        <IconButton size="small" edge="end" aria-label="Clear search" onClick={() => setTerm('')}>
                                            <Icon name="x" className="h-4 w-4" />
                                        </IconButton>
                                    </InputAdornment>
                                ),
                            },
                        }}
                    />
                )}
                {action}
            </Box>
        </Box>
    );

    const [first, ...others] = columns;
    const actions = others.find((column) => column.key === 'actions');
    const cell = (column, row) => (column.render ? column.render(row) : (row[column.key] ?? '—'));
    const cards = (
        <Box component="ul" sx={{ listStyle: 'none', m: 0, p: 0 }}>
            {visible.length === 0 ? (
                <Box component="li" sx={{ py: 5, px: 2, textAlign: 'center', color: 'text.secondary' }}>
                    {query ? `No results for "${term.trim()}".` : empty}
                </Box>
            ) : (
                visible.map((row) => (
                    <Box component="li" key={getRowKey(row)} sx={{ px: 2, py: 1.75, borderBottom: 1, borderColor: 'divider', '&:last-of-type': { borderBottom: 0 } }}>
                        <Box sx={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 1 }}>
                            <Box sx={{ minWidth: 0, ...first.cellSx }}>{cell(first, row)}</Box>
                            {actions && <Box sx={{ flexShrink: 0 }}>{cell(actions, row)}</Box>}
                        </Box>
                        <Box sx={{ mt: 1, display: 'grid', gridTemplateColumns: 'auto minmax(0, 1fr)', columnGap: 2, rowGap: 0.75, alignItems: 'center' }}>
                            {others
                                .filter((column) => column !== actions)
                                .map((column) => (
                                    <Box key={column.key} sx={{ display: 'contents' }}>
                                        <Typography variant="caption" sx={{ color: 'text.secondary', whiteSpace: 'nowrap' }}>
                                            {column.label}
                                        </Typography>
                                        <Box sx={{ minWidth: 0, typography: 'body2', ...column.cellSx, whiteSpace: 'normal' }}>{cell(column, row)}</Box>
                                    </Box>
                                ))}
                        </Box>
                    </Box>
                ))
            )}
        </Box>
    );

    const table = (
        <>
            {toolbar}
            {stacked ? (
                cards
            ) : (
                <TableContainer sx={{ maxHeight }}>
                    <Table size={size} stickyHeader={Boolean(maxHeight)}>
                        <TableHead>
                            <TableRow>
                                {numbered && <TableCell sx={numberHeadSx}>#</TableCell>}
                                {columns.map((column) => (
                                    <TableCell
                                        key={column.key}
                                        sortDirection={orderBy === column.key ? order : false}
                                        sx={{ width: column.width, whiteSpace: 'nowrap', ...column.sx }}
                                    >
                                        <SortHeading column={column} orderBy={orderBy} order={order} onSort={toggle} />
                                    </TableCell>
                                ))}
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {visible.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={columns.length + (numbered ? 1 : 0)} align="center" sx={{ py: 5, color: 'text.secondary' }}>
                                        {query ? `No results for "${term.trim()}".` : empty}
                                    </TableCell>
                                </TableRow>
                            ) : (
                                visible.map((row, index) => (
                                    <TableRow key={getRowKey(row)} hover {...(rowProps ? rowProps(row) : {})}>
                                        {numbered && <TableCell sx={numberCellSx}>{offset + index + 1}</TableCell>}
                                        {columns.map((column) => (
                                            <TableCell key={column.key} sx={column.cellSx}>
                                                {column.render ? column.render(row) : (row[column.key] ?? '—')}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TableContainer>
            )}
            {paginated && filtered.length > 0 && (
                <TablePagination
                    component="div"
                    count={filtered.length}
                    page={currentPage}
                    onPageChange={(event, next) => setPage(next)}
                    rowsPerPage={perPage}
                    onRowsPerPageChange={(event) => {
                        setPerPage(Number(event.target.value));
                        setPage(0);
                    }}
                    rowsPerPageOptions={[5, 10, 25, 50]}
                    sx={{ borderTop: 1, borderColor: 'divider' }}
                />
            )}
        </>
    );

    return <Box sx={sx}>{bare ? table : <Paper sx={{ overflow: 'hidden', boxShadow: 3, borderRadius: '5px' }}>{table}</Paper>}</Box>;
}

/** Two-line cell: bold primary text with a smaller line under it. */
/**
 * The "ID Number" column of a list of people (users, students, students). get(row): the row's ID number
 * (default row.id_number).
 */
export const idNumberColumn = (get = (row) => row.id_number) => ({
    key: 'id_number',
    label: 'ID Number',
    sortValue: (row) => get(row) ?? '',
    render: (row) => get(row) || '—',
    cellSx: { whiteSpace: 'nowrap' },
});

export function StackedCell({ primary, secondary }) {
    return (
        <>
            <Typography sx={{ fontWeight: 500, color: 'text.primary' }} variant="body2">
                {primary}
            </Typography>
            {secondary && (
                <Typography sx={{ color: 'text.secondary' }} variant="caption" component="div">
                    {secondary}
                </Typography>
            )}
        </>
    );
}
