import { Head } from '@inertiajs/react';
import { AlertTriangle, ShieldCheck } from 'lucide-react';
import AppearanceToggle from '@/components/appearance-toggle';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type VerificationProps = {
    verification: {
        transcript_number: string;
        version: number;
        is_current: boolean;
        reissue_reason: string | null;
        issued_at: string;
        hash_verified: boolean;
        sha256_prefix: string;
        institute_name: string;
        student_code: string;
        student_name: string;
        program_label: string;
        batch_label: string;
        overall: {
            grand_total?: string;
            average?: string;
            grade?: string;
            status_code?: string;
        };
        semesters: Array<{
            semester_label: string;
            grade: string;
            status_code: string;
            subjects: Array<{
                subject_code: string;
                subject_name: string;
                total: number;
                grade: string;
            }>;
        }>;
    };
};

export default function TranscriptVerify({ verification }: VerificationProps) {
    return (
        <>
            <Head title={`Verify ${verification.transcript_number}`} />
            <AppearanceToggle className="fixed top-4 right-4 z-10" />
            <div className="mx-auto flex min-h-screen max-w-3xl flex-col gap-6 px-4 py-10">
                <Card className="border-2">
                    <CardHeader className="space-y-3 text-center">
                        <div className="flex justify-center">
                            {verification.is_current &&
                            verification.hash_verified ? (
                                <Badge className="gap-1.5 px-3 py-1 text-sm">
                                    <ShieldCheck className="h-4 w-4" />
                                    VERIFIED OFFICIAL TRANSCRIPT
                                </Badge>
                            ) : (
                                <Badge
                                    variant="destructive"
                                    className="gap-1.5 px-3 py-1 text-sm"
                                >
                                    <AlertTriangle className="h-4 w-4" />
                                    {!verification.is_current
                                        ? 'SUPERSEDED VERSION'
                                        : 'CHECKSUM MISMATCH'}
                                </Badge>
                            )}
                        </div>
                        <CardTitle className="text-xl">
                            {verification.institute_name}
                        </CardTitle>
                        <CardDescription className="font-mono">
                            Transcript No: {verification.transcript_number} (v
                            {verification.version}) • Issued:{' '}
                            {verification.issued_at}
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-6">
                        <div className="grid gap-3 rounded-lg border bg-muted/20 p-4 text-sm sm:grid-cols-2">
                            <div>
                                <strong>Student ID:</strong>{' '}
                                <span className="font-mono">
                                    {verification.student_code}
                                </span>
                            </div>
                            <div>
                                <strong>Student Name:</strong>{' '}
                                {verification.student_name}
                            </div>
                            <div>
                                <strong>Program:</strong>{' '}
                                {verification.program_label}
                            </div>
                            <div>
                                <strong>Batch:</strong>{' '}
                                {verification.batch_label}
                            </div>
                            <div>
                                <strong>Overall Grade:</strong>{' '}
                                <Badge variant="outline">
                                    {verification.overall.grade ?? '-'} (
                                    {verification.overall.status_code ?? '-'})
                                </Badge>
                            </div>
                            <div>
                                <strong>Document SHA-256:</strong>{' '}
                                <span className="font-mono text-xs">
                                    {verification.sha256_prefix}… (
                                    {verification.hash_verified
                                        ? 'Matched'
                                        : 'Missing/Mismatch'}
                                    )
                                </span>
                            </div>
                        </div>

                        {verification.semesters.map((sem, idx) => (
                            <div key={idx} className="space-y-2">
                                <h3 className="text-sm font-semibold">
                                    {sem.semester_label}
                                </h3>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Code</TableHead>
                                            <TableHead>Subject</TableHead>
                                            <TableHead className="text-center">
                                                Marks
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Grade
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {sem.subjects.map((sub, sIdx) => (
                                            <TableRow key={sIdx}>
                                                <TableCell className="font-mono text-xs">
                                                    {sub.subject_code}
                                                </TableCell>
                                                <TableCell>
                                                    {sub.subject_name}
                                                </TableCell>
                                                <TableCell className="text-center font-mono">
                                                    {sub.total}
                                                </TableCell>
                                                <TableCell className="text-center font-semibold">
                                                    {sub.grade}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
