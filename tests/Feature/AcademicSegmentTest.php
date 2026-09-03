<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicSegmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_academic_segment_lists_people_with_academic_profiles(): void
    {
        $student = $this->academicPerson('Annie', 'Student', ['student_status' => 'current_student']);
        $prospect = Person::create(['first_name' => 'Paul', 'last_name' => 'Prospect']);
        $prospect->recruitingProfile()->create(['engagement_stage' => 'aware']);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.academic.index'))
            ->assertOk()
            ->assertSee('Students')
            ->assertSee($student->full_name)
            ->assertDontSee($prospect->full_name);
    }

    public function test_academic_church_column_includes_the_senior_pastor(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $pastor = Person::create([
            'first_name' => 'Samuel',
            'last_name' => 'Shepherd',
            'home_church_id' => $church->id,
        ]);
        $church->update(['senior_pastor_id' => $pastor->id]);
        $student = $this->academicPerson('Annie', 'Student');
        $student->update(['home_church_id' => $church->id]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.academic.index', ['columns' => ['name', 'home_church']]))
            ->assertOk()
            ->assertSee('class="text-slate-300">·</span>', false)
            ->assertSee('class="text-xs text-slate-500 hover:text-sky-700">'.$pastor->full_name.'</a>', false);
    }

    public function test_academic_segment_filters_by_student_statuses(): void
    {
        $currentStudent = $this->academicPerson('Clara', 'Current', ['student_status' => 'current_student']);
        $alumni = $this->academicPerson('Alan', 'Alumni', ['student_status' => 'alumni']);
        $formerStudent = $this->academicPerson('Frank', 'Former', ['student_status' => 'former_student']);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.academic.index', ['student_statuses' => ['current_student', 'alumni']]))
            ->assertOk()
            ->assertSee($currentStudent->full_name)
            ->assertSee($alumni->full_name)
            ->assertDontSee($formerStudent->full_name);
    }

    public function test_academic_segment_filters_by_completion_status(): void
    {
        $graduate = $this->academicPerson('Gina', 'Graduate', ['student_status' => 'alumni', 'completion_status' => 'graduated']);
        $withdrawn = $this->academicPerson('Wendy', 'Withdrawn', ['student_status' => 'former_student', 'completion_status' => 'withdrew']);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.academic.index', ['completion_status' => 'graduated']))
            ->assertOk()
            ->assertSee($graduate->full_name)
            ->assertDontSee($withdrawn->full_name);
    }

    public function test_academic_segment_filters_missing_completion_status(): void
    {
        $missingCompletion = $this->academicPerson('Mara', 'Missing', ['student_status' => 'current_student', 'completion_status' => null]);
        $complete = $this->academicPerson('Cole', 'Complete', ['student_status' => 'alumni', 'completion_status' => 'graduated']);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.academic.index', ['missing_completion' => 'yes']))
            ->assertOk()
            ->assertSee($missingCompletion->full_name)
            ->assertDontSee($complete->full_name);
    }

    public function test_academic_filter_drawer_renders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('segments.academic.filters'))
            ->assertOk()
            ->assertSee('Student list')
            ->assertSee('Student Status');
    }

    private function academicPerson(string $firstName, string $lastName, array $profile = []): Person
    {
        $person = Person::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        $person->academicProfile()->create(array_merge([
            'student_status' => 'current_student',
            'pbc_grad_year' => 2028,
            'major_studied' => 'Pastoral Theology',
            'completion_status' => null,
        ], $profile));

        return $person;
    }
}
