<?php

namespace Database\Seeders;

use App\Models\Church;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\RecruitingActivity;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $timestamp = now();

        User::factory()->create([
            'name' => 'Providence Admin',
            'email' => 'admin@example.com',
        ]);

        $churches = collect([
            [
                'name' => 'Grace Fellowship Church',
                'pastor' => 'Rev. Mark Ellison',
                'denomination' => 'Non-Denominational',
                'city' => 'Nashville',
                'state' => 'TN',
                'phone' => '(615) 555-0141',
                'email' => 'office@gracefellowship.org',
                'website' => 'https://gracefellowship.org',
                'notes' => 'Strong interest in student ministry partnerships and campus visit weekends.',
            ],
            [
                'name' => 'Providence Baptist Church',
                'pastor' => 'Dr. James Carter',
                'denomination' => 'Baptist',
                'city' => 'Birmingham',
                'state' => 'AL',
                'phone' => '(205) 555-0127',
                'email' => 'connections@providencebaptist.org',
                'website' => 'https://providencebaptist.org',
                'notes' => 'Hosts annual college night and sends several dual-enrollment inquiries.',
            ],
            [
                'name' => 'Redeemer Community Church',
                'pastor' => 'Pastor Alicia Monroe',
                'denomination' => 'Presbyterian',
                'city' => 'Chattanooga',
                'state' => 'TN',
                'phone' => '(423) 555-0193',
                'email' => 'hello@redeemercommunity.church',
                'website' => 'https://redeemercommunity.church',
                'notes' => 'Interested in alumni speaking opportunities and parent information nights.',
            ],
        ])->mapWithKeys(fn (array $church) => [
            $church['name'] => Church::create($church),
        ]);

        $peoplePayload = collect([
            [
                'first_name' => 'Hannah',
                'last_name' => 'Brooks',
                'email' => 'hannah.brooks@example.com',
                'phone' => '(615) 555-0102',
                'church_id' => $churches['Grace Fellowship Church']->id,
                'hs_grad_year' => 2026,
                'location' => 'Franklin, TN',
                'relationship_status' => 'prospect',
                'notes' => 'Met at spring preview day. Interested in worship leadership.',
                'recruiting_status' => 'awareness',
            ],
            [
                'first_name' => 'Caleb',
                'last_name' => 'Turner',
                'email' => 'caleb.turner@example.com',
                'phone' => '(205) 555-0175',
                'church_id' => $churches['Providence Baptist Church']->id,
                'hs_grad_year' => 2026,
                'location' => 'Hoover, AL',
                'relationship_status' => 'applicant',
                'notes' => 'Application nearly complete. Parent follow-up requested.',
                'recruiting_status' => 'committed',
            ],
            [
                'first_name' => 'Mia',
                'last_name' => 'Sanders',
                'email' => 'mia.sanders@example.com',
                'phone' => '(423) 555-0140',
                'church_id' => $churches['Redeemer Community Church']->id,
                'hs_grad_year' => 2026,
                'location' => 'Chattanooga, TN',
                'relationship_status' => 'applicant',
                'notes' => 'Accepted for fall. Scheduling scholarship conversation.',
                'recruiting_status' => 'accepted',
            ],
            [
                'first_name' => 'Ethan',
                'last_name' => 'Cole',
                'email' => 'ethan.cole@example.com',
                'phone' => '(615) 555-0158',
                'church_id' => $churches['Grace Fellowship Church']->id,
                'hs_grad_year' => 2026,
                'location' => 'Murfreesboro, TN',
                'relationship_status' => 'applicant',
                'notes' => 'Enrollment deposit received.',
                'recruiting_status' => 'enrolled',
                'campus_visit' => true,
            ],
            [
                'first_name' => 'Lauren',
                'last_name' => 'Price',
                'email' => 'lauren.price@example.com',
                'phone' => '(205) 555-0118',
                'church_id' => $churches['Providence Baptist Church']->id,
                'hs_grad_year' => 2026,
                'location' => 'Birmingham, AL',
                'relationship_status' => 'prospect',
                'notes' => 'Declined after choosing a local option.',
                'recruiting_status' => 'not_interested',
            ],
            [
                'first_name' => 'Noah',
                'last_name' => 'Bennett',
                'email' => 'noah.bennett@example.com',
                'phone' => '(423) 555-0131',
                'church_id' => $churches['Redeemer Community Church']->id,
                'pbc_grad_year' => 2027,
                'location' => 'Cleveland, TN',
                'relationship_status' => 'current_student',
                'notes' => 'Serves on student welcome team.',
            ],
            [
                'first_name' => 'Abigail',
                'last_name' => 'Foster',
                'email' => 'abigail.foster@example.com',
                'phone' => '(615) 555-0182',
                'church_id' => $churches['Grace Fellowship Church']->id,
                'pbc_grad_year' => 2022,
                'location' => 'Nashville, TN',
                'relationship_status' => 'alumni',
                'completion_status' => 'graduated',
                'notes' => 'Available for testimony videos and church events.',
            ],
            [
                'first_name' => 'Stephen',
                'last_name' => 'Reed',
                'email' => 'stephen.reed@example.com',
                'phone' => '(205) 555-0164',
                'church_id' => $churches['Providence Baptist Church']->id,
                'relationship_status' => 'never_attended',
                'location' => 'Birmingham, AL',
                'notes' => 'Youth pastor and primary recruiting contact.',
            ],
        ])->map(fn (array $person) => array_merge([
            'title' => null,
            'gender' => null,
            'birthday' => null,
            'personal_address' => null,
            'maiden_name' => null,
            'spouse_name' => null,
            'spouse_id' => null,
            'hs_grad_year' => null,
            'pbc_grad_year' => null,
            'location' => null,
            'completion_status' => null,
            'origin' => null,
            'lead_type' => null,
            'mailing_list' => false,
            'interested_in_visiting' => false,
            'interested_in_applying' => false,
            'unsubscribe' => null,
            'supporter' => null,
            'bio' => null,
            'potential_camps' => null,
            'majors_of_interest' => null,
            'card_photo_url' => null,
            'lead_source' => null,
            'submitted_by' => null,
            'pipedrive_id' => null,
            'nationality' => null,
            'notes' => null,
            'recruiting_status' => null,
            'campus_visit' => false,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $person))->all();

        Person::insert($peoplePayload);

        $people = Person::all()->keyBy(fn (Person $person) => $person->full_name);

        PersonRole::insert([
            ['person_id' => $people['Hannah Brooks']->id, 'role' => 'Prospect', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['person_id' => $people['Caleb Turner']->id, 'role' => 'Prospect', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['person_id' => $people['Mia Sanders']->id, 'role' => 'Prospect', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['person_id' => $people['Ethan Cole']->id, 'role' => 'Prospect', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['person_id' => $people['Lauren Price']->id, 'role' => 'Prospect', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['person_id' => $people['Noah Bennett']->id, 'role' => 'Student', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['person_id' => $people['Abigail Foster']->id, 'role' => 'Alumni', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['person_id' => $people['Stephen Reed']->id, 'role' => 'Associate Pastor', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['person_id' => $people['Stephen Reed']->id, 'role' => 'Key Contact', 'created_at' => $timestamp, 'updated_at' => $timestamp],
        ]);

        RecruitingActivity::insert([
            [
                'name' => 'Spring Preview Campus Visit',
                'type' => 'Campus Visit',
                'date' => now()->addDays(10)->toDateString(),
                'church_id' => $churches['Grace Fellowship Church']->id,
                'location' => 'Providence Campus',
                'attendee_count' => 18,
                'notes' => 'Prospective students touring residence halls and chapel.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'name' => 'College Night Presentation',
                'type' => 'Church Presentation',
                'date' => now()->addDays(18)->toDateString(),
                'church_id' => $churches['Providence Baptist Church']->id,
                'location' => 'Birmingham, AL',
                'attendee_count' => 42,
                'notes' => 'Admissions counselor presenting to students and parents.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'name' => 'Virtual Info Session',
                'type' => 'Info Session',
                'date' => now()->addDays(6)->toDateString(),
                'church_id' => $churches['Redeemer Community Church']->id,
                'location' => 'Zoom',
                'attendee_count' => 24,
                'notes' => 'Focused on financial aid and ministry formation.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'name' => 'Regional Youth Leaders Event',
                'type' => 'Event',
                'date' => now()->addDays(28)->toDateString(),
                'church_id' => null,
                'location' => 'Chattanooga Convention Center',
                'attendee_count' => 75,
                'notes' => 'Shared table with alumni ambassador team.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ]);
    }
}
