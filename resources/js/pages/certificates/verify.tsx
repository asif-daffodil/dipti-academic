import { Head, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Ban,
    CheckCircle2,
    HelpCircle,
    Search,
    ShieldAlert,
} from 'lucide-react';
import AppearanceToggle from '@/components/appearance-toggle';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { lookup as verifyLookup } from '@/routes/certificates/verify';

type VerificationResult = {
    status: 'VALID' | 'REVOKED' | 'SUPERSEDED' | 'NOT FOUND' | 'TAMPERED';
    integrity_valid: boolean;
    institute_name: string;
    details: {
        certificate_number: string;
        student_name: string;
        program_name: string;
        batch_label: string;
        grade: string;
        issued_at: string;
    } | null;
};

export default function CertificateVerify({
    instituteName,
    queriedIdentifier,
    result,
}: {
    instituteName: string;
    queriedIdentifier: string;
    result: VerificationResult | null;
}) {
    const form = useForm({
        code: queriedIdentifier,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(verifyLookup.url());
    };

    const statusVisual = (() => {
        if (!result) {
            return null;
        }
        switch (result.status) {
            case 'VALID':
                return {
                    variant: 'default' as const,
                    icon: CheckCircle2,
                    message:
                        'This credential is authentic and verified against institutional records.',
                };
            case 'REVOKED':
                return {
                    variant: 'destructive' as const,
                    icon: Ban,
                    message:
                        'This certificate has been officially revoked and is no longer valid.',
                };
            case 'SUPERSEDED':
                return {
                    variant: 'secondary' as const,
                    icon: AlertTriangle,
                    message:
                        'This certificate has been superseded by a newer reissued version.',
                };
            case 'TAMPERED':
                return {
                    variant: 'destructive' as const,
                    icon: ShieldAlert,
                    message:
                        'Credential integrity check failed. This record could not be verified.',
                };
            default:
                return {
                    variant: 'secondary' as const,
                    icon: HelpCircle,
                    message:
                        'No matching certificate could be verified for the supplied reference.',
                };
        }
    })();

    return (
        <>
            <Head title={`Verify Certificate — ${instituteName}`} />
            <AppearanceToggle className="fixed top-4 right-4 z-10" />
            <div className="mx-auto flex min-h-screen w-full max-w-xl flex-col justify-center gap-6 px-4 py-8">
                <Card className="border-2 shadow-sm">
                    <CardHeader className="space-y-2 text-center">
                        <CardTitle className="text-xl leading-snug">
                            {instituteName}
                        </CardTitle>
                        <CardDescription>
                            Public Academic Certificate Verification Portal
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-6">
                        <form onSubmit={submit} className="space-y-3">
                            <Input
                                name="code"
                                value={form.data.code}
                                onChange={(e) =>
                                    form.setData('code', e.target.value)
                                }
                                placeholder="Verification code or CERT-PROGRAM-YYYY-SEQ"
                                aria-label="Verification code or certificate number"
                                className="h-11 font-mono text-sm uppercase"
                                required
                            />
                            <Button
                                type="submit"
                                className="h-11 w-full"
                                disabled={form.processing}
                            >
                                <Search className="mr-2 h-4 w-4" />
                                {form.processing
                                    ? 'Verifying...'
                                    : 'Verify Certificate'}
                            </Button>
                        </form>

                        {result && statusVisual && (
                            <div className="space-y-4 rounded-xl border bg-muted/20 p-4">
                                <div className="flex flex-col items-center gap-2 text-center">
                                    <Badge
                                        variant={statusVisual.variant}
                                        className="gap-1.5 px-3.5 py-1.5 text-sm font-semibold"
                                    >
                                        <statusVisual.icon className="h-4 w-4" />
                                        {result.status}
                                    </Badge>
                                    <p className="text-xs text-muted-foreground">
                                        {statusVisual.message}
                                    </p>
                                </div>

                                {result.details && (
                                    <dl className="grid grid-cols-1 gap-3 border-t pt-4 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Recipient Name
                                            </dt>
                                            <dd className="font-semibold">
                                                {result.details.student_name}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Certificate No.
                                            </dt>
                                            <dd className="font-mono font-medium">
                                                {
                                                    result.details
                                                        .certificate_number
                                                }
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Program
                                            </dt>
                                            <dd className="font-medium">
                                                {result.details.program_name}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Batch
                                            </dt>
                                            <dd className="font-medium">
                                                {result.details.batch_label}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Grade
                                            </dt>
                                            <dd>
                                                <Badge variant="outline">
                                                    {result.details.grade}
                                                </Badge>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Issue Date
                                            </dt>
                                            <dd className="font-medium">
                                                {result.details.issued_at}
                                            </dd>
                                        </div>
                                    </dl>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
