import { useFormBusy } from '@/Components/Forms/FormBusy';
import Box from '@mui/material/Box';
import Dialog from '@mui/material/Dialog';
import Divider from '@mui/material/Divider';
import FormHelperText from '@mui/material/FormHelperText';
import IconButton from '@mui/material/IconButton';
import InputLabel from '@mui/material/InputLabel';
import ToggleButton from '@mui/material/ToggleButton';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import Placeholder from '@tiptap/extension-placeholder';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Bold, Heading2, Heading3, Italic, List, ListOrdered, Maximize2, Minimize2, Quote, Redo2, Strikethrough, Underline, Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Text saved before the editor existed (no tags): each line becomes a paragraph. */
function toHtml(value) {
    if (!value) {
        return '';
    }
    if (/<[a-z][\s\S]*>/i.test(value)) {
        return value;
    }
    const escape = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    return value
        .split(/\n/)
        .map((line) => `<p>${escape(line)}</p>`)
        .join('');
}

// [key, tooltip, icon, isActive(editor), run(chain)]
const MARKS = [
    ['bold', 'Bold (Ctrl+B)', Bold, (e) => e.isActive('bold'), (c) => c.toggleBold()],
    ['italic', 'Italic (Ctrl+I)', Italic, (e) => e.isActive('italic'), (c) => c.toggleItalic()],
    ['underline', 'Underline (Ctrl+U)', Underline, (e) => e.isActive('underline'), (c) => c.toggleUnderline()],
    ['strike', 'Strikethrough', Strikethrough, (e) => e.isActive('strike'), (c) => c.toggleStrike()],
];
const BLOCKS = [
    ['h2', 'Heading', Heading2, (e) => e.isActive('heading', { level: 2 }), (c) => c.toggleHeading({ level: 2 })],
    ['h3', 'Subheading', Heading3, (e) => e.isActive('heading', { level: 3 }), (c) => c.toggleHeading({ level: 3 })],
    ['bullet', 'Bulleted list', List, (e) => e.isActive('bulletList'), (c) => c.toggleBulletList()],
    ['ordered', 'Numbered list', ListOrdered, (e) => e.isActive('orderedList'), (c) => c.toggleOrderedList()],
    ['quote', 'Quote', Quote, (e) => e.isActive('blockquote'), (c) => c.toggleBlockquote()],
];
const ALL = [...MARKS, ...BLOCKS];

function Toolbar({ editor, disabled, fullscreen, onFullscreen }) {
    const state = useEditorState({
        editor,
        selector: ({ editor: current }) => ({
            active: Object.fromEntries(ALL.map(([key, , , isActive]) => [key, current ? isActive(current) : false])),
            canUndo: current?.can().undo() ?? false,
            canRedo: current?.can().redo() ?? false,
        }),
    });

    const group = (items) =>
        items.map(([key, title, IconComponent, , run]) => (
            <Tooltip key={key} title={title}>
                <span>
                    <ToggleButton
                        value={key}
                        size="small"
                        selected={state.active[key]}
                        disabled={disabled}
                        aria-label={title}
                        onMouseDown={(event) => event.preventDefault()} // keep the selection in the editor
                        onChange={() => run(editor.chain().focus()).run()}
                        sx={{ border: 0, borderRadius: 1, p: 0.75 }}
                    >
                        <IconComponent size={18} />
                    </ToggleButton>
                </span>
            </Tooltip>
        ));

    const action = (title, IconComponent, onClick, enabled = true) => (
        <Tooltip title={title}>
            <span>
                <IconButton
                    size="small"
                    aria-label={title}
                    disabled={disabled || !enabled}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={onClick}
                    sx={{ borderRadius: 1 }}
                >
                    <IconComponent size={18} />
                </IconButton>
            </span>
        </Tooltip>
    );

    return (
        <Box
            role="toolbar"
            aria-label="Formatting"
            sx={{ display: 'flex', alignItems: 'center', flexWrap: 'wrap', gap: 0.25, px: 0.75, py: 0.5, borderBottom: 1, borderColor: 'divider', bgcolor: 'action.hover' }}
        >
            {group(MARKS)}
            <Divider orientation="vertical" flexItem sx={{ mx: 0.5, my: 0.5 }} />
            {group(BLOCKS)}
            <Divider orientation="vertical" flexItem sx={{ mx: 0.5, my: 0.5 }} />
            {action('Undo (Ctrl+Z)', Undo2, () => editor.chain().focus().undo().run(), state.canUndo)}
            {action('Redo (Ctrl+Y)', Redo2, () => editor.chain().focus().redo().run(), state.canRedo)}
            <Box sx={{ flex: 1 }} />
            <Tooltip title={fullscreen ? 'Exit full screen (Esc)' : 'Full screen'}>
                <IconButton size="small" aria-label={fullscreen ? 'Exit full screen' : 'Full screen'} onClick={onFullscreen} sx={{ borderRadius: 1 }}>
                    {fullscreen ? <Minimize2 size={18} /> : <Maximize2 size={18} />}
                </IconButton>
            </Tooltip>
        </Box>
    );
}

/** Typography of the written content (shared with RichText, the read-only view). */
export const richTextSx = {
    '& p': { m: 0, mb: 1 },
    '& > :last-child, & .ProseMirror > :last-child': { mb: 0 },
    '& h2': { fontSize: '1.25rem', fontWeight: 700, m: 0, mt: 1.5, mb: 1 },
    '& h3': { fontSize: '1.05rem', fontWeight: 700, m: 0, mt: 1.25, mb: 0.75 },
    '& ul, & ol': { m: 0, mb: 1, pl: 3 },
    '& li > p': { mb: 0.25 },
    '& blockquote': { m: 0, mb: 1, pl: 1.5, borderLeft: 3, borderColor: 'divider', color: 'text.secondary' },
    '& a': { color: 'primary.main' },
};

/**
 * Rich text input (TipTap) styled as an MUI outlined field: label on the border, formatting toolbar, helper / error
 * text. The value is HTML ('' when empty); text saved before as plain text is opened line by line. The full screen
 * button opens the same editor over the whole screen. Disabled while the surrounding form is saving (FormBusy).
 */
export default function RichTextEditor({ id, label, value, onChange, error, helperText, placeholder = '', minRows = 4, required = false, disabled = false }) {
    const busy = useFormBusy();
    const locked = Boolean(disabled || busy);
    const [fullscreen, setFullscreen] = useState(false);
    const [focused, setFocused] = useState(false);

    const editor = useEditor({
        extensions: [StarterKit.configure({ heading: { levels: [2, 3] }, link: { openOnClick: false } }), Placeholder.configure({ placeholder })],
        content: toHtml(value),
        editable: !locked,
        immediatelyRender: true,
        editorProps: { attributes: { id, 'aria-label': label ?? 'Text editor', 'aria-multiline': 'true', role: 'textbox' } },
        onUpdate: ({ editor: current }) => onChange?.(current.isEmpty ? '' : current.getHTML()),
        onFocus: () => setFocused(true),
        onBlur: () => setFocused(false),
    });

    // the value changed from outside (form reset, another record)
    useEffect(() => {
        if (!editor) {
            return;
        }
        const html = toHtml(value);
        if (html !== (editor.isEmpty ? '' : editor.getHTML())) {
            editor.commands.setContent(html, { emitUpdate: false });
        }
    }, [editor, value]);

    useEffect(() => {
        editor?.setEditable(!locked);
    }, [editor, locked]);

    const hasError = Boolean(error);
    const message = typeof error === 'string' && error ? error : helperText;
    const lineHeight = 24;

    const body = (inFullscreen) => (
        <Box sx={{ display: 'flex', flexDirection: 'column', flex: inFullscreen ? 1 : 'none', minHeight: 0 }}>
            <Toolbar editor={editor} disabled={locked} fullscreen={inFullscreen} onFullscreen={() => setFullscreen(!inFullscreen)} />
            <Box
                onClick={() => editor?.commands.focus()}
                sx={{
                    flex: inFullscreen ? 1 : 'none',
                    overflowY: 'auto',
                    cursor: 'text',
                    px: inFullscreen ? { xs: 2, md: 6 } : 1.75,
                    py: inFullscreen ? 3 : 1.5,
                    maxHeight: inFullscreen ? 'none' : 360,
                    color: locked ? 'text.disabled' : 'text.primary',
                    '& .ProseMirror': {
                        outline: 'none',
                        minHeight: inFullscreen ? '100%' : minRows * lineHeight,
                        lineHeight: `${lineHeight}px`,
                        maxWidth: inFullscreen ? 860 : 'none',
                        mx: inFullscreen ? 'auto' : 0,
                        fontSize: inFullscreen ? '1.05rem' : '1rem',
                        ...richTextSx,
                    },
                    '& .ProseMirror p.is-editor-empty:first-of-type::before': {
                        content: 'attr(data-placeholder)',
                        color: 'text.disabled',
                        float: 'left',
                        height: 0,
                        pointerEvents: 'none',
                    },
                }}
            >
                <EditorContent editor={editor} />
            </Box>
        </Box>
    );

    return (
        <Box>
            <Box
                sx={(theme) => ({
                    position: 'relative',
                    borderRadius: 1,
                    // MUI outlined field: the border with a notch for the label
                    '& > fieldset': {
                        position: 'absolute',
                        inset: '-5px 0 0',
                        m: 0,
                        px: 1,
                        pointerEvents: 'none',
                        borderRadius: 'inherit',
                        borderStyle: 'solid',
                        borderWidth: focused ? 2 : 1,
                        borderColor: hasError
                            ? theme.palette.error.main
                            : focused
                              ? theme.palette.primary.main
                              : theme.palette.mode === 'dark'
                                ? alpha(theme.palette.common.white, 0.23)
                                : alpha(theme.palette.common.black, 0.23),
                    },
                    '&:hover > fieldset': !focused && !hasError && !locked ? { borderColor: theme.palette.text.primary } : {},
                    '& > div': { borderRadius: 'inherit', overflow: 'hidden' },
                })}
            >
                {label && (
                    <InputLabel shrink variant="outlined" htmlFor={id} focused={focused} error={hasError} required={required} disabled={locked}>
                        {label}
                    </InputLabel>
                )}
                {fullscreen ? (
                    <Typography variant="body2" sx={{ px: 1.75, py: 2, color: 'text.secondary' }}>
                        Editing in full screen…
                    </Typography>
                ) : (
                    body(false)
                )}
                <fieldset aria-hidden="true">
                    {label && (
                        <Box
                            component="legend"
                            sx={{
                                float: 'unset',
                                width: 'auto',
                                overflow: 'hidden',
                                display: 'block',
                                p: 0,
                                height: 11,
                                fontSize: '0.75em',
                                visibility: 'hidden',
                                maxWidth: '100%',
                                whiteSpace: 'nowrap',
                            }}
                        >
                            <span style={{ paddingLeft: 5, paddingRight: 5, display: 'inline-block' }}>
                                {label}
                                {required && ' *'}
                            </span>
                        </Box>
                    )}
                </fieldset>
            </Box>
            {message && (
                <FormHelperText error={hasError} sx={{ mx: 1.75 }}>
                    {message}
                </FormHelperText>
            )}

            <Dialog fullScreen open={fullscreen} onClose={() => setFullscreen(false)} aria-label={label ?? 'Text editor'}>
                {label && (
                    <Typography variant="subtitle1" sx={{ fontWeight: 700, px: { xs: 2, md: 3 }, pt: 2, pb: 1 }}>
                        {label}
                    </Typography>
                )}
                {fullscreen && body(true)}
            </Dialog>
        </Box>
    );
}
