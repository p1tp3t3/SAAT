/** The "Kiosk Code" column of attendance tables: the kiosk the Time In and the Time Out were taken at (row.kiosk). */
const kioskColumn = {
    key: 'kiosk',
    label: 'Kiosk Code',
    render: (row) => row.kiosk ?? '—',
    cellSx: { whiteSpace: 'nowrap' },
};

export default kioskColumn;
