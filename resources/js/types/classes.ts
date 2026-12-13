export type ClassHeaderData = {
    id: number;
    title: string;
    batch_id: number;
    batch_label: string;
    courses: Array<{ id: number; code: string }>;
    semester_name: string;
    teacher_name: string;
    shift_label: string;
    schedule: string | null;
    mid: { id: number | null; status: string; label: string } | null;
    final: { id: number; status: string; label: string };
};

export type ClassFormValues = {
    batch_id: number | null;
    subject_id: number | null;
    semester_id: number | null;
    teacher_id: number | null;
    schedule: string | null;
    shift: string;
    status: string;
    program_ids: number[];
};

export type ClassListItem = ClassHeaderData & {
    days_held: number;
    attendance_taken_today: boolean;
    form: ClassFormValues;
};
