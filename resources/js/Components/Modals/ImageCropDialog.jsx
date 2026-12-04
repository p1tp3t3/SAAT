import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import DialogShell, { ModalBody, ModalFooter, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import IconButton from '@mui/material/IconButton';
import Stack from '@mui/material/Stack';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Tooltip from '@mui/material/Tooltip';
import Cropper from 'cropperjs';
import 'cropperjs/dist/cropper.css';
import { useEffect, useMemo, useRef, useState } from 'react';

/** Longest side of the cropped image, in pixels (keeps uploads small). */
const MAX_SIDE = 1600;

/**
 * Crops a chosen image (Cropper.js) to a fixed aspect ratio before it is uploaded.
 * file: the chosen File (null = closed); aspect: width / height (e.g. 3 / 4);
 * orientations (optional): { portrait: 3 / 4, landscape: 4 / 3 } adds a Portrait / Landscape switch
 * (it starts with the one that suits the image);
 * onCrop(croppedFile, orientation) with a JPEG named after the original; onCancel().
 */
export default function ImageCropDialog({ file, aspect, orientations, title = 'Crop image', onCrop, onCancel }) {
    const image = useRef(null);
    const cropper = useRef(null);
    const [busy, setBusy] = useState(false);
    const [orientation, setOrientation] = useState('portrait');
    const src = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);

    useEffect(() => () => src && URL.revokeObjectURL(src), [src]);

    // The image element mounts with the dialog; Cropper is attached once it has loaded.
    const start = () => {
        // a wide image starts in landscape, a tall one in portrait
        const initial = orientations ? (image.current.naturalWidth > image.current.naturalHeight ? 'landscape' : 'portrait') : null;
        if (initial) {
            setOrientation(initial);
        }
        cropper.current?.destroy();
        cropper.current = new Cropper(image.current, {
            aspectRatio: initial ? orientations[initial] : aspect,
            viewMode: 1,
            autoCropArea: 1,
            background: false,
            responsive: true,
        });
    };

    useEffect(
        () => () => {
            cropper.current?.destroy();
            cropper.current = null;
        },
        [file],
    );

    const orient = (event, value) => {
        if (value) {
            setOrientation(value);
            cropper.current?.setAspectRatio(orientations[value]);
        }
    };

    const crop = () => {
        if (!cropper.current) {
            return;
        }
        setBusy(true);
        const canvas = cropper.current.getCroppedCanvas({ maxWidth: MAX_SIDE, maxHeight: MAX_SIDE, fillColor: '#fff', imageSmoothingQuality: 'high' });
        canvas.toBlob(
            (blob) => {
                setBusy(false);
                if (blob) {
                    const name = (file.name || 'image').replace(/\.[^.]+$/, '') + '.jpg';
                    onCrop(new File([blob], name, { type: 'image/jpeg' }), orientations ? orientation : null);
                }
            },
            'image/jpeg',
            0.9,
        );
    };

    const tool = (label, icon, action) => (
        <Tooltip title={label}>
            <IconButton size="small" onClick={action} aria-label={label} sx={{ border: 1, borderColor: 'divider', borderRadius: '5px' }}>
                <Icon name={icon} className="h-4 w-4" />
            </IconButton>
        </Tooltip>
    );

    return (
        <DialogShell show={Boolean(file)} onClose={onCancel} maxWidth="md" labelledBy="imageCropTitle">
            <ModalHeader id="imageCropTitle" title={title} onClose={onCancel} />
            <ModalBody>
                <Box sx={{ height: { xs: 320, md: 440 }, bgcolor: 'grey.900', borderRadius: '5px', overflow: 'hidden', '& img': { display: 'block', maxWidth: '100%' } }}>
                    {src && <img ref={image} src={src} alt="To crop" onLoad={start} />}
                </Box>
                <Stack direction="row" spacing={1} useFlexGap sx={{ mt: 1.5, justifyContent: 'center', alignItems: 'center', flexWrap: 'wrap' }}>
                    {orientations && (
                        <ToggleButtonGroup size="small" exclusive value={orientation} onChange={orient} aria-label="Orientation" sx={{ mr: 1 }}>
                            <ToggleButton value="portrait" sx={{ px: 1.5, textTransform: 'none' }}>
                                Portrait
                            </ToggleButton>
                            <ToggleButton value="landscape" sx={{ px: 1.5, textTransform: 'none' }}>
                                Landscape
                            </ToggleButton>
                        </ToggleButtonGroup>
                    )}
                    {tool('Zoom in', 'plus', () => cropper.current?.zoom(0.1))}
                    {tool('Zoom out', 'minus', () => cropper.current?.zoom(-0.1))}
                    {tool('Rotate', 'rotate', () => cropper.current?.rotate(90))}
                    {tool('Reset', 'x', () => cropper.current?.reset())}
                </Stack>
            </ModalBody>
            <ModalFooter>
                <PrimaryButton onClick={crop} loading={busy} loadingText="Cropping...">
                    Crop and Use
                </PrimaryButton>
            </ModalFooter>
        </DialogShell>
    );
}
