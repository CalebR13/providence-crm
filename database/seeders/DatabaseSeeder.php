<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Church;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $timestamp = now();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = collect([
            'access admin',
            'manage users',
            'import data',
            'view data quality',
        ])->mapWithKeys(fn (string $permission) => [
            $permission => Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']),
        ]);

        $systemAdminRole = Role::firstOrCreate(['name' => 'system_admin', 'guard_name' => 'web']);
        $systemAdminRole->syncPermissions($permissions->values());
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'recruiting', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'recruiter', 'guard_name' => 'web']);

        collect(SegmentScope::options())->each(fn (string $label, string $key) => SegmentScope::firstOrCreate([
            'key' => $key,
        ], [
            'label' => $label,
        ]));

        $admin = User::factory()->create([
            'name' => 'Providence Admin',
            'first_name' => 'Providence',
            'last_name' => 'Admin',
            'email' => 'admin@example.com',
        ]);

        $admin->assignRole($systemAdminRole);

        $churches = collect([
            [
                'name' => 'Grace Fellowship Church',
                'pastor' => 'Rev. Mark Ellison',
                'address_city' => 'Nashville',
                'address_state' => 'TN',
                'phone' => '(615) 555-0141',
                'email' => 'office@gracefellowship.org',
                'website' => 'https://gracefellowship.org',
                'has_christian_school' => false,
            ],
            [
                'name' => 'Providence Baptist Church',
                'pastor' => 'Dr. James Carter',
                'address_city' => 'Birmingham',
                'address_state' => 'AL',
                'phone' => '(205) 555-0127',
                'email' => 'connections@providencebaptist.org',
                'website' => 'https://providencebaptist.org',
                'has_christian_school' => true,
            ],
            [
                'name' => 'Redeemer Community Church',
                'pastor' => 'Pastor Alicia Monroe',
                'address_city' => 'Chattanooga',
                'address_state' => 'TN',
                'phone' => '(423) 555-0193',
                'email' => 'hello@redeemercommunity.church',
                'website' => 'https://redeemercommunity.church',
                'has_christian_school' => false,
            ],
            [
                'name' => 'Anchor Baptist Church',
                'pastor' => 'Pastor Daniel Harper',
                'address_city' => 'Knoxville',
                'address_state' => 'TN',
                'phone' => '(865) 555-0138',
                'email' => 'office@anchorbaptist.org',
                'website' => 'https://anchorbaptist.org',
                'has_christian_school' => true,
            ],
            [
                'name' => 'Heritage Baptist Church',
                'pastor' => 'Dr. Samuel Reeves',
                'address_city' => 'Macon',
                'address_state' => 'GA',
                'phone' => '(478) 555-0116',
                'email' => 'hello@heritagebaptist.org',
                'website' => 'https://heritagebaptist.org',
                'has_christian_school' => false,
            ],
            [
                'name' => 'First Baptist Church',
                'pastor' => 'Pastor Andrew Collins',
                'address_city' => 'Birmingham',
                'address_state' => 'AL',
                'phone' => '(205) 555-0188',
                'email' => 'office@firstbirmingham.org',
                'website' => 'https://firstbirmingham.org',
                'has_christian_school' => true,
            ],
            [
                'name' => 'First Baptist Church',
                'pastor' => 'Pastor Caleb Morton',
                'address_city' => 'Chattanooga',
                'address_state' => 'TN',
                'phone' => '(423) 555-0177',
                'email' => 'hello@firstchattanooga.org',
                'website' => 'https://firstchattanooga.org',
                'has_christian_school' => false,
            ],
            [
                'name' => 'Calvary Baptist Church',
                'pastor' => 'Pastor Luke Harrison',
                'address_city' => 'Knoxville',
                'address_state' => 'TN',
                'phone' => '(865) 555-0125',
                'email' => 'info@calvaryknoxville.org',
                'website' => 'https://calvaryknoxville.org',
                'has_christian_school' => false,
            ],
            [
                'name' => 'Calvary Baptist Church',
                'pastor' => 'Pastor Nathan Ellis',
                'address_city' => 'Murfreesboro',
                'address_state' => 'TN',
                'phone' => '(615) 555-0190',
                'email' => 'office@calvarymurfreesboro.org',
                'website' => 'https://calvarymurfreesboro.org',
                'has_christian_school' => false,
            ],
        ])->mapWithKeys(fn (array $church) => [
            ($church['name'].'|'.$church['address_city']) => Church::create($church),
        ]);

        $profilePayloads = [];
        $profileKeys = [
            'recruited_church_id',
            'hs_grad_year',
            'pbc_grad_year',
            'major_studied',
            'profile_selection',
            'completion_status',
            'origin',
            'majors_of_interest',
            'ministry_role',
            'interest_level',
        ];

        $peoplePayload = collect([
            [
                'first_name' => 'Hannah',
                'last_name' => 'Brooks',
                'email' => 'hannah.brooks@example.com',
                'phone' => '(615) 555-0102',
                'church_id' => $churches['Grace Fellowship Church|Nashville']->id,
                'address_street' => '412 Oak View Drive',
                'address_city' => 'Franklin',
                'address_state' => 'TN',
                'address_zip' => '37064',
                'has_providence_profile' => true,
                'hs_grad_year' => 2028,
                'profile_selection' => 'recruiting',
                'origin' => 'youth_conference',
                'mailing_list' => true,
                'majors_of_interest' => ['Church Music Education'],
                'last_contacted_at' => now()->subDays(12),
                'last_engagement_at' => now()->subDays(12),
                'notes' => 'Sophomore contact from Youth Conference. Receives broadcast communication but not yet in direct recruiting.',
                'interest_level' => 'Aware',
            ],
            [
                'first_name' => 'Caleb',
                'last_name' => 'Turner',
                'email' => 'caleb.turner@example.com',
                'phone' => '(205) 555-0175',
                'church_id' => $churches['Providence Baptist Church|Birmingham']->id,
                'address_street' => '198 Cedar Park Lane',
                'address_city' => 'Hoover',
                'address_state' => 'AL',
                'address_zip' => '35244',
                'has_providence_profile' => true,
                'hs_grad_year' => 2026,
                'profile_selection' => 'recruiting',
                'origin' => 'referral',
                'mailing_list' => true,
                'majors_of_interest' => ['Pastoral Theology', 'Missions'],
                'last_contacted_at' => now()->subDays(2),
                'last_engagement_at' => now()->subDays(2),
                'notes' => 'Senior in active follow-up. Application nearly complete. Parent follow-up requested.',
                'interest_level' => 'Committed',
            ],
            [
                'first_name' => 'Mia',
                'last_name' => 'Sanders',
                'email' => 'mia.sanders@example.com',
                'phone' => '(423) 555-0140',
                'church_id' => $churches['Redeemer Community Church|Chattanooga']->id,
                'home_church_id' => $churches['Redeemer Community Church|Chattanooga']->id,
                'address_street' => '55 Walnut Ridge',
                'address_city' => 'Chattanooga',
                'address_state' => 'TN',
                'address_zip' => '37421',
                'has_providence_profile' => true,
                'hs_grad_year' => 2026,
                'profile_selection' => 'recruiting',
                'origin' => 'website',
                'mailing_list' => true,
                'majors_of_interest' => ['Elementary Education'],
                'last_contacted_at' => now()->subDay(),
                'last_engagement_at' => now()->subDay(),
                'notes' => 'Accepted for fall after attending Discover Providence. Scheduling scholarship conversation.',
                'interest_level' => 'Committed',
            ],
            [
                'first_name' => 'Ethan',
                'last_name' => 'Cole',
                'email' => 'ethan.cole@example.com',
                'phone' => '(615) 555-0158',
                'church_id' => $churches['Grace Fellowship Church|Nashville']->id,
                'has_providence_profile' => true,
                'hs_grad_year' => 2026,
                'profile_selection' => 'recruiting',
                'origin' => 'mens_tour',
                'mailing_list' => true,
                'majors_of_interest' => ['Evangelism'],
                'notes' => 'Enrollment deposit received. Former camp attendee who stayed engaged through junior and senior year.',
                'interest_level' => 'Committed',
            ],
            [
                'first_name' => 'Lauren',
                'last_name' => 'Price',
                'email' => 'lauren.price@example.com',
                'phone' => '(205) 555-0118',
                'church_id' => $churches['Providence Baptist Church|Birmingham']->id,
                'has_providence_profile' => true,
                'hs_grad_year' => 2026,
                'profile_selection' => 'recruiting',
                'origin' => 'ladies_tour',
                'mailing_list' => true,
                'notes' => 'Declined after choosing a local option closer to home.',
                'interest_level' => 'Not Interested',
            ],
            [
                'first_name' => 'Josiah',
                'last_name' => 'Miller',
                'email' => 'josiah.miller@example.com',
                'phone' => '(865) 555-0171',
                'church_id' => $churches['Anchor Baptist Church|Knoxville']->id,
                'address_street' => '820 Mill Creek Road',
                'address_city' => 'Knoxville',
                'address_state' => 'TN',
                'address_zip' => '37923',
                'has_providence_profile' => true,
                'hs_grad_year' => 2027,
                'profile_selection' => 'recruiting',
                'origin' => 'kyte_river',
                'mailing_list' => true,
                'majors_of_interest' => ['Pastoral Assistant'],
                'last_contacted_at' => now()->subDays(6),
                'last_engagement_at' => now()->subDays(6),
                'notes' => 'Junior-year prospect newly entering direct recruiting after several years of camp engagement.',
                'interest_level' => 'Engaged',
            ],
            [
                'first_name' => 'Emma',
                'last_name' => 'Hayes',
                'email' => 'emma.hayes@example.com',
                'phone' => '(478) 555-0148',
                'church_id' => $churches['Heritage Baptist Church|Macon']->id,
                'address_street' => '902 Magnolia Way',
                'address_city' => 'Warner Robins',
                'address_state' => 'GA',
                'address_zip' => '31088',
                'has_providence_profile' => true,
                'hs_grad_year' => 2027,
                'profile_selection' => 'recruiting',
                'origin' => 'email_inquiry',
                'mailing_list' => true,
                'majors_of_interest' => ['Graphic Design'],
                'last_contacted_at' => now()->subDays(3),
                'last_engagement_at' => now()->subDays(3),
                'notes' => 'Responded well to direct email and text follow-up. Started but has not submitted application.',
                'interest_level' => 'Committed',
            ],
            [
                'first_name' => 'Olivia',
                'last_name' => 'Grant',
                'email' => 'olivia.grant@example.com',
                'phone' => '(423) 555-0161',
                'church_id' => $churches['Redeemer Community Church|Chattanooga']->id,
                'has_providence_profile' => true,
                'hs_grad_year' => 2029,
                'profile_selection' => 'recruiting',
                'origin' => 'other_nw_events',
                'mailing_list' => true,
                'majors_of_interest' => ['Secretarial'],
                'notes' => 'Freshman contact in long-term nurture from regional youth event.',
                'interest_level' => 'Aware',
            ],
            [
                'first_name' => 'Noah',
                'last_name' => 'Bennett',
                'email' => 'noah.bennett@example.com',
                'phone' => '(423) 555-0131',
                'church_id' => $churches['Redeemer Community Church|Chattanooga']->id,
                'home_church_id' => $churches['Providence Baptist Church|Birmingham']->id,
                'has_providence_profile' => true,
                'pbc_grad_year' => 2027,
                'major_studied' => 'Evangelism',
                'profile_selection' => 'current_student',
                'notes' => 'Serves on student welcome team and helps host campus visits.',
            ],
            [
                'first_name' => 'Abigail',
                'last_name' => 'Foster',
                'email' => 'abigail.foster@example.com',
                'phone' => '(615) 555-0182',
                'church_id' => $churches['Grace Fellowship Church|Nashville']->id,
                'home_church_id' => $churches['Anchor Baptist Church|Knoxville']->id,
                'has_providence_profile' => true,
                'ministry_role' => 'teacher',
                'pbc_grad_year' => 2022,
                'major_studied' => 'Elementary Education',
                'profile_selection' => 'alumni',
                'completion_status' => 'graduated',
                'notes' => 'Available for testimony videos, church events, and student follow-up calls.',
            ],
            [
                'first_name' => 'Rachel',
                'last_name' => 'Kim',
                'email' => 'rachel.kim@example.com',
                'phone' => '(865) 555-0195',
                'church_id' => $churches['Anchor Baptist Church|Knoxville']->id,
                'home_church_id' => $churches['Heritage Baptist Church|Macon']->id,
                'has_providence_profile' => true,
                'pbc_grad_year' => 2024,
                'major_studied' => 'Graphic Design',
                'profile_selection' => 'former_student',
                'completion_status' => 'withdrew',
                'notes' => 'Former student still friendly with the college and useful for church connections.',
            ],
            [
                'first_name' => 'Stephen',
                'last_name' => 'Reed',
                'email' => 'stephen.reed@example.com',
                'phone' => '(205) 555-0164',
                'church_id' => $churches['Providence Baptist Church|Birmingham']->id,
                'home_church_id' => $churches['Providence Baptist Church|Birmingham']->id,
                'ministry_role' => 'youth_director',
                'profile_selection' => 'none',
                'notes' => 'Youth pastor and primary recruiting contact.',
            ],
            [
                'first_name' => 'Megan',
                'last_name' => 'Reed',
                'email' => 'megan.reed@example.com',
                'phone' => '(205) 555-0165',
                'church_id' => $churches['Providence Baptist Church|Birmingham']->id,
                'home_church_id' => $churches['Providence Baptist Church|Birmingham']->id,
                'ministry_role' => 'youth_directors_wife',
                'profile_selection' => 'none',
                'spouse_name_unlisted' => 'Stephen Reed',
                'notes' => 'Assists with hosting ladies events and parent communication touchpoints.',
            ],
            [
                'first_name' => 'Jonathan',
                'last_name' => 'Pierce',
                'email' => 'jonathan.pierce@example.com',
                'phone' => '(478) 555-0122',
                'church_id' => $churches['Heritage Baptist Church|Macon']->id,
                'home_church_id' => $churches['Heritage Baptist Church|Macon']->id,
                'ministry_role' => 'director',
                'profile_selection' => 'none',
                'notes' => 'Key ministry-side contact who prefers phone follow-up and printed mailers.',
            ],
            [
                'first_name' => 'Aaron',
                'last_name' => 'Wells',
                'email' => 'aaron.wells@example.com',
                'phone' => '(205) 555-0144',
                'church_id' => $churches['First Baptist Church|Birmingham']->id,
                'has_providence_profile' => true,
                'hs_grad_year' => 2027,
                'profile_selection' => 'recruiting',
                'origin' => 'referral',
                'majors_of_interest' => ['Missions'],
                'notes' => 'Birmingham First Baptist prospect for duplicate church search testing.',
                'interest_level' => 'Engaged',
            ],
            [
                'first_name' => 'Lydia',
                'last_name' => 'Parker',
                'email' => 'lydia.parker@example.com',
                'phone' => '(423) 555-0184',
                'church_id' => $churches['First Baptist Church|Chattanooga']->id,
                'has_providence_profile' => true,
                'hs_grad_year' => 2028,
                'profile_selection' => 'recruiting',
                'origin' => 'youth_conference',
                'majors_of_interest' => ['Secondary Education'],
                'notes' => 'Chattanooga First Baptist prospect for duplicate church search testing.',
                'interest_level' => 'Aware',
            ],
            [
                'first_name' => 'Micah',
                'last_name' => 'Stone',
                'email' => 'micah.stone@example.com',
                'phone' => '(865) 555-0114',
                'church_id' => $churches['Calvary Baptist Church|Knoxville']->id,
                'ministry_role' => 'pastor',
                'home_church_id' => $churches['Calvary Baptist Church|Knoxville']->id,
                'profile_selection' => 'none',
                'notes' => 'Knoxville Calvary pastor for duplicate church search testing.',
            ],
            [
                'first_name' => 'Naomi',
                'last_name' => 'Stone',
                'email' => 'naomi.stone@example.com',
                'phone' => '(865) 555-0115',
                'church_id' => $churches['Calvary Baptist Church|Knoxville']->id,
                'ministry_role' => 'pastors_wife',
                'home_church_id' => $churches['Calvary Baptist Church|Knoxville']->id,
                'spouse_name_unlisted' => 'Micah Stone',
                'profile_selection' => 'none',
                'notes' => 'Knoxville Calvary pastor wife for duplicate church search testing.',
            ],
            [
                'first_name' => 'Eli',
                'last_name' => 'Barton',
                'email' => 'eli.barton@example.com',
                'phone' => '(615) 555-0107',
                'church_id' => $churches['Calvary Baptist Church|Murfreesboro']->id,
                'ministry_role' => 'youth_director',
                'home_church_id' => $churches['Calvary Baptist Church|Murfreesboro']->id,
                'profile_selection' => 'none',
                'notes' => 'Murfreesboro Calvary youth director for duplicate church search testing.',
            ],
        ])->map(fn (array $person) => array_merge([
            'home_church_id' => null,
            'gender' => null,
            'birthday' => null,
            'address_street' => null,
            'address_city' => null,
            'address_state' => null,
            'address_zip' => null,
            'maiden_name' => null,
            'spouse_name_unlisted' => null,
            'spouse_id' => null,
            'mailing_list' => false,
            'unsubscribe' => null,
            'card_photo_url' => null,
            'submitted_by' => null,
            'nationality' => null,
            'notes' => null,
            'last_contacted_at' => null,
            'last_engagement_at' => null,
            'last_timeline_at' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
            'recruited_church_id' => null,
            'has_providence_profile' => false,
            'ministry_role' => null,
            'hs_grad_year' => null,
            'pbc_grad_year' => null,
            'major_studied' => null,
            'profile_selection' => 'none',
            'completion_status' => null,
            'origin' => null,
            'majors_of_interest' => null,
            'interest_level' => null,
        ], $person))
            ->map(function (array $person) use (&$profilePayloads, $profileKeys) {
                $churchId = $person['church_id'] ?? null;

                if (array_key_exists('church_id', $person)) {
                    unset($person['church_id']);
                }

                if ($churchId && empty($person['home_church_id'])) {
                    $person['home_church_id'] = $churchId;
                }

                $profile = collect($profileKeys)
                    ->mapWithKeys(fn (string $key) => [$key => $person[$key] ?? null])
                    ->all();

                if ($churchId && $profile['profile_selection'] === 'recruiting') {
                    $profile['recruited_church_id'] ??= $churchId;
                }

                $profilePayloads[trim($person['first_name'].' '.$person['last_name'])] = $profile;

                foreach (['unsubscribe'] as $jsonField) {
                    if (is_array($person[$jsonField] ?? null)) {
                        $person[$jsonField] = json_encode($person[$jsonField], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }

                return collect($person)
                    ->except(array_merge($profileKeys, ['has_providence_profile']))
                    ->all();
            })
            ->all();

        Person::insert($peoplePayload);

        $people = Person::all()->keyBy(fn (Person $person) => $person->full_name);

        $people->each(function (Person $person) use ($profilePayloads) {
            $person->syncProfileData($profilePayloads[$person->full_name] ?? []);
        });

        $people = Person::all()->keyBy(fn (Person $person) => $person->full_name);

        $people['Stephen Reed']->update(['spouse_id' => $people['Megan Reed']->id]);
        $people['Megan Reed']->update(['spouse_id' => $people['Stephen Reed']->id]);

        $people->each(fn (Person $person) => $person->syncRoles($person->derivedRoles()));

        collect([
            [
                'title' => 'Discover Providence Spring Weekend',
                'type' => 'campus_visit',
                'category' => 'visit',
                'occurred_at' => now()->addDays(10),
                'church_id' => $churches['Grace Fellowship Church|Nashville']->id,
                'body' => 'Providence Campus. 18 prospective students touring residence halls, chapel, and ministry classes.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'title' => 'Junior and Senior College Night',
                'type' => 'church_presentation',
                'category' => 'visit',
                'occurred_at' => now()->addDays(18),
                'church_id' => $churches['Providence Baptist Church|Birmingham']->id,
                'body' => 'Birmingham, AL. Admissions counselor presenting to 42 students and parents with application packets.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'title' => 'Parent Financial Aid Q&A',
                'type' => 'info_session',
                'category' => 'visit',
                'occurred_at' => now()->addDays(6),
                'church_id' => $churches['Redeemer Community Church|Chattanooga']->id,
                'body' => 'Zoom session for 24 attendees focused on financial aid, parent concerns, and ministry formation.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'title' => 'Regional Youth Leaders Event',
                'type' => 'event',
                'category' => 'visit',
                'occurred_at' => now()->addDays(28),
                'church_id' => null,
                'body' => 'Chattanooga Convention Center. Shared table with alumni ambassador team for 75 attendees.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'title' => 'Summer Camp Follow-Up Day',
                'type' => 'event',
                'category' => 'visit',
                'occurred_at' => now()->subDays(20),
                'church_id' => $churches['Anchor Baptist Church|Knoxville']->id,
                'body' => 'Knoxville, TN. Follow-up touchpoint for 29 camp contacts now entering junior year recruiting.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'title' => 'Prospect Text and Call Blitz',
                'type' => 'other',
                'category' => 'activity',
                'occurred_at' => now()->subDays(4),
                'church_id' => $churches['Heritage Baptist Church|Macon']->id,
                'body' => 'Admissions Office. Targeted outreach to juniors interested in visiting and applying.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ])->each(function (array $activity) {
            $churchId = $activity['church_id'];
            unset($activity['church_id']);

            $activity = Activity::create(array_merge($activity, [
                'source' => 'manual',
                'decays' => false,
            ]));

            if ($churchId) {
                $activity->targets()->create([
                    'target_type' => Church::class,
                    'target_id' => $churchId,
                    'role' => 'church',
                ]);
            }
        });
    }
}
