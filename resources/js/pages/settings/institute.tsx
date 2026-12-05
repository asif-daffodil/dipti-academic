import { Head, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    edit as editInstitute,
    update as updateInstitute,
} from '@/routes/institute';

type SignatoryItem = {
    name: string;
    title: string;
    order?: number;
    signature_path?: string | null;
};

type CertificateEligibilityConfig = {
    require_program_completed: boolean;
    require_final_passed_published: boolean;
    disallow_payment_hold: boolean;
    disallow_student_hold: boolean;
};

type AttendanceSettingsConfig = {
    edit_window_hours: number;
    lock_teacher_after_edit_window: boolean;
    accounts_submission_due_day: number;
    default_session_credit: number;
    round_precision: number;
    round_mode: string;
};

type FollowupSettingsConfig = {
    low_attendance_percent: number;
    consecutive_absences_threshold: number;
    absent_followup_threshold: number;
    auto_create_from_attendance: boolean;
    auto_close_on_return: boolean;
    return_present_sessions: number;
    in_app_notifications_enabled: boolean;
    sms_enabled: boolean;
    email_enabled: boolean;
};

type ActivitySettingsConfig = {
    default_max_marks: number;
    late_grace_minutes: number;
    late_penalty_percent: number;
    include_homework_in_assignment_mapping: boolean;
    mapping_round_precision: number;
    mapping_round_mode: string;
    risk_min_missing_activities: number;
    risk_logic_mode: string;
    participation_attendance_weight: number;
    participation_activity_weight: number;
    composite_marks_weight: number;
    composite_participation_weight: number;
    top_bottom_limit: number;
};

type InstituteSettingRecord = {
    id: number;
    institute_name: string;
    address: string | null;
    logo_path: string | null;
    signatories: SignatoryItem[] | null;
    certificate_eligibility?: CertificateEligibilityConfig | null;
};

export default function InstituteSettings({
    setting,
    resolvedEligibility,
    resolvedAttendanceSettings,
    resolvedFollowupSettings,
    resolvedActivitySettings,
}: {
    setting: InstituteSettingRecord;
    resolvedEligibility?: CertificateEligibilityConfig;
    resolvedAttendanceSettings?: AttendanceSettingsConfig;
    resolvedFollowupSettings?: FollowupSettingsConfig;
    resolvedActivitySettings?: ActivitySettingsConfig;
}) {
    const [instituteName, setInstituteName] = useState(setting.institute_name);
    const [address, setAddress] = useState(setting.address ?? '');
    const [logoFile, setLogoFile] = useState<File | null>(null);
    const [signatories, setSignatories] = useState<SignatoryItem[]>(
        setting.signatories && setting.signatories.length > 0
            ? setting.signatories
            : [
                  {
                      name: 'Course Coordinator',
                      title: 'Course Coordinator',
                      order: 1,
                  },
              ],
    );
    const [sigFiles, setSigFiles] = useState<Record<number, File>>({});
    const [eligibility, setEligibility] =
        useState<CertificateEligibilityConfig>({
            require_program_completed:
                resolvedEligibility?.require_program_completed ?? true,
            require_final_passed_published:
                resolvedEligibility?.require_final_passed_published ?? true,
            disallow_payment_hold:
                resolvedEligibility?.disallow_payment_hold ?? true,
            disallow_student_hold:
                resolvedEligibility?.disallow_student_hold ?? true,
        });
    const [attSettings, setAttSettings] = useState<AttendanceSettingsConfig>({
        edit_window_hours: resolvedAttendanceSettings?.edit_window_hours ?? 48,
        lock_teacher_after_edit_window:
            resolvedAttendanceSettings?.lock_teacher_after_edit_window ?? false,
        accounts_submission_due_day:
            resolvedAttendanceSettings?.accounts_submission_due_day ?? 10,
        default_session_credit:
            resolvedAttendanceSettings?.default_session_credit ?? 1,
        round_precision: resolvedAttendanceSettings?.round_precision ?? 0,
        round_mode: resolvedAttendanceSettings?.round_mode ?? 'half_up',
    });
    const [followupSettings, setFollowupSettings] =
        useState<FollowupSettingsConfig>({
            low_attendance_percent:
                resolvedFollowupSettings?.low_attendance_percent ?? 75,
            consecutive_absences_threshold:
                resolvedFollowupSettings?.consecutive_absences_threshold ?? 3,
            absent_followup_threshold:
                resolvedFollowupSettings?.absent_followup_threshold ?? 2,
            auto_create_from_attendance:
                resolvedFollowupSettings?.auto_create_from_attendance ?? true,
            auto_close_on_return:
                resolvedFollowupSettings?.auto_close_on_return ?? true,
            return_present_sessions:
                resolvedFollowupSettings?.return_present_sessions ?? 1,
            in_app_notifications_enabled:
                resolvedFollowupSettings?.in_app_notifications_enabled ?? true,
            sms_enabled: resolvedFollowupSettings?.sms_enabled ?? false,
            email_enabled: resolvedFollowupSettings?.email_enabled ?? false,
        });
    const [activitySettings, setActivitySettings] =
        useState<ActivitySettingsConfig>({
            default_max_marks:
                resolvedActivitySettings?.default_max_marks ?? 10,
            late_grace_minutes:
                resolvedActivitySettings?.late_grace_minutes ?? 0,
            late_penalty_percent:
                resolvedActivitySettings?.late_penalty_percent ?? 0,
            include_homework_in_assignment_mapping:
                resolvedActivitySettings?.include_homework_in_assignment_mapping ??
                true,
            mapping_round_precision:
                resolvedActivitySettings?.mapping_round_precision ?? 0,
            mapping_round_mode:
                resolvedActivitySettings?.mapping_round_mode ?? 'half_up',
            risk_min_missing_activities:
                resolvedActivitySettings?.risk_min_missing_activities ?? 1,
            risk_logic_mode: resolvedActivitySettings?.risk_logic_mode ?? 'and',
            participation_attendance_weight:
                resolvedActivitySettings?.participation_attendance_weight ??
                0.5,
            participation_activity_weight:
                resolvedActivitySettings?.participation_activity_weight ?? 0.5,
            composite_marks_weight:
                resolvedActivitySettings?.composite_marks_weight ?? 0.6,
            composite_participation_weight:
                resolvedActivitySettings?.composite_participation_weight ?? 0.4,
            top_bottom_limit: resolvedActivitySettings?.top_bottom_limit ?? 5,
        });
    const [processing, setProcessing] = useState(false);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        setProcessing(true);

        const fd = new FormData();
        fd.append('institute_name', instituteName);
        fd.append('address', address);
        if (logoFile) {
            fd.append('logo', logoFile);
        }

        signatories.forEach((sig, index) => {
            fd.append(`signatories[${index}][name]`, sig.name);
            fd.append(`signatories[${index}][title]`, sig.title);
            fd.append(
                `signatories[${index}][order]`,
                String(sig.order ?? index + 1),
            );
            if (sig.signature_path) {
                fd.append(
                    `signatories[${index}][signature_path]`,
                    sig.signature_path,
                );
            }
            if (sigFiles[index]) {
                fd.append(`signature_files[${index}]`, sigFiles[index]);
            }
        });

        fd.append(
            'certificate_eligibility[require_program_completed]',
            eligibility.require_program_completed ? '1' : '0',
        );
        fd.append(
            'certificate_eligibility[require_final_passed_published]',
            eligibility.require_final_passed_published ? '1' : '0',
        );
        fd.append(
            'certificate_eligibility[disallow_payment_hold]',
            eligibility.disallow_payment_hold ? '1' : '0',
        );
        fd.append(
            'certificate_eligibility[disallow_student_hold]',
            eligibility.disallow_student_hold ? '1' : '0',
        );
        fd.append(
            'attendance_settings[edit_window_hours]',
            String(attSettings.edit_window_hours),
        );
        fd.append(
            'attendance_settings[lock_teacher_after_edit_window]',
            attSettings.lock_teacher_after_edit_window ? '1' : '0',
        );
        fd.append(
            'attendance_settings[accounts_submission_due_day]',
            String(attSettings.accounts_submission_due_day),
        );
        fd.append(
            'attendance_settings[default_session_credit]',
            String(attSettings.default_session_credit),
        );
        fd.append(
            'attendance_settings[round_precision]',
            String(attSettings.round_precision),
        );
        fd.append('attendance_settings[round_mode]', attSettings.round_mode);
        fd.append(
            'followup_settings[low_attendance_percent]',
            String(followupSettings.low_attendance_percent),
        );
        fd.append(
            'followup_settings[consecutive_absences_threshold]',
            String(followupSettings.consecutive_absences_threshold),
        );
        fd.append(
            'followup_settings[absent_followup_threshold]',
            String(followupSettings.absent_followup_threshold),
        );
        fd.append(
            'followup_settings[return_present_sessions]',
            String(followupSettings.return_present_sessions),
        );
        fd.append(
            'followup_settings[auto_create_from_attendance]',
            followupSettings.auto_create_from_attendance ? '1' : '0',
        );
        fd.append(
            'followup_settings[auto_close_on_return]',
            followupSettings.auto_close_on_return ? '1' : '0',
        );
        fd.append(
            'followup_settings[in_app_notifications_enabled]',
            followupSettings.in_app_notifications_enabled ? '1' : '0',
        );
        fd.append(
            'followup_settings[sms_enabled]',
            followupSettings.sms_enabled ? '1' : '0',
        );
        fd.append(
            'followup_settings[email_enabled]',
            followupSettings.email_enabled ? '1' : '0',
        );
        fd.append(
            'activity_settings[default_max_marks]',
            String(activitySettings.default_max_marks),
        );
        fd.append(
            'activity_settings[late_grace_minutes]',
            String(activitySettings.late_grace_minutes),
        );
        fd.append(
            'activity_settings[late_penalty_percent]',
            String(activitySettings.late_penalty_percent),
        );
        fd.append(
            'activity_settings[include_homework_in_assignment_mapping]',
            activitySettings.include_homework_in_assignment_mapping ? '1' : '0',
        );
        fd.append(
            'activity_settings[mapping_round_precision]',
            String(activitySettings.mapping_round_precision),
        );
        fd.append(
            'activity_settings[mapping_round_mode]',
            activitySettings.mapping_round_mode,
        );
        fd.append(
            'activity_settings[risk_min_missing_activities]',
            String(activitySettings.risk_min_missing_activities),
        );
        fd.append(
            'activity_settings[risk_logic_mode]',
            activitySettings.risk_logic_mode,
        );
        fd.append(
            'activity_settings[participation_attendance_weight]',
            String(activitySettings.participation_attendance_weight),
        );
        fd.append(
            'activity_settings[participation_activity_weight]',
            String(activitySettings.participation_activity_weight),
        );
        fd.append(
            'activity_settings[composite_marks_weight]',
            String(activitySettings.composite_marks_weight),
        );
        fd.append(
            'activity_settings[composite_participation_weight]',
            String(activitySettings.composite_participation_weight),
        );
        fd.append(
            'activity_settings[top_bottom_limit]',
            String(activitySettings.top_bottom_limit),
        );

        router.post(updateInstitute.url(), fd, {
            forceFormData: true,
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <>
            <Head title="Institute & Signatory Settings" />
            <div className="space-y-6">
                <Card>
                    <CardHeader>
                        <CardTitle>Institute Profile & Branding</CardTitle>
                        <CardDescription>
                            Configure institute title, address, official logo,
                            and transcript signatory blocks with signature
                            images.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            <div className="space-y-1">
                                <Label htmlFor="inst-name">
                                    Institute Name
                                </Label>
                                <Input
                                    id="inst-name"
                                    value={instituteName}
                                    onChange={(e) =>
                                        setInstituteName(e.target.value)
                                    }
                                    required
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="inst-address">Address</Label>
                                <Textarea
                                    id="inst-address"
                                    value={address}
                                    onChange={(e) => setAddress(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="inst-logo">
                                    Official Logo (PNG/JPG)
                                </Label>
                                <Input
                                    id="inst-logo"
                                    type="file"
                                    accept=".png,.jpg,.jpeg"
                                    onChange={(e) =>
                                        setLogoFile(e.target.files?.[0] ?? null)
                                    }
                                />
                                {setting.logo_path && (
                                    <p className="text-xs text-muted-foreground">
                                        Current logo stored at:{' '}
                                        {setting.logo_path}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-3">
                                <div className="flex items-center justify-between">
                                    <Label>Transcript Signatories</Label>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setSignatories((prev) => [
                                                ...prev,
                                                {
                                                    name: '',
                                                    title: '',
                                                    order: prev.length + 1,
                                                },
                                            ])
                                        }
                                    >
                                        <Plus className="mr-1.5 h-3.5 w-3.5" />
                                        Add Signatory
                                    </Button>
                                </div>

                                {signatories.map((sig, idx) => (
                                    <div
                                        key={idx}
                                        className="grid gap-3 rounded-lg border p-3 sm:grid-cols-3"
                                    >
                                        <div className="space-y-1">
                                            <Label>Name</Label>
                                            <Input
                                                value={sig.name}
                                                onChange={(e) =>
                                                    setSignatories((prev) =>
                                                        prev.map((s, i) =>
                                                            i === idx
                                                                ? {
                                                                      ...s,
                                                                      name: e
                                                                          .target
                                                                          .value,
                                                                  }
                                                                : s,
                                                        ),
                                                    )
                                                }
                                                required
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label>Title</Label>
                                            <Input
                                                value={sig.title}
                                                onChange={(e) =>
                                                    setSignatories((prev) =>
                                                        prev.map((s, i) =>
                                                            i === idx
                                                                ? {
                                                                      ...s,
                                                                      title: e
                                                                          .target
                                                                          .value,
                                                                  }
                                                                : s,
                                                        ),
                                                    )
                                                }
                                                required
                                            />
                                        </div>
                                        <div className="flex items-end gap-2">
                                            <div className="flex-1 space-y-1">
                                                <Label>Signature Image</Label>
                                                <Input
                                                    type="file"
                                                    accept=".png,.jpg,.jpeg"
                                                    onChange={(e) => {
                                                        const f =
                                                            e.target.files?.[0];
                                                        if (f) {
                                                            setSigFiles(
                                                                (prev) => ({
                                                                    ...prev,
                                                                    [idx]: f,
                                                                }),
                                                            );
                                                        }
                                                    }}
                                                />
                                            </div>
                                            {signatories.length > 1 && (
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setSignatories((prev) =>
                                                            prev.filter(
                                                                (_, i) =>
                                                                    i !== idx,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <div className="space-y-3 rounded-lg border p-4">
                                <div>
                                    <h3 className="text-sm font-medium">
                                        Certificate Eligibility Rules
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        Configure which requirements are
                                        enforced when issuing official
                                        certificates.
                                    </p>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                eligibility.require_program_completed
                                            }
                                            onCheckedChange={(checked) =>
                                                setEligibility((prev) => ({
                                                    ...prev,
                                                    require_program_completed:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Require completed program enrollment
                                        </span>
                                    </label>

                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                eligibility.require_final_passed_published
                                            }
                                            onCheckedChange={(checked) =>
                                                setEligibility((prev) => ({
                                                    ...prev,
                                                    require_final_passed_published:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Require published Final PASS result
                                        </span>
                                    </label>

                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                eligibility.disallow_payment_hold
                                            }
                                            onCheckedChange={(checked) =>
                                                setEligibility((prev) => ({
                                                    ...prev,
                                                    disallow_payment_hold:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Block students with payment hold
                                        </span>
                                    </label>

                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                eligibility.disallow_student_hold
                                            }
                                            onCheckedChange={(checked) =>
                                                setEligibility((prev) => ({
                                                    ...prev,
                                                    disallow_student_hold:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Block students with general student
                                            hold
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div className="space-y-3 rounded-lg border p-4">
                                <div>
                                    <h3 className="text-sm font-medium">
                                        Attendance Capture &amp; Submission
                                        Rules
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        Configure the session edit window
                                        (default 48h), monthly Accounts
                                        submission deadline day (default 10th),
                                        and default rounding rules.
                                    </p>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-4">
                                    <div className="space-y-1">
                                        <Label htmlFor="att-window">
                                            Edit Window (Hours)
                                        </Label>
                                        <Input
                                            id="att-window"
                                            type="number"
                                            min="0"
                                            max="720"
                                            value={
                                                attSettings.edit_window_hours
                                            }
                                            onChange={(e) =>
                                                setAttSettings((prev) => ({
                                                    ...prev,
                                                    edit_window_hours:
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="att-due-day">
                                            Accounts Due Day
                                        </Label>
                                        <Input
                                            id="att-due-day"
                                            type="number"
                                            min="1"
                                            max="28"
                                            value={
                                                attSettings.accounts_submission_due_day
                                            }
                                            onChange={(e) =>
                                                setAttSettings((prev) => ({
                                                    ...prev,
                                                    accounts_submission_due_day:
                                                        Number(
                                                            e.target.value,
                                                        ) || 10,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="att-credit">
                                            Default Credit
                                        </Label>
                                        <Input
                                            id="att-credit"
                                            type="number"
                                            step="0.25"
                                            min="0.25"
                                            max="4"
                                            value={
                                                attSettings.default_session_credit
                                            }
                                            onChange={(e) =>
                                                setAttSettings((prev) => ({
                                                    ...prev,
                                                    default_session_credit:
                                                        Number(
                                                            e.target.value,
                                                        ) || 1,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="att-precision">
                                            Round Precision
                                        </Label>
                                        <Input
                                            id="att-precision"
                                            type="number"
                                            min="0"
                                            max="4"
                                            value={attSettings.round_precision}
                                            onChange={(e) =>
                                                setAttSettings((prev) => ({
                                                    ...prev,
                                                    round_precision:
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                }))
                                            }
                                        />
                                    </div>
                                </div>

                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={
                                            attSettings.lock_teacher_after_edit_window
                                        }
                                        onCheckedChange={(checked) =>
                                            setAttSettings((prev) => ({
                                                ...prev,
                                                lock_teacher_after_edit_window:
                                                    Boolean(checked),
                                            }))
                                        }
                                    />
                                    <span>
                                        Restrict teachers from editing after
                                        window closes (otherwise post-window
                                        edits require an audited reason)
                                    </span>
                                </label>
                            </div>

                            <div className="space-y-3 rounded-lg border p-4">
                                <div>
                                    <h3 className="text-sm font-medium">
                                        Follow-Up Thresholds &amp; Notifications
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        Configure reporting thresholds,
                                        automatic follow-up case opening &amp;
                                        closing on student return, and optional
                                        SMS/Email gateways.
                                    </p>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-4">
                                    <div className="space-y-1">
                                        <Label htmlFor="fu-low-pct">
                                            Low Attendance (%)
                                        </Label>
                                        <Input
                                            id="fu-low-pct"
                                            type="number"
                                            min="0"
                                            max="100"
                                            value={
                                                followupSettings.low_attendance_percent
                                            }
                                            onChange={(e) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    low_attendance_percent:
                                                        Number(
                                                            e.target.value,
                                                        ) || 75,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="fu-consec">
                                            Consecutive Absences
                                        </Label>
                                        <Input
                                            id="fu-consec"
                                            type="number"
                                            min="1"
                                            max="30"
                                            value={
                                                followupSettings.consecutive_absences_threshold
                                            }
                                            onChange={(e) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    consecutive_absences_threshold:
                                                        Number(
                                                            e.target.value,
                                                        ) || 3,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="fu-absent-thresh">
                                            Auto-Case Threshold
                                        </Label>
                                        <Input
                                            id="fu-absent-thresh"
                                            type="number"
                                            min="1"
                                            max="30"
                                            value={
                                                followupSettings.absent_followup_threshold
                                            }
                                            onChange={(e) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    absent_followup_threshold:
                                                        Number(
                                                            e.target.value,
                                                        ) || 2,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="fu-return-cnt">
                                            Return Present Count
                                        </Label>
                                        <Input
                                            id="fu-return-cnt"
                                            type="number"
                                            min="1"
                                            max="10"
                                            value={
                                                followupSettings.return_present_sessions
                                            }
                                            onChange={(e) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    return_present_sessions:
                                                        Number(
                                                            e.target.value,
                                                        ) || 1,
                                                }))
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                followupSettings.auto_create_from_attendance
                                            }
                                            onCheckedChange={(checked) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    auto_create_from_attendance:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Auto-open follow-up case at absent
                                            threshold
                                        </span>
                                    </label>
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                followupSettings.auto_close_on_return
                                            }
                                            onCheckedChange={(checked) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    auto_close_on_return:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Auto-close follow-up case when
                                            student returns Present
                                        </span>
                                    </label>
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                followupSettings.in_app_notifications_enabled
                                            }
                                            onCheckedChange={(checked) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    in_app_notifications_enabled:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Send In-App notifications to
                                            Follow-Up Team
                                        </span>
                                    </label>
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                followupSettings.sms_enabled
                                            }
                                            onCheckedChange={(checked) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    sms_enabled:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Enable SMS Alert Gateway (off by
                                            default)
                                        </span>
                                    </label>
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={
                                                followupSettings.email_enabled
                                            }
                                            onCheckedChange={(checked) =>
                                                setFollowupSettings((prev) => ({
                                                    ...prev,
                                                    email_enabled:
                                                        Boolean(checked),
                                                }))
                                            }
                                        />
                                        <span>
                                            Enable Email Alert Gateway (off by
                                            default)
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div className="space-y-3 rounded-lg border p-4">
                                <div>
                                    <h3 className="text-sm font-medium">
                                        Class Activities, Lateness &amp; Risk
                                        Monitoring Rules
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        Configure activity lateness grace period
                                        and penalty, 2026 component mapping
                                        rounding, risk-flag thresholds, and
                                        dashboard ranking limits.
                                    </p>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-4">
                                    <div className="space-y-1">
                                        <Label htmlFor="act-default-max">
                                            Default Max Marks
                                        </Label>
                                        <Input
                                            id="act-default-max"
                                            type="number"
                                            min="1"
                                            step="0.5"
                                            value={
                                                activitySettings.default_max_marks
                                            }
                                            onChange={(e) =>
                                                setActivitySettings((prev) => ({
                                                    ...prev,
                                                    default_max_marks:
                                                        Number(
                                                            e.target.value,
                                                        ) || 10,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="act-grace">
                                            Late Grace (Minutes)
                                        </Label>
                                        <Input
                                            id="act-grace"
                                            type="number"
                                            min="0"
                                            max="10080"
                                            value={
                                                activitySettings.late_grace_minutes
                                            }
                                            onChange={(e) =>
                                                setActivitySettings((prev) => ({
                                                    ...prev,
                                                    late_grace_minutes:
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="act-penalty">
                                            Late Penalty (%)
                                        </Label>
                                        <Input
                                            id="act-penalty"
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="1"
                                            value={
                                                activitySettings.late_penalty_percent
                                            }
                                            onChange={(e) =>
                                                setActivitySettings((prev) => ({
                                                    ...prev,
                                                    late_penalty_percent:
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="risk-min-missing">
                                            Risk Min Missing Work
                                        </Label>
                                        <Input
                                            id="risk-min-missing"
                                            type="number"
                                            min="1"
                                            max="50"
                                            value={
                                                activitySettings.risk_min_missing_activities
                                            }
                                            onChange={(e) =>
                                                setActivitySettings((prev) => ({
                                                    ...prev,
                                                    risk_min_missing_activities:
                                                        Number(
                                                            e.target.value,
                                                        ) || 1,
                                                }))
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="risk-logic">
                                            Risk Logic Mode (&apos;and&apos; /
                                            &apos;or&apos;)
                                        </Label>
                                        <Input
                                            id="risk-logic"
                                            value={
                                                activitySettings.risk_logic_mode
                                            }
                                            onChange={(e) =>
                                                setActivitySettings((prev) => ({
                                                    ...prev,
                                                    risk_logic_mode:
                                                        e.target.value === 'or'
                                                            ? 'or'
                                                            : 'and',
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="top-bottom-limit">
                                            Top / Bottom List Size
                                        </Label>
                                        <Input
                                            id="top-bottom-limit"
                                            type="number"
                                            min="3"
                                            max="20"
                                            value={
                                                activitySettings.top_bottom_limit
                                            }
                                            onChange={(e) =>
                                                setActivitySettings((prev) => ({
                                                    ...prev,
                                                    top_bottom_limit:
                                                        Number(
                                                            e.target.value,
                                                        ) || 5,
                                                }))
                                            }
                                        />
                                    </div>
                                    <div className="flex items-end pb-2">
                                        <label className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                checked={
                                                    activitySettings.include_homework_in_assignment_mapping
                                                }
                                                onCheckedChange={(checked) =>
                                                    setActivitySettings(
                                                        (prev) => ({
                                                            ...prev,
                                                            include_homework_in_assignment_mapping:
                                                                Boolean(
                                                                    checked,
                                                                ),
                                                        }),
                                                    )
                                                }
                                            />
                                            <span>
                                                Include Homework when mapping to
                                                2026 Assignment
                                            </span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <Button type="submit" disabled={processing}>
                                Save Institute Settings
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

InstituteSettings.layout = {
    breadcrumbs: [{ title: 'Institute Settings', href: editInstitute() }],
};
