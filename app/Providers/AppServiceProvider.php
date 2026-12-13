<?php

namespace App\Providers;

use App\Domain\Attendance\Contracts\AttendanceMarksProvider;
use App\Domain\Attendance\SessionAttendanceMarksProvider;
use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Pdf\DompdfPdfRenderer;
use App\Domain\Documents\Pdf\PurePhpPdfRenderer;
use App\Domain\Notifications\Contracts\EmailAlertChannelInterface;
use App\Domain\Notifications\Contracts\SmsChannelInterface;
use App\Domain\Notifications\NullEmailAlertChannel;
use App\Domain\Notifications\NullSmsChannel;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Certificate;
use App\Models\ClassActivity;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\FollowUpCase;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\Program;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Track;
use App\Models\Transcript;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\BatchPolicy;
use App\Policies\CertificatePolicy;
use App\Policies\ClassActivityPolicy;
use App\Policies\ClassSessionPolicy;
use App\Policies\EnrollmentPolicy;
use App\Policies\FollowUpCasePolicy;
use App\Policies\InstituteSettingPolicy;
use App\Policies\OfferingPolicy;
use App\Policies\ProgramPolicy;
use App\Policies\PublishedResultSnapshotPolicy;
use App\Policies\ResultRunPolicy;
use App\Policies\SemesterPolicy;
use App\Policies\StudentPolicy;
use App\Policies\SubjectPolicy;
use App\Policies\TrackPolicy;
use App\Policies\TranscriptPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AttendanceMarksProvider::class, SessionAttendanceMarksProvider::class);
        $this->app->bind(SmsChannelInterface::class, NullSmsChannel::class);
        $this->app->bind(EmailAlertChannelInterface::class, NullEmailAlertChannel::class);

        $this->app->bind(PdfRendererInterface::class, function ($app): PdfRendererInterface {
            $driver = (string) config('academic.pdf.driver', 'auto');

            if ($driver === 'dompdf') {
                return $app->make(DompdfPdfRenderer::class);
            }

            if ($driver === 'auto' && DompdfPdfRenderer::isAvailable()) {
                return $app->make(DompdfPdfRenderer::class);
            }

            return $app->make(PurePhpPdfRenderer::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiters();
        $this->configurePolicies();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function configureRateLimiters(): void
    {
        RateLimiter::for('certificate-verify', function (Request $request): Limit {
            $maxPerMinute = max(1, (int) config('academic.certificates.verify_rate_limit_per_minute', 15));

            return Limit::perMinute($maxPerMinute)->by($request->ip() ?? 'unknown');
        });
    }

    protected function configurePolicies(): void
    {
        Gate::define('view-teachers', static fn (User $user): bool => $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
        ));
        Gate::define('manage-teachers', static fn (User $user): bool => $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
        ));
        Gate::define('export-students', static fn (User $user): bool => $user->role !== UserRole::Teacher);

        Gate::policy(Program::class, ProgramPolicy::class);
        Gate::policy(Track::class, TrackPolicy::class);
        Gate::policy(Subject::class, SubjectPolicy::class);
        Gate::policy(Batch::class, BatchPolicy::class);
        Gate::policy(Semester::class, SemesterPolicy::class);
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(Enrollment::class, EnrollmentPolicy::class);
        Gate::policy(Offering::class, OfferingPolicy::class);
        Gate::policy(ResultRun::class, ResultRunPolicy::class);
        Gate::policy(PublishedResultSnapshot::class, PublishedResultSnapshotPolicy::class);
        Gate::policy(Transcript::class, TranscriptPolicy::class);
        Gate::policy(Certificate::class, CertificatePolicy::class);
        Gate::policy(ClassActivity::class, ClassActivityPolicy::class);
        Gate::policy(ClassSession::class, ClassSessionPolicy::class);
        Gate::policy(FollowUpCase::class, FollowUpCasePolicy::class);
        Gate::policy(InstituteSetting::class, InstituteSettingPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        Gate::before(function (User $user, string $ability): ?bool {
            // Strictly reserve marks unlock for Academic Section even against Super Admin
            if ($ability === 'unlock') {
                return null;
            }

            return $user->role === UserRole::SuperAdmin ? true : null;
        });
    }
}
