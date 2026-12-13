export type UserRole =
    | 'super_admin'
    | 'academic_section'
    | 'course_coordinator'
    | 'teacher'
    | 'follow_up_team'
    | 'accounts';

export type User = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    role_label: string;
    phone?: string | null;
    is_active?: boolean;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type AuthPermissions = {
    manageCatalog: boolean;
    editCatalog: boolean;
    viewStudents: boolean;
    createStudents: boolean;
    importRoster: boolean;
    manageOfferings: boolean;
    transferEnrollments: boolean;
    viewResults: boolean;
    generateResults: boolean;
    publishResults: boolean;
    viewTranscripts: boolean;
    issueTranscripts: boolean;
    viewCertificates: boolean;
    issueCertificates: boolean;
    viewAuditLogs: boolean;
    manageSettings: boolean;
    viewTeachers: boolean;
    viewCatalog: boolean;
    viewReports: boolean;
    viewActivities: boolean;
    viewFollowUps: boolean;
    manageFollowUps: boolean;
    importAttendance: boolean;
    unlockMarks: boolean;
    isTeacher: boolean;
    isReadOnly: boolean;
};

export type InAppNotificationItem = {
    id: string;
    data: {
        case_id?: number;
        event?: string;
        student_code?: string;
        student_name?: string;
        offering_label?: string | null;
        absent_count?: number;
        message?: string;
        url?: string;
    };
    created_at: string | null;
};

export type Auth = {
    user: User;
    can: AuthPermissions | null;
    notifications?: InAppNotificationItem[];
    unreadNotificationsCount?: number;
};
