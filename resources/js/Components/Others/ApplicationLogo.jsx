import { LogoMark } from '@/Components/Others/BrandLogo';

/**
 * The system logo (SAAT; the light or dark copy, with the theme).
 */
export default function ApplicationLogo({ className = '', size = 40 }) {
    return (
        <span className={'inline-block ' + className}>
            <LogoMark size={size} />
        </span>
    );
}
