import { loadingProps } from '@/Components/Buttons/buttonLoading';
import { Link } from '@inertiajs/react';
import Button from '@mui/material/Button';

const gradients = {
    blue: '#2563eb',
    indigo: '#2563eb',
};

/**
 * Full-width call-to-action in the main blue (Sign In, Mark Attendance, Done).
 * Pass `href` for an Inertia link. tone: blue | indigo.
 */
export default function GradientButton({ href, tone = 'blue', children, sx, loading, loadingText, startIcon, disabled, ...props }) {
    const linkProps = href ? { component: Link, href } : {};

    return (
        <Button
            fullWidth
            size="large"
            variant="contained"
            sx={[
                {
                    py: 1.5,
                    borderRadius: 2,
                    background: gradients[tone],
                    boxShadow: '0 4px 12px rgba(59, 130, 246, 0.3)',
                    transition: 'transform 0.2s, box-shadow 0.2s',
                    '&:hover': { transform: 'translateY(-2px)', boxShadow: '0 6px 16px rgba(59, 130, 246, 0.4)' },
                },
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
            {...linkProps}
            {...props}
            {...loadingProps({ loading, loadingText, children, startIcon, disabled })}
        />
    );
}
