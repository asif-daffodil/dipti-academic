import { cn } from '@/lib/utils';

type AppLogoIconProps = {
    className?: string;
    /**
     * `auto` shows the colour logo in light mode and the white logo in dark mode.
     */
    variant?: 'auto' | 'color' | 'white';
};

const LOGO_ALT =
    'Daffodil International Professional Training Institute (DIPTI)';

export default function AppLogoIcon({
    className,
    variant = 'auto',
}: AppLogoIconProps) {
    if (variant === 'color') {
        return (
            <img
                src="/images/dipti-logo.webp"
                alt={LOGO_ALT}
                className={cn('w-auto object-contain', className)}
            />
        );
    }

    if (variant === 'white') {
        return (
            <img
                src="/images/dipti-logo-white.webp"
                alt={LOGO_ALT}
                className={cn('w-auto object-contain', className)}
            />
        );
    }

    return (
        <>
            <img
                src="/images/dipti-logo.webp"
                alt={LOGO_ALT}
                className={cn('w-auto object-contain dark:hidden', className)}
            />
            <img
                src="/images/dipti-logo-white.webp"
                alt={LOGO_ALT}
                className={cn(
                    'hidden w-auto object-contain dark:block',
                    className,
                )}
            />
        </>
    );
}
