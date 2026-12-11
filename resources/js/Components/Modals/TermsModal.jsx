import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import DialogShell, { ModalBody, ModalFooter, ModalHeader } from '@/Components/Modals/DialogShell';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';

/** The terms, one heading and paragraph each. */
const TERMS = [
    ['Your account', 'Your account is for you alone. Keep your password private and do not let anyone else sign in or record attendance for you.'],
    [
        'Your information',
        'The information on your account (your name, ID number, email, contact number, program, year level and profile picture) must be true and your own. Ask the administrator to correct anything that is wrong.',
    ],
    [
        'Attendance',
        'When you record your attendance, SAAT saves the time, your location and a photo taken at that moment, to confirm that you were at the activity. Recording attendance for someone else, or when you are not at the activity, is not allowed.',
    ],
    [
        'Privacy',
        "Your information is used only for school activities and their attendance records, in line with the Data Privacy Act of 2012 (Republic Act No. 10173). Only the school's administrators, activity organizers and program heads can see it.",
    ],
    ['Misuse', 'Misusing the system, or the information in it, may lead to your account being deactivated and to action under the school rules.'],
];

/** The Terms and Conditions agreed to on the first sign-in (account setup); "I Agree" ticks the checkbox. */
export default function TermsModal({ show, onClose, onAgree }) {
    return (
        <DialogShell show={show} onClose={onClose} maxWidth="sm" labelledBy="termsTitle" dismissible>
            <ModalHeader id="termsTitle" title="Terms and Conditions" onClose={onClose} />
            <ModalBody>
                <Box sx={{ display: 'grid', gap: 2 }}>
                    {TERMS.map(([title, text], index) => (
                        <Box key={title}>
                            <Typography sx={{ fontWeight: 600, fontSize: '0.9375rem' }}>
                                {index + 1}. {title}
                            </Typography>
                            <Typography variant="body2" sx={{ mt: 0.5, color: 'text.secondary' }}>
                                {text}
                            </Typography>
                        </Box>
                    ))}
                </Box>
            </ModalBody>
            <ModalFooter>
                <Button onClick={onClose} color="inherit">
                    Close
                </Button>
                <PrimaryButton onClick={onAgree}>I Agree</PrimaryButton>
            </ModalFooter>
        </DialogShell>
    );
}
