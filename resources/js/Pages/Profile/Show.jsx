import BottomNav from '@/Components/Others/BottomNav';
import Icon from '@/Components/Others/Icon';
import PageMeta from '@/Components/Others/PageMeta';
import ProfilePhoto from '@/Components/Others/ProfilePhoto';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Chip from '@mui/material/Chip';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

/** One detail: a small icon badge, the label, and the value (a dash when empty). */
function Detail({ icon, label, value }) {
    return (
        <Box sx={{ display: 'flex', gap: 1.5, alignItems: 'flex-start', minWidth: 0 }}>
            <Box
                sx={(theme) => ({
                    width: 36,
                    height: 36,
                    flexShrink: 0,
                    borderRadius: '5px',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    color: 'primary.main',
                    bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.2 : 0.1),
                })}
            >
                <Icon name={icon} className="h-4 w-4" />
            </Box>
            <Box sx={{ minWidth: 0 }}>
                <Typography variant="caption" sx={{ color: 'text.secondary', fontWeight: 500 }}>
                    {label}
                </Typography>
                <Typography sx={{ fontWeight: 600, overflowWrap: 'anywhere', lineHeight: 1.4 }}>{value || '—'}</Typography>
            </Box>
        </Box>
    );
}

/**
 * The student's profile: their picture (changed with the camera button on it) and name on the left,
 * their details (kept by the administrators, shown here) on the right.
 */
export default function Show({ profile }) {
    return (
        <>
            <PageMeta title="My Profile" heading="My Profile" subtitle="Your account details" />

            <Box
                sx={{
                    display: 'grid',
                    gap: 3,
                    alignItems: 'start',
                    gridTemplateColumns: { xs: '1fr', md: '320px minmax(0, 1fr)' },
                    pb: { xs: 12, lg: 0 },
                }}
            >
                {/* who: picture, name, email, program and year */}
                <Paper sx={{ p: 3, textAlign: 'center', borderRadius: '5px' }}>
                    <Box sx={{ display: 'flex', justifyContent: 'center' }}>
                        <ProfilePhoto name={profile.name} url={profile.avatar_url} />
                    </Box>
                    <Typography variant="h6" sx={{ fontWeight: 700, mt: 2, overflowWrap: 'anywhere' }}>
                        {profile.name}
                    </Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary', overflowWrap: 'anywhere' }}>
                        {profile.email}
                    </Typography>
                    <Stack direction="row" spacing={1} useFlexGap sx={{ mt: 2, flexWrap: 'wrap', justifyContent: 'center' }}>
                        {profile.program_abbreviation && <Chip label={profile.program_abbreviation} color="primary" size="small" />}
                        {profile.year_level && <Chip label={profile.year_level} size="small" variant="outlined" />}
                    </Stack>
                </Paper>

                {/* the details */}
                <Paper sx={{ borderRadius: '5px', overflow: 'hidden' }}>
                    <Box sx={{ px: 3, py: 2, borderBottom: 1, borderColor: 'divider' }}>
                        <Typography sx={{ fontWeight: 700 }}>Account Details</Typography>
                    </Box>
                    <Box sx={{ p: 3, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, minmax(0, 1fr))' } }}>
                        <Detail icon="idCard" label="Student number" value={profile.student_number} />
                        <Detail icon="program" label="Program" value={profile.program} />
                        <Detail icon="layers" label="Year level" value={profile.year_level} />
                        <Detail icon="mail" label="Email" value={profile.email} />
                        <Detail icon="phone" label="Contact number" value={profile.contact_number} />
                        <Detail icon="calendar" label="Member since" value={profile.member_since} />
                    </Box>
                    <Box sx={{ px: 3, pb: 3 }}>
                        <Alert severity="info" variant="outlined" sx={{ borderRadius: '5px' }}>
                            To correct your details, contact the administrator.
                        </Alert>
                    </Box>
                </Paper>
            </Box>

            <BottomNav hideFrom="lg" />
        </>
    );
}
