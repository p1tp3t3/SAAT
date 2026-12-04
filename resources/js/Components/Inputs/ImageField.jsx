import { useFormBusy } from '@/Components/Forms/FormBusy';
import ImageCropDialog from '@/Components/Modals/ImageCropDialog';
import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import FormHelperText from '@mui/material/FormHelperText';
import Typography from '@mui/material/Typography';
import { useEffect, useMemo, useRef, useState } from 'react';

const MAX_MB = 5;

/**
 * An optional image upload with a preview: choose (then crop it to `aspect` with Cropper.js), replace or remove.
 * orientations: let the crop be portrait or landscape instead (e.g. { portrait: '3 / 4', landscape: '4 / 3' }).
 * file: a newly chosen File (or null); url: the saved image (null when there is none or it is being removed);
 * onPick(file) / onRemove(); hint: a line under the label; error: the server's message.
 */
export default function ImageField({ id, label, hint, file, url, onPick, onRemove, error, aspect = '16 / 9', orientations }) {
    const busy = useFormBusy();
    const input = useRef(null);
    const [toCrop, setToCrop] = useState(null);
    // with orientations the preview takes the crop's shape, or the saved image's once it has loaded
    const [shape, setShape] = useState(null);
    const preview = useMemo(() => (file ? URL.createObjectURL(file) : url), [file, url]);
    // "3 / 4" -> 0.75 for the cropper
    const toRatio = (value) =>
        value
            .split('/')
            .map(Number)
            .reduce((width, height) => width / height);
    const ratio = toRatio(aspect);
    const cropRatios = orientations ? Object.fromEntries(Object.entries(orientations).map(([key, value]) => [key, toRatio(value)])) : undefined;
    const boxAspect = orientations ? orientations[shape ?? 'portrait'] : aspect;

    useEffect(() => () => file && URL.revokeObjectURL(preview), [file, preview]);

    const pick = (event) => {
        const chosen = event.target.files?.[0];
        event.target.value = '';
        if (chosen) {
            setToCrop(chosen);
        }
    };

    return (
        <Box>
            <Typography variant="body2" sx={{ fontWeight: 600 }} component="label" htmlFor={id}>
                {label}
            </Typography>
            {hint && (
                <Typography variant="caption" component="p" sx={{ color: 'text.secondary', mb: 1 }}>
                    {hint}
                </Typography>
            )}

            <Box sx={{ display: 'flex', gap: 2, alignItems: 'center', flexWrap: 'wrap' }}>
                <Box
                    sx={{
                        width: toRatio(boxAspect) > 1 ? 240 : 180,
                        aspectRatio: boxAspect,
                        borderRadius: '5px',
                        border: 1,
                        borderStyle: preview ? 'solid' : 'dashed',
                        borderColor: error ? 'error.main' : 'divider',
                        bgcolor: 'action.hover',
                        overflow: 'hidden',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        color: 'text.disabled',
                    }}
                >
                    {preview ? (
                        <Box
                            component="img"
                            src={preview}
                            alt={label}
                            onLoad={(event) => orientations && !file && setShape(event.currentTarget.naturalWidth > event.currentTarget.naturalHeight ? 'landscape' : 'portrait')}
                            sx={{ width: '100%', height: '100%', objectFit: 'cover' }}
                        />
                    ) : (
                        <Icon name="image" className="h-8 w-8" />
                    )}
                </Box>
                <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1, alignItems: 'flex-start' }}>
                    <input ref={input} id={id} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={pick} />
                    <Button variant="outlined" size="small" disabled={busy} onClick={() => input.current?.click()} startIcon={<Icon name="upload" className="h-4 w-4" />}>
                        {preview ? 'Replace' : 'Upload image'}
                    </Button>
                    {preview && (
                        <Button size="small" color="error" disabled={busy} onClick={onRemove} startIcon={<Icon name="trash" className="h-4 w-4" />}>
                            Remove
                        </Button>
                    )}
                    <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                        JPG, PNG or WebP, up to {MAX_MB} MB
                    </Typography>
                </Box>
            </Box>
            {error && <FormHelperText error>{error}</FormHelperText>}

            <ImageCropDialog
                file={toCrop}
                aspect={ratio}
                orientations={cropRatios}
                title={`Crop ${label.toLowerCase()}`}
                onCancel={() => setToCrop(null)}
                onCrop={(cropped, orientation) => {
                    setToCrop(null);
                    if (orientation) {
                        setShape(orientation);
                    }
                    onPick(cropped);
                }}
            />
        </Box>
    );
}

/**
 * Props for an ImageField bound to an activity form: `field` is the upload (poster | venue_photo),
 * its saved URL is data[`${field}_url`] and data[`remove_${field}`] marks it for removal.
 */
export function imageFieldProps(data, setData, errors, field) {
    return {
        file: data[field] ?? null,
        url: data[`remove_${field}`] ? null : (data[`${field}_url`] ?? null),
        error: errors[field],
        onPick: (file) => setData((current) => ({ ...current, [field]: file, [`remove_${field}`]: false })),
        onRemove: () => setData((current) => ({ ...current, [field]: null, [`remove_${field}`]: Boolean(current[`${field}_url`]) })),
    };
}
