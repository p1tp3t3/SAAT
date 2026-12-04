import Box from '@mui/material/Box';
import { useEffect, useRef, useState } from 'react';

const OFFSETS = {
    up: 'translateY(28px)',
    down: 'translateY(-28px)',
    left: 'translateX(-32px)',
    right: 'translateX(32px)',
    zoom: 'scale(0.94)',
    none: 'none',
};

/**
 * Fades its children in (and slides them from `direction`) the first time they scroll into view; content already
 * on screen animates on page open. delay (ms) staggers items in a grid. With "reduce motion" on, nothing moves.
 */
export default function Reveal({ children, direction = 'up', delay = 0, duration = 700, threshold = 0.15, sx, ...props }) {
    const ref = useRef(null);
    const [shown, setShown] = useState(false);

    useEffect(() => {
        const node = ref.current;
        if (!node) return undefined;

        if (typeof IntersectionObserver === 'undefined' || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
            setShown(true);
            return undefined;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setShown(true);
                    observer.disconnect();
                }
            },
            { threshold, rootMargin: '0px 0px -40px 0px' },
        );
        observer.observe(node);

        return () => observer.disconnect();
    }, [threshold]);

    return (
        <Box
            ref={ref}
            sx={[
                {
                    opacity: shown ? 1 : 0,
                    transform: shown ? 'none' : OFFSETS[direction],
                    transition: `opacity ${duration}ms ease ${delay}ms, transform ${duration}ms cubic-bezier(0.2, 0.7, 0.2, 1) ${delay}ms`,
                    willChange: shown ? 'auto' : 'opacity, transform',
                    '@media (prefers-reduced-motion: reduce)': { opacity: 1, transform: 'none', transition: 'none' },
                },
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
            {...props}
        >
            {children}
        </Box>
    );
}
