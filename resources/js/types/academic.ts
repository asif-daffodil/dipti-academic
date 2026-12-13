export type EnumOption = {
    value: string;
    label: string;
};

export type TrackRecord = {
    id: number;
    program_id: number;
    code: string;
    name: string;
    is_active: boolean;
};

export type ProgramRecord = {
    id: number;
    code: string;
    name: string;
    credential_type: string;
    duration_months: number | null;
    has_tracks: boolean;
    is_active: boolean;
    tracks?: TrackRecord[];
    program_subjects_count?: number;
};

export type SubjectRecord = {
    id: number;
    code: string;
    name: string;
    short_name: string | null;
    is_project: boolean;
    default_credit_hours: string | number | null;
    is_active: boolean;
};

export type BatchRecord = {
    id: number;
    batch_number: number;
    label: string;
    intake_year: number | null;
    intake_month: number | null;
    started_on: string | null;
    status: string;
    enrollments_count?: number;
    offerings_count?: number;
};

export type SemesterRecord = {
    id: number;
    code: string;
    name: string;
    sequence_order: number;
    is_active: boolean;
    offerings_count?: number;
};

export type PaginatedData<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
};
