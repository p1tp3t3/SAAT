import BenefitItem from '@/Components/Cards/BenefitItem';
import FeatureCard from '@/Components/Cards/FeatureCard';
import RoleCard from '@/Components/Cards/RoleCard';
import Icon from '@/Components/Others/Icon';
import LandingFooter from '@/Components/Others/LandingFooter';
import LandingNav from '@/Components/Others/LandingNav';
import LandingSection from '@/Components/Others/LandingSection';
import Reveal from '@/Components/Others/Reveal';
import { Head, Link, usePage } from '@inertiajs/react';
import Accordion from '@mui/material/Accordion';
import AccordionDetails from '@mui/material/AccordionDetails';
import AccordionSummary from '@mui/material/AccordionSummary';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Container from '@mui/material/Container';
import GlobalStyles from '@mui/material/GlobalStyles';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

/** Delay (ms) for the nth item of a grid row, so the cards come in one after another. */
const stagger = (index, step = 90) => index * step;

const steps = [
    { title: 'Create the activity', text: 'Set each day’s date, time and venue, and the programs that should attend.' },
    { title: 'Show the QR code', text: 'Show the code on a screen or print it at the venue. It can be opened larger or downloaded from the activity page.' },
    { title: 'Students scan', text: 'Students scan with their phone to time in and time out, and are marked present automatically.' },
    { title: 'Review the results', text: 'See who attended live, then open the reports and analytics or download them for your records.' },
];

const features = [
    { title: 'QR Time-in and Time-out', text: 'Each activity has its own QR code. Students scan it with their phone when they arrive and when they leave.' },
    { title: 'Location Check', text: 'Every scan is checked against the venue’s location: check-in is only accepted within a set distance of that day’s venue.' },
    { title: 'Live Monitoring', text: 'Watch attendance come in while the activity is running, without waiting for anyone to encode a list.' },
    { title: 'Attendance Reports', text: 'Per activity, per program and per student reports showing who attended and who was absent.' },
    { title: 'Analytics', text: 'Charts of attendance over time and by program, so you can see which activities draw students in.' },
    { title: 'Programs and Program Heads', text: 'Group students by program. Program heads can run activities for their own programs.' },
    { title: 'Bulk Student Import', text: 'Add a whole class at once from a CSV or Excel file instead of creating accounts one by one.' },
    { title: 'One Device per Student', text: 'A student can only be signed in on one device at a time, which keeps others from checking in for them.' },
    { title: 'Activity Log', text: 'Administrators can see sign-ins, changes and other important actions in one place.' },
];

const roles = [
    {
        title: 'Administrator',
        subtitle: 'Runs the whole system',
        items: ['Manage users and programs', 'Manage all activities', 'Review sign-ins and active sessions', 'See the activity log', 'Configure the system'],
    },
    {
        title: 'Activity Organizer',
        subtitle: 'Plans activities and takes attendance',
        items: ['Create and schedule activities', 'Show or download the QR code', 'Monitor attendance live', 'View analytics', 'Download reports'],
        featured: true,
    },
    {
        title: 'Program Head',
        subtitle: 'Looks after their own program',
        items: ['Create activities for their programs', 'Show the QR code for check-in', 'Follow their students’ attendance', 'View program reports'],
    },
    {
        title: 'Participant',
        subtitle: 'Checks in and keeps track',
        items: ['See upcoming activities', 'Check in by scanning the QR code', 'View their attendance history'],
    },
];

const benefits = [
    {
        icon: 'check',
        title: 'No More Paper Sign-in Sheets',
        text: 'Attendance is recorded the moment a student scans. There are no lists to pass around, copy or encode afterwards.',
    },
    { title: 'Faster Check-in', text: 'A scan takes a few seconds, so lines move quickly and activities start on time.' },
    { title: 'Harder to Cheat', text: 'Location checks and one device per student make it difficult to check in for someone who is not there.' },
    { title: 'Clear, Accurate Records', text: 'Every activity has a complete record, ready whenever you need a report for a meeting or an audit.' },
    { title: 'Help Students Early', text: 'See which students are starting to miss activities while there is still time to reach out to them.' },
    { title: 'Everyone Sees What They Need', text: 'Administrators, organizers, program heads and students each get a dashboard made for their role.' },
];

const faqs = [
    {
        question: 'What do students need to check in?',
        answer: 'Only a phone with a camera and their SAAT account. They scan the activity’s QR code when they arrive and when they leave. Their phone’s location is used to confirm they are at the venue.',
    },
    {
        question: 'Can a student check in for a friend?',
        answer: 'It is made difficult on purpose: a student can only be signed in on one device at a time, and scans are only accepted near the venue.',
    },
    {
        question: 'What if a student is signed in on an old phone?',
        answer: 'They can ask the administrator to sign them out of the other device right from the sign-in page, then sign in on the new one.',
    },
    {
        question: 'Can we add many students at once?',
        answer: 'Yes. Administrators can import accounts from a CSV or Excel file instead of adding them one by one.',
    },
];

const footerColumns = [
    {
        title: 'Features',
        links: [
            { label: 'How It Works', href: '#how-it-works' },
            { label: 'QR Check-in', href: '#features' },
        ],
    },
    {
        title: 'For',
        links: [
            { label: 'Administrators', href: '#roles' },
            { label: 'Activity Organizers', href: '#roles' },
            { label: 'Program Heads', href: '#roles' },
            { label: 'Participants', href: '#roles' },
        ],
    },
    {
        title: 'Help',
        links: [
            { label: 'Questions', href: '#faq' },
            { label: 'Sign In', href: '/login' },
        ],
    },
];

const grid = (columns) => ({ display: 'grid', gap: 4, gridTemplateColumns: columns });

export default function Index() {
    const { auth } = usePage().props;

    return (
        <Box sx={{ bgcolor: 'background.paper', color: 'text.primary' }}>
            <Head title="School Activity Attendance Tracker" />
            <GlobalStyles
                styles={{
                    html: { scrollBehavior: 'smooth' },
                    'section[id]': { scrollMarginTop: '64px' },
                    '@media (prefers-reduced-motion: reduce)': { html: { scrollBehavior: 'auto' } },
                }}
            />

            <LandingNav user={auth.user} />

            {/* Hero */}
            <Box component="section" sx={{ py: { xs: 10, md: 14 }, borderBottom: 1, borderColor: 'divider' }}>
                <Container maxWidth="md" sx={{ textAlign: 'center' }}>
                    <Reveal>
                        <Typography sx={{ mb: 2, fontSize: '0.8rem', fontWeight: 600, letterSpacing: '0.12em', textTransform: 'uppercase', color: 'primary.main' }}>
                            SAAT
                        </Typography>
                    </Reveal>
                    <Reveal delay={120}>
                        <Typography component="h1" sx={{ mb: 3, fontWeight: 700, lineHeight: 1.2, fontSize: { xs: '2rem', sm: '2.5rem', md: '2.75rem' } }}>
                            School Activity Attendance Tracker
                        </Typography>
                    </Reveal>
                    <Reveal delay={240}>
                        <Typography sx={{ mb: 5, mx: 'auto', maxWidth: 640, fontSize: '1.1rem', color: 'text.secondary', lineHeight: 1.75 }}>
                            A QR code-based attendance system for school activities. It records attendance at the venue and keeps complete, accurate records for administrators,
                            activity organizers and program heads.
                        </Typography>
                    </Reveal>
                    <Reveal delay={360}>
                        <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} sx={{ justifyContent: 'center' }}>
                            <Button component={Link} href={auth.user ? route('dashboard') : route('login')} variant="contained" size="large" sx={{ px: 4, py: 1.5 }}>
                                {auth.user ? 'Go to Dashboard' : 'Sign In'}
                            </Button>
                            <Button href="#how-it-works" variant="outlined" size="large" sx={{ px: 4, py: 1.5 }}>
                                Learn More
                            </Button>
                        </Stack>
                    </Reveal>
                </Container>
            </Box>

            <LandingSection id="how-it-works" tone="default" title="How It Works" subtitle="From creating an activity to the final report, in four steps">
                <Box sx={grid({ xs: 'minmax(0, 1fr)', sm: 'repeat(2, minmax(0, 1fr))', lg: 'repeat(4, minmax(0, 1fr))' })}>
                    {steps.map((step, index) => (
                        <Reveal key={step.title} delay={stagger(index, 120)} sx={{ height: '100%' }}>
                            <Step number={index + 1} title={step.title} text={step.text} last={index === steps.length - 1} />
                        </Reveal>
                    ))}
                </Box>
            </LandingSection>

            <LandingSection id="features" title="Everything You Need" subtitle="The tools for taking, checking and understanding attendance at school activities">
                <Box sx={grid({ xs: 'minmax(0, 1fr)', sm: 'repeat(2, minmax(0, 1fr))', lg: 'repeat(3, minmax(0, 1fr))' })}>
                    {features.map((feature, index) => (
                        <Reveal key={feature.title} delay={stagger(index % 3)} sx={{ height: '100%' }}>
                            <FeatureCard title={feature.title} text={feature.text} />
                        </Reveal>
                    ))}
                </Box>
            </LandingSection>

            <LandingSection id="roles" title="Made for Everyone Involved" subtitle="Each role gets its own dashboard, with only what it needs">
                <Box sx={grid({ xs: 'minmax(0, 1fr)', sm: 'repeat(2, minmax(0, 1fr))', lg: 'repeat(4, minmax(0, 1fr))' })}>
                    {roles.map((role, index) => (
                        <Reveal key={role.title} direction="zoom" delay={stagger(index, 120)} sx={{ height: '100%' }}>
                            <RoleCard {...role} />
                        </Reveal>
                    ))}
                </Box>
            </LandingSection>

            <LandingSection tone="default" title="Why Use SAAT?" subtitle="Less paperwork, fewer mistakes, and attendance you can trust">
                <Box sx={grid({ xs: 'minmax(0, 1fr)', md: 'repeat(2, minmax(0, 1fr))', lg: 'repeat(3, minmax(0, 1fr))' })}>
                    {benefits.map((benefit, index) => (
                        <Reveal key={benefit.title} delay={stagger(index % 3)} sx={{ height: '100%' }}>
                            <BenefitItem title={benefit.title} text={benefit.text} />
                        </Reveal>
                    ))}
                </Box>
            </LandingSection>

            <LandingSection id="faq" title="Common Questions" subtitle="Answers to what schools usually ask first">
                <Reveal sx={{ maxWidth: 820, mx: 'auto' }}>
                    {faqs.map((faq) => (
                        <Accordion key={faq.question} disableGutters variant="outlined" sx={{ '&:not(:last-of-type)': { borderBottom: 0 }, '&::before': { display: 'none' } }}>
                            <AccordionSummary expandIcon={<Icon name="chevronDown" className="h-5 w-5" />} sx={{ px: 3, py: 0.5 }}>
                                <Typography sx={{ fontWeight: 600 }}>{faq.question}</Typography>
                            </AccordionSummary>
                            <AccordionDetails sx={{ px: 3, pb: 3, pt: 0 }}>
                                <Typography sx={{ color: 'text.secondary', lineHeight: 1.7 }}>{faq.answer}</Typography>
                            </AccordionDetails>
                        </Accordion>
                    ))}
                </Reveal>
            </LandingSection>

            <LandingFooter columns={footerColumns} blurb="Attendance tracking for school activities, made simple: scan, record, report." />
        </Box>
    );
}

/** A numbered step of "How It Works": the number in a ring, and a line leading to the next step. */
function Step({ number, title, text, last = false }) {
    return (
        <Paper
            variant="outlined"
            sx={{ p: 3, height: '100%', borderRadius: '10px', transition: 'border-color .2s, box-shadow .2s', '&:hover': { borderColor: 'primary.main', boxShadow: 4 } }}
        >
            <Box sx={{ mb: 2.5, display: 'flex', alignItems: 'center', gap: 1.5 }}>
                <Box
                    sx={{
                        width: 44,
                        height: 44,
                        flexShrink: 0,
                        display: 'grid',
                        placeItems: 'center',
                        borderRadius: '50%',
                        border: 2,
                        borderColor: 'primary.main',
                        color: 'primary.main',
                        fontWeight: 800,
                        fontSize: '1rem',
                    }}
                >
                    {String(number).padStart(2, '0')}
                </Box>
                {/* leads to the next step */}
                <Box
                    aria-hidden
                    sx={{
                        flex: 1,
                        height: 2,
                        borderRadius: 1,
                        background: (theme) => `linear-gradient(90deg, ${theme.palette.primary.main}, ${alpha(theme.palette.primary.main, last ? 0 : 0.15)})`,
                    }}
                />
            </Box>
            <Typography component="h3" sx={{ mb: 1, fontWeight: 600, fontSize: '1.05rem' }}>
                {title}
            </Typography>
            <Typography variant="body2" sx={{ color: 'text.secondary', lineHeight: 1.7 }}>
                {text}
            </Typography>
        </Paper>
    );
}
