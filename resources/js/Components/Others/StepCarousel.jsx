import Box from '@mui/material/Box';
import { Children, useEffect, useRef } from 'react';

/**
 * Slides between steps side by side, so the box keeps one size whatever step is shown.
 * Each step scrolls on its own; steps that are off screen can't be focused or read by screen readers.
 *
 *   <StepCarousel active={step - 1}>
 *     <StepOne />
 *     <StepTwo />
 *   </StepCarousel>
 *
 * active: index of the visible step. The carousel fills its parent's height (give the parent one).
 */
export default function StepCarousel({ active = 0, children, panelSx, sx }) {
    const panels = Children.toArray(children);
    const count = panels.length || 1;
    const panelRefs = useRef([]);

    // Start each step at its top when it slides in.
    useEffect(() => {
        panelRefs.current[active]?.scrollTo?.({ top: 0 });
    }, [active]);

    return (
        <Box sx={[{ position: 'relative', overflow: 'hidden', flex: '1 1 auto', minHeight: 0, height: '100%' }, ...(Array.isArray(sx) ? sx : [sx])]}>
            <Box
                sx={{
                    display: 'flex',
                    height: '100%',
                    width: `${count * 100}%`,
                    transform: `translateX(-${(active * 100) / count}%)`,
                    transition: 'transform 350ms cubic-bezier(0.4, 0, 0.2, 1)',
                    '@media (prefers-reduced-motion: reduce)': { transition: 'none' },
                }}
            >
                {panels.map((panel, index) => {
                    const hidden = index !== active;

                    return (
                        <Box
                            key={index}
                            ref={(node) => (panelRefs.current[index] = node)}
                            role="group"
                            aria-roledescription="step"
                            aria-label={`Step ${index + 1} of ${count}`}
                            aria-hidden={hidden || undefined}
                            // inert: no focus, clicks or screen reader on the steps that are off screen.
                            {...(hidden ? { inert: '' } : {})}
                            sx={[
                                { width: `${100 / count}%`, height: '100%', flexShrink: 0, overflowY: 'auto', px: 3, py: 3, boxSizing: 'border-box' },
                                ...(Array.isArray(panelSx) ? panelSx : [panelSx]),
                            ]}
                        >
                            {panel}
                        </Box>
                    );
                })}
            </Box>
        </Box>
    );
}
