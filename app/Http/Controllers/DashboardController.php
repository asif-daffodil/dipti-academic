<?php

namespace App\Http\Controllers;

use App\Domain\Offerings\ClassListBuilder;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\OfferingStatus;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\Offering;
use App\Models\Program;
use App\Models\PublishedResultSnapshot;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const int CLASSES_SHOWN = 12;

    public function __invoke(Request $request, ClassListBuilder $classList): Response
    {
        /** @var User $user */
        $user = $request->user();
        $isTeacher = $user->role === UserRole::Teacher;
        $runningClasses = Offering::query()->main()->visibleTo($user)->where('status', OfferingStatus::Active->value);

        return Inertia::render('dashboard', [
            'classes' => $classList->build((clone $runningClasses)
                ->orderByDesc('batch_id')
                ->orderBy('id')
                ->limit($isTeacher ? 100 : self::CLASSES_SHOWN)),
            'classesCount' => $runningClasses->count(),
            'totals' => $isTeacher ? null : [
                'students' => Student::query()->count(),
                'teachers' => User::query()->where('role', UserRole::Teacher->value)->where('is_active', true)->count(),
                'batches' => Batch::query()->count(),
            ],
            'setupSteps' => $user->can('create', Offering::class) ? $this->setupSteps() : [],
            'sheetsToAccept' => $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator)
                ? $this->sheetsToAccept()
                : [],
        ]);
    }

    /**
     * The order in which the office sets up a new batch, with how much of each already exists.
     *
     * @return list<array{title: string, count: int, href: string}>
     */
    private function setupSteps(): array
    {
        return [
            ['title' => 'Batches', 'count' => Batch::query()->count(), 'href' => route('batches.index', absolute: false)],
            ['title' => 'Subjects', 'count' => Subject::query()->count(), 'href' => route('subjects.index', absolute: false)],
            ['title' => 'Courses and their subjects', 'count' => Program::query()->count(), 'href' => route('programs.index', absolute: false)],
            ['title' => 'Students', 'count' => Student::query()->count(), 'href' => route('students.index', absolute: false)],
            [
                'title' => 'Teachers',
                'count' => User::query()->where('role', UserRole::Teacher->value)->where('is_active', true)->count(),
                'href' => route('teachers.index', absolute: false),
            ],
            [
                'title' => 'Assign teachers to subjects',
                'count' => Offering::query()->main()->whereNotNull('teacher_id')->count(),
                'href' => route('class-plan.index', absolute: false),
            ],
            [
                'title' => 'Publish course results',
                'count' => PublishedResultSnapshot::query()->where('is_current', true)->count(),
                'href' => route('results.index', absolute: false),
            ],
        ];
    }

    /**
     * @return list<array{offering_id: int, title: string, exam: string, batch_label: string, teacher_name: string, submitted_at: ?string}>
     */
    private function sheetsToAccept(): array
    {
        return array_values(Offering::query()
            ->with(['subject', 'batch', 'teacher'])
            ->whereIn('marks_workflow_status', [MarksWorkflowStatus::Submitted->value, MarksWorkflowStatus::Verified->value])
            ->orderBy('marks_submitted_at')
            ->limit(50)
            ->get()
            ->map(static fn (Offering $sheet): array => [
                'offering_id' => $sheet->id,
                'title' => $sheet->subject->name,
                'exam' => $sheet->assessment_type === OfferingAssessmentType::MidTerm ? 'Mid' : 'Final',
                'batch_label' => $sheet->batch->label,
                'teacher_name' => $sheet->teacher->name ?? 'No teacher yet',
                'submitted_at' => $sheet->marks_submitted_at?->timezone(config('app.institute_timezone'))->format('d M Y'),
            ])->all());
    }
}
