import { richTextSx } from '@/Components/Inputs/RichTextEditor';
import Box from '@mui/material/Box';
import DOMPurify from 'dompurify';
import { useMemo } from 'react';

/**
 * Shows text written with RichTextEditor (sanitised HTML). Text saved before as plain text keeps its line breaks.
 */
export default function RichText({ value, sx }) {
    const html = useMemo(() => (value && /<[a-z][\s\S]*>/i.test(value) ? DOMPurify.sanitize(value, { USE_PROFILES: { html: true } }) : null), [value]);

    if (html === null) {
        return <Box sx={{ whiteSpace: 'pre-line', ...sx }}>{value}</Box>;
    }

    return <Box sx={{ ...richTextSx, ...sx }} dangerouslySetInnerHTML={{ __html: html }} />;
}
