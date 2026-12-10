import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center rounded-md bg-[#232D78]">
                <AppLogoIcon variant="white" className="h-3.5" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="truncate leading-tight font-semibold">
                    DIPTI Academic
                </span>
                <span className="truncate text-xs leading-tight text-muted-foreground">
                    Academic Automation
                </span>
            </div>
        </>
    );
}
