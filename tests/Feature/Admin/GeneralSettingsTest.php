<?php

namespace Tests\Feature\Admin;

use App\Models\AppSetting;
use App\Models\RecruitingProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_can_update_school_year_start(): void
    {
        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->patch(route('admin.settings.general.update'), [
                'school_year_starts_on' => '09-01',
            ])
            ->assertRedirect();

        $this->assertSame('09-01', AppSetting::schoolYearStartsOn());
    }

    public function test_recruiting_profile_grade_uses_school_year_start_setting(): void
    {
        AppSetting::set(AppSetting::SCHOOL_YEAR_STARTS_ON, '09-01');
        $profile = new RecruitingProfile(['hs_grad_year' => 2027]);

        $this->assertSame('11th', $profile->displayGrade(Carbon::parse('2026-08-31')));
        $this->assertSame('12th', $profile->displayGrade(Carbon::parse('2026-09-01')));
    }

    private function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        return $admin;
    }
}
