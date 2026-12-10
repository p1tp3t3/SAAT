import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Table from '@mui/material/Table';
import TableBody from '@mui/material/TableBody';
import TableCell from '@mui/material/TableCell';
import TableHead from '@mui/material/TableHead';
import TableRow from '@mui/material/TableRow';
import Typography from '@mui/material/Typography';

/** A sample of how the upload file should look (header row + example rows), with the CSV template download. */
export default function TemplateSample({ columns, rows, href }) {
    return (
        <Box>
            <Stack direction="row" sx={{ alignItems: 'center', justifyContent: 'space-between', mb: 1 }}>
                <Typography variant="body2" sx={{ fontWeight: 600 }}>
                    Sample file
                </Typography>
                <Button size="small" href={href} startIcon={<Icon name="download" className="h-4 w-4" />}>
                    CSV template
                </Button>
            </Stack>
            <Box sx={{ overflowX: 'auto', border: 1, borderColor: 'divider', borderRadius: '5px' }}>
                <Table size="small" sx={{ '& td, & th': { whiteSpace: 'nowrap', fontSize: '0.8125rem' } }}>
                    <TableHead>
                        <TableRow>
                            {columns.map((column) => (
                                <TableCell key={column} sx={{ fontWeight: 600, bgcolor: 'action.hover' }}>
                                    {column}
                                </TableCell>
                            ))}
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {rows.map((row, index) => (
                            <TableRow key={index} sx={{ '&:last-child td': { borderBottom: 0 } }}>
                                {row.map((cell, cellIndex) => (
                                    <TableCell key={cellIndex} sx={{ color: cell ? 'text.primary' : 'text.disabled' }}>
                                        {cell || '(blank)'}
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </Box>
        </Box>
    );
}
