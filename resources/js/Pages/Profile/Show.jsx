import { AboutList, AboutRow, EnrollmentHistoryTable, ProfileHeader, ProfileTabs } from '@/Components/Cards/ProfileSections';
import BottomNav from '@/Components/Others/BottomNav';
import PageMeta from '@/Components/Others/PageMeta';
import ProfilePhoto from '@/Components/Others/ProfilePhoto';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

/**
 * My Profile: the same design as a student's profile (ProfileSections). The picture can be changed (the camera
 * button on it); the details are kept by the administrators. Tabs: About and Enrollment History (their check-ins
 * are on the Attendance History page).
 */
export default function Show({ profile, enrollments = null }) {
    const about = (
        <>
            <AboutList>
                {profile.program && <AboutRow label="Program">{`${profile.program} (${profile.program_abbreviation})`}</AboutRow>}
                {profile.year_level && <AboutRow label="Year level">{profile.year_level}</AboutRow>}
                {profile.section && <AboutRow label="Section">{profile.section}</AboutRow>}
                <AboutRow label="Contact number">{profile.contact_number}</AboutRow>
                <AboutRow label="Member since">{profile.member_since}</AboutRow>
            </AboutList>
            <Typography variant="body2" sx={{ mt: 1.5, color: 'text.secondary' }}>
                To correct your details, contact the administrator.
            </Typography>
        </>
    );

    return (
        <>
            <PageMeta title="My Profile" heading="My Profile" subtitle="Your account details" />

            <Box sx={{ pb: { xs: 12, lg: 0 } }}>
                <ProfileHeader
                    person={profile}
                    photo={<ProfilePhoto name={profile.name} url={profile.avatar_url} size={72} />}
                    line={[profile.id_number, profile.email].filter(Boolean).join(' · ')}
                />

                <ProfileTabs
                    tabs={[
                        { value: 'about', label: 'About', content: about },
                        ...(enrollments ? [{ value: 'enrollments', label: 'Enrollment History', content: <EnrollmentHistoryTable enrollments={enrollments} /> }] : []),
                    ]}
                />
            </Box>

            <BottomNav hideFrom="lg" />
        </>
    );
}
