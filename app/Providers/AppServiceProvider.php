<?php

namespace App\Providers;

use App\Models\Curriculum;
use App\Models\DeanEmployee;
use App\Models\Department;
use App\Models\Discipline;
use App\Models\Faculty;
use App\Models\Grade;
use App\Models\Group;
use App\Models\Module;
use App\Models\RatingPeriod;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\WeightCoefficient;
use App\Models\WorkType;
use App\Observers\AuditObserver;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (
            [
                Student::class,
                Teacher::class,
                DeanEmployee::class,
                Faculty::class,
                Department::class,
                Group::class,
                Discipline::class,
                WorkType::class,
                Curriculum::class,
                Module::class,
                TeacherAssignment::class,
                Grade::class,
                RatingPeriod::class,
                WeightCoefficient::class,
            ] as $model
        ) {
            $model::observe(AuditObserver::class);
        }
    }
}
