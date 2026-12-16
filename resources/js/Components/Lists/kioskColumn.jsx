import { StackedCell } from '@/Components/Lists/DataTable';

/** The "Kiosk No." column of attendance tables: the kiosk numbers of the Time In and the Time Out (row.kiosk, row.kiosk_out). */
const kioskColumn = {
    key: 'kiosk',
    label: 'Kiosk No.',
    sortValue: (row) => row.kiosk ?? row.kiosk_out ?? '',
    render: (row) => {
        const [first, second] = [row.kiosk && `In: ${row.kiosk}`, row.kiosk_out && `Out: ${row.kiosk_out}`].filter(Boolean);
        return first ? <StackedCell primary={first} secondary={second} /> : '—';
    },
    cellSx: { whiteSpace: 'nowrap' },
};

export default kioskColumn;
