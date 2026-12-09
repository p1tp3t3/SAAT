import ImageCropDialog from '@/Components/Modals/ImageCropDialog';
import Icon from '@/Components/Others/Icon';
import { DEFAULT_AVATAR } from '@/Components/Others/UserMenu';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { profileService } from '@/Services/Profile/ProfileService';
import { router } from '@inertiajs/react';
import Avatar from '@mui/material/Avatar';
import Box from '@mui/material/Box';
import CircularProgress from '@mui/material/CircularProgress';
import IconButton from '@mui/material/IconButton';
import ListItemIcon from '@mui/material/ListItemIcon';
import Menu from '@mui/material/Menu';
import MenuItem from '@mui/material/MenuItem';
import Tooltip from '@mui/material/Tooltip';
import { useRef, useState } from 'react';

/**
 * The student's profile picture with a camera button on its corner (like Facebook): Upload photo (cropped square)
 * or Remove photo. Saved through ProfileService; the picture then updates everywhere (header menu included).
 */
export default function ProfilePhoto({ name, url, size = 128 }) {
    const notify = useNotice();
    const input = useRef(null);
    const [menu, setMenu] = useState(null);
    const [toCrop, setToCrop] = useState(null);
    const [saving, setSaving] = useState(false);

    // the new picture shows on this page and in the header (auth.user)
    const refresh = () => router.reload({ only: ['auth', 'profile'] });

    const save = async (request) => {
        setSaving(true);
        try {
            const data = await request();
            notify(data.message);
            refresh();
        } catch (error) {
            notify(error.message || 'The profile picture could not be saved.', 'error');
        } finally {
            setSaving(false);
        }
    };

    const pick = (event) => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (file) {
            setToCrop(file);
        }
    };

    return (
        <Box sx={{ position: 'relative', width: size, height: size, flexShrink: 0 }}>
            <Avatar
                src={url ?? DEFAULT_AVATAR}
                alt={name}
                sx={{ width: size, height: size, bgcolor: url ? 'primary.main' : 'background.paper', fontSize: size / 3, border: 4, borderColor: 'background.paper', boxShadow: 2 }}
            >
                <Icon name="user" className="h-1/2 w-1/2" />
            </Avatar>

            <Tooltip title="Change profile picture">
                <IconButton
                    aria-label="Change profile picture"
                    aria-haspopup="menu"
                    onClick={(event) => setMenu(event.currentTarget)}
                    disabled={saving}
                    sx={{
                        position: 'absolute',
                        right: 2,
                        bottom: 2,
                        width: 40,
                        height: 40,
                        bgcolor: 'grey.200',
                        color: 'text.primary',
                        border: 3,
                        borderColor: 'background.paper',
                        '&:hover': { bgcolor: 'grey.300' },
                    }}
                >
                    {saving ? <CircularProgress size={18} /> : <Icon name="camera" className="h-5 w-5" />}
                </IconButton>
            </Tooltip>

            <Menu anchorEl={menu} open={Boolean(menu)} onClose={() => setMenu(null)}>
                <MenuItem
                    onClick={() => {
                        setMenu(null);
                        input.current?.click();
                    }}
                >
                    <ListItemIcon>
                        <Icon name="upload" className="h-4 w-4" />
                    </ListItemIcon>
                    Upload photo
                </MenuItem>
                {url && (
                    <MenuItem
                        onClick={() => {
                            setMenu(null);
                            save(() => profileService.removePhoto());
                        }}
                        sx={{ color: 'error.main' }}
                    >
                        <ListItemIcon sx={{ color: 'error.main' }}>
                            <Icon name="trash" className="h-4 w-4" />
                        </ListItemIcon>
                        Remove photo
                    </MenuItem>
                )}
            </Menu>

            <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={pick} />
            <ImageCropDialog
                file={toCrop}
                aspect={1}
                title="Crop profile picture"
                onCancel={() => setToCrop(null)}
                onCrop={(cropped) => {
                    setToCrop(null);
                    save(() => profileService.updatePhoto(cropped));
                }}
            />
        </Box>
    );
}
