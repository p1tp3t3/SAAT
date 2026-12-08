import FormBusy from '@/Components/Forms/FormBusy';
import Box from '@mui/material/Box';
import Dialog from '@mui/material/Dialog';
import DialogActions from '@mui/material/DialogActions';
import DialogContent from '@mui/material/DialogContent';
import DialogTitle from '@mui/material/DialogTitle';
import IconButton from '@mui/material/IconButton';
import LinearProgress from '@mui/material/LinearProgress';
import { X } from 'lucide-react';

/**
 * Centered MUI dialog that never grows past the screen: the header and footer stay in view
 * and the body scrolls. Closes with its X button or Escape; a click outside does not close it (so what was
 * typed in a form is never lost by a stray click), unless `dismissible` (view-only dialogs: a photo, a QR code).
 *
 *   <DialogShell show onClose maxWidth="md" labelledBy="titleId">
 *     <ModalHeader id="titleId" title="..." onClose={...} />
 *     <ModalForm onSubmit={...}>
 *       <ModalBody>...fields...</ModalBody>
 *       <ModalFooter>...buttons...</ModalFooter>
 *     </ModalForm>
 *   </DialogShell>
 *
 * maxWidth: xs | sm | md | lg (MUI sizes). fixedHeight: keep one height (px) whatever the content.
 */
export default function DialogShell({ show, onClose, maxWidth = 'md', labelledBy, fixedHeight, dismissible = false, children }) {
    // fixedHeight (e.g. 860): the dialog keeps that height (or the screen's, if smaller) whatever it shows.
    const paper = fixedHeight
        ? { paper: { sx: { m: 2, width: 'calc(100% - 32px)', height: `min(${fixedHeight}px, calc(100% - 32px))`, maxHeight: 'calc(100% - 32px)' } } }
        : undefined;

    // a click on the backdrop is ignored unless the dialog is view-only
    const close = onClose
        ? (event, reason) => {
              if (reason === 'backdropClick' && !dismissible) return;
              onClose(event, reason);
          }
        : undefined;

    return (
        <Dialog open={Boolean(show)} onClose={close} maxWidth={maxWidth} fullWidth scroll="paper" aria-labelledby={labelledBy} slotProps={paper}>
            {children}
        </Dialog>
    );
}

export function ModalHeader({ id, title, onClose, children }) {
    return (
        <DialogTitle id={id} component="div" sx={{ borderBottom: 1, borderColor: 'divider', pb: children ? 2 : 2.5 }}>
            <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 2 }}>
                <Box component="h3" sx={{ m: 0, fontSize: '1.125rem', fontWeight: 700 }}>
                    {title}
                </Box>
                {onClose && (
                    <IconButton onClick={onClose} aria-label="Close" size="small" sx={{ color: 'text.secondary' }}>
                        <X className="h-6 w-6" />
                    </IconButton>
                )}
            </Box>
            {children && <Box sx={{ mt: 2.5 }}>{children}</Box>}
        </DialogTitle>
    );
}

/**
 * A <form> that fills the dialog so its body can scroll between the header and footer.
 * busy: while saving, a progress bar runs along the top and every field inside is disabled.
 */
export function ModalForm({ children, busy = false, sx, ...props }) {
    return (
        <Box
            component="form"
            aria-busy={busy || undefined}
            sx={[{ position: 'relative', display: 'flex', flexDirection: 'column', flex: '1 1 auto', minHeight: 0, overflow: 'hidden' }, ...(Array.isArray(sx) ? sx : [sx])]}
            {...props}
        >
            {busy && <LinearProgress sx={{ position: 'absolute', insetInline: 0, top: 0, zIndex: 1, height: 3 }} />}
            <FormBusy busy={busy}>{children}</FormBusy>
        </Box>
    );
}

/** The scrolling middle of a dialog. */
export function ModalBody({ children, sx }) {
    return <DialogContent sx={[{ py: 3 }, ...(Array.isArray(sx) ? sx : [sx])]}>{children}</DialogContent>;
}

export function ModalFooter({ children }) {
    return <DialogActions>{children}</DialogActions>;
}
