import { Head, Link, usePage } from '@inertiajs/react';
import {
    Award,
    BarChart3,
    BookOpenCheck,
    CalendarCheck,
    ClipboardList,
    FileText,
    Globe,
    Mail,
    MapPin,
    PhoneCall,
    ShieldCheck,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import AppearanceToggle from '@/components/appearance-toggle';
import { dashboard, login } from '@/routes';
import { index as verifyCertificate } from '@/routes/certificates/verify';

type Feature = {
    title: string;
    description: string;
    icon: LucideIcon;
};

const features: Feature[] = [
    {
        title: 'Students & Enrollment',
        description:
            'Programs, tracks, batches and semesters with bulk roster import from Excel.',
        icon: Users,
    },
    {
        title: 'Attendance',
        description:
            'One-tap class attendance, workbook import and monthly submission to Accounts.',
        icon: CalendarCheck,
    },
    {
        title: 'Marks & Tabulation',
        description:
            'Spreadsheet-style marks entry with a Draft → Approved → Locked review workflow.',
        icon: ClipboardList,
    },
    {
        title: 'Semester Results',
        description:
            'Rule-based grading engine with published, tamper-proof result snapshots.',
        icon: BookOpenCheck,
    },
    {
        title: 'Transcripts',
        description:
            'Official transcripts with QR verification and bulk PDF export.',
        icon: FileText,
    },
    {
        title: 'Certificates',
        description:
            'Diplomas and certificates with signed verification codes anyone can check.',
        icon: Award,
    },
    {
        title: 'Student Follow-up',
        description:
            'Automatic cases for repeated absences so the follow-up team can reach out early.',
        icon: PhoneCall,
    },
    {
        title: 'Reports & Dashboards',
        description:
            'Attendance, activity and performance reports with Excel and PDF downloads.',
        icon: BarChart3,
    },
];

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Welcome" />
            <div className="flex min-h-screen flex-col bg-[#F8FAFC] text-[#1E293B] dark:bg-[#0B1020] dark:text-[#E2E8F0]">
                <header className="border-b border-[#E2E8F0] bg-white dark:border-white/10 dark:bg-[#0F172A]">
                    <div className="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                        <a
                            href="https://dipti.com.bd"
                            target="_blank"
                            rel="noreferrer"
                            className="flex items-center gap-3"
                        >
                            <AppLogoIcon className="h-8" />
                            <span className="hidden border-l border-[#E2E8F0] pl-3 text-sm font-semibold text-[#232D78] sm:inline dark:border-white/15 dark:text-white">
                                Academic Automation
                            </span>
                        </a>
                        <nav className="flex items-center gap-2">
                            <AppearanceToggle />
                            {auth.user ? (
                                <Link
                                    href={dashboard()}
                                    className="rounded-md bg-[#F26522] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#D9541A]"
                                >
                                    Go to Dashboard
                                </Link>
                            ) : (
                                <Link
                                    href={login()}
                                    className="rounded-md bg-[#F26522] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#D9541A]"
                                >
                                    Log in
                                </Link>
                            )}
                        </nav>
                    </div>
                </header>

                <main className="flex-1">
                    <section className="bg-gradient-to-br from-[#232D78] via-[#1E2766] to-[#141B4D] text-white">
                        <div className="mx-auto grid w-full max-w-6xl gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[1.4fr_1fr] lg:items-center lg:py-24">
                            <div>
                                <p className="mb-4 inline-flex items-center rounded-full bg-white/10 px-3 py-1 text-xs font-medium tracking-wide text-orange-200 uppercase">
                                    A pioneer in professional training since
                                    2004
                                </p>
                                <h1 className="text-3xl leading-tight font-bold sm:text-4xl lg:text-5xl">
                                    DIPTI Academic{' '}
                                    <span className="text-[#F26522]">
                                        Automation
                                    </span>
                                </h1>
                                <p className="mt-5 max-w-xl text-base leading-relaxed text-slate-200 sm:text-lg">
                                    One place for Daffodil International
                                    Professional Training Institute to manage
                                    students, attendance, marks, results,
                                    transcripts and certificates.
                                </p>
                                <div className="mt-8 flex flex-wrap gap-3">
                                    {auth.user ? (
                                        <Link
                                            href={dashboard()}
                                            className="rounded-md bg-[#F26522] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[#D9541A]"
                                        >
                                            Go to Dashboard
                                        </Link>
                                    ) : (
                                        <Link
                                            href={login()}
                                            className="rounded-md bg-[#F26522] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[#D9541A]"
                                        >
                                            Staff Log in
                                        </Link>
                                    )}
                                    <Link
                                        href={verifyCertificate()}
                                        className="inline-flex items-center gap-2 rounded-md border border-white/30 px-5 py-3 text-sm font-semibold text-white transition hover:bg-white/10"
                                    >
                                        <ShieldCheck className="size-4" />
                                        Verify a Certificate
                                    </Link>
                                </div>
                            </div>

                            <div className="rounded-xl border border-white/15 bg-white/5 p-6 backdrop-blur">
                                <h2 className="text-sm font-semibold tracking-wide text-orange-200 uppercase">
                                    Who uses this system
                                </h2>
                                <ul className="mt-4 space-y-3 text-sm text-slate-100">
                                    <li>Academic Section</li>
                                    <li>Course Coordinators</li>
                                    <li>Teachers</li>
                                    <li>Follow-up Team</li>
                                    <li>Accounts</li>
                                </ul>
                                <p className="mt-5 text-xs leading-relaxed text-slate-300">
                                    Each role sees only the work it is
                                    responsible for. Every change is recorded in
                                    the audit log.
                                </p>
                            </div>
                        </div>
                    </section>

                    <section className="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6">
                        <div className="max-w-2xl">
                            <h2 className="text-2xl font-bold text-[#232D78] dark:text-white">
                                What the system covers
                            </h2>
                            <p className="mt-2 text-[#64748B] dark:text-slate-400">
                                From admission to certificate, the full academic
                                journey of a DIPTI student.
                            </p>
                        </div>
                        <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {features.map((feature) => (
                                <div
                                    key={feature.title}
                                    className="rounded-xl border border-[#E2E8F0] bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#111827]"
                                >
                                    <div className="flex size-10 items-center justify-center rounded-lg bg-[#F26522]/10 text-[#F26522]">
                                        <feature.icon className="size-5" />
                                    </div>
                                    <h3 className="mt-4 font-semibold text-[#1E293B] dark:text-white">
                                        {feature.title}
                                    </h3>
                                    <p className="mt-1 text-sm leading-relaxed text-[#64748B] dark:text-slate-400">
                                        {feature.description}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </section>
                </main>

                <footer className="border-t border-[#E2E8F0] bg-white dark:border-white/10 dark:bg-[#0F172A]">
                    <div className="mx-auto grid w-full max-w-6xl gap-6 px-4 py-10 text-sm sm:px-6 md:grid-cols-[1.2fr_1fr]">
                        <div>
                            <AppLogoIcon className="h-8" />
                            <p className="mt-3 max-w-md text-[#64748B] dark:text-slate-400">
                                Daffodil International Professional Training
                                Institute, developing globally competent
                                professionals since 2004.
                            </p>
                        </div>
                        <ul className="space-y-3 text-[#475569] dark:text-slate-300">
                            <li className="flex items-start gap-2">
                                <MapPin className="mt-0.5 size-4 shrink-0 text-[#F26522]" />
                                Daffodil Plaza, 4/2, Sobhanbag, Mirpur Road,
                                Dhaka-1207
                            </li>
                            <li className="flex items-center gap-2">
                                <Mail className="size-4 shrink-0 text-[#F26522]" />
                                <a
                                    href="mailto:info@dipti.com.bd"
                                    className="hover:underline"
                                >
                                    info@dipti.com.bd
                                </a>
                            </li>
                            <li className="flex items-center gap-2">
                                <Globe className="size-4 shrink-0 text-[#F26522]" />
                                <a
                                    href="https://dipti.com.bd"
                                    target="_blank"
                                    rel="noreferrer"
                                    className="hover:underline"
                                >
                                    dipti.com.bd
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div className="border-t border-[#E2E8F0] py-4 text-center text-xs text-[#64748B] dark:border-white/10 dark:text-slate-500">
                        © {new Date().getFullYear()} Daffodil International
                        Professional Training Institute (DIPTI). All rights
                        reserved.
                    </div>
                </footer>
            </div>
        </>
    );
}
