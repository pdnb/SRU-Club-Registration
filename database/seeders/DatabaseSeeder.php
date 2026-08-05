<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubMedia;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedDemoData();
    }

    private function seedRolesAndPermissions(): void
    {
        $permissions = [
            'clubs.view' => 'List and view club details',
            'registrations.create' => 'Register for a club',
            'registrations.view_own' => 'View own registration',
            'registrations.cancel_own' => 'Cancel own registration',
            'registrations.cancel' => 'Cancel registration on behalf of student',
            'registrations.receipt' => 'Download own receipt',
            'waitlist.join' => 'Join waitlist',
            'waitlist.leave_own' => 'Leave own waitlist entry',
            'queue.ticket' => 'Create / view virtual queue ticket',
            'rounds.waiting_room' => 'View waiting room countdown',
            'clubs.view_members' => 'View member list for assigned clubs',
            'clubs.update_own' => 'Update profile fields for assigned clubs',
            'clubs.print_qr' => 'Open print sheet for clubs',
            'clubs.manage_invite_codes' => 'Manage and print club invite codes',
            'waitlist.view_own_club' => 'View waitlist for assigned clubs',
            'reports.export_own_club' => 'Export members for assigned clubs',
            'clubs.manage' => 'CRUD clubs in any round',
            'clubs.import_members' => 'Import prior members',
            'quotas.manage' => 'Set capacity / open-close registration',
            'waitlist.manage' => 'Reorder / remove waitlist entries',
            'rounds.manage' => 'Manage registration rounds',
            'academic_years.manage' => 'Manage academic years',
            'reports.view' => 'View all reports',
            'reports.export' => 'Export Excel/PDF',
            'metrics.view' => 'Staff dashboard metrics',
            'students.view' => 'View student eligibility',
            'audit.view' => 'View audit logs',
            'users.manage' => 'Create/update users, assign roles',
            'roles.manage' => 'Manage roles and permissions',
            'system.manage' => 'System settings / force round transitions',
        ];

        foreach ($permissions as $name => $label) {
            Permission::query()->firstOrCreate(['name' => $name], ['label' => $label]);
        }

        $all = Permission::query()->pluck('id', 'name');

        $studentPerms = [
            'clubs.view',
            'registrations.create',
            'registrations.view_own',
            'registrations.cancel_own',
            'registrations.receipt',
            'waitlist.join',
            'waitlist.leave_own',
            'queue.ticket',
            'rounds.waiting_room',
        ];

        $officerPerms = [
            'clubs.view',
            'registrations.view_own',
            'rounds.waiting_room',
            'clubs.view_members',
            'clubs.update_own',
            'clubs.print_qr',
            'clubs.manage_invite_codes',
            'waitlist.view_own_club',
            'reports.export_own_club',
        ];

        $staffPerms = array_merge($officerPerms, [
            'clubs.manage',
            'clubs.import_members',
            'quotas.manage',
            'waitlist.manage',
            'rounds.manage',
            'academic_years.manage',
            'reports.view',
            'reports.export',
            'metrics.view',
            'students.view',
            'audit.view',
            'registrations.cancel',
        ]);

        $student = Role::query()->firstOrCreate(['name' => 'student'], ['label' => 'Student']);
        $officer = Role::query()->firstOrCreate(['name' => 'club_officer'], ['label' => 'Club Officer']);
        $staff = Role::query()->firstOrCreate(['name' => 'staff'], ['label' => 'Staff']);
        $admin = Role::query()->firstOrCreate(['name' => 'admin'], ['label' => 'Administrator']);

        $student->permissions()->sync($all->only($studentPerms)->values());
        $officer->permissions()->sync($all->only($officerPerms)->values());
        $staff->permissions()->sync($all->only($staffPerms)->values());
        $admin->permissions()->sync($all->values());
    }

    private function seedDemoData(): void
    {
        $year = AcademicYear::query()->firstOrCreate(
            ['code' => '2569'],
            ['name' => 'ปีการศึกษา 2569', 'is_active' => true]
        );

        $round = RegistrationRound::query()->firstOrCreate(
            ['academic_year_id' => $year->id, 'name' => 'ปีการศึกษา 2569'],
            [
                'status' => 'open',
                'waiting_room_opens_at' => now()->subHour(),
                'opens_at' => now()->subMinutes(30),
                'closes_at' => now()->addDays(7),
                'allow_cancel' => true,
                'virtual_queue_enabled' => false,
            ]
        );

        // Source: รายชื่อชมรม ประจำปีการศึกษา 2569 (แก้ไข)
        // capacity defaults for local seeding (not in the PDF).
        $clubs = [
            ['slug' => 'social-engineer-trainers', 'name' => 'ชมรมเทรนเนอร์วิศวกรสังคม', 'capacity' => 570],
            ['slug' => 'edutainment-club', 'name' => 'ชมรม Edutainment Club', 'capacity' => 570],
            ['slug' => 'volunteer-lawyers', 'name' => 'ชมรมนักกฎหมายอาสาพัฒนาท้องถิ่น', 'capacity' => 570],
            ['slug' => 'sru-steam', 'name' => 'ชมรมสตีม มหาวิทยาลัยราชภัฏสุราษฎร์ธานี (SRU STEAM)', 'capacity' => 570],
            ['slug' => 'rotc', 'name' => 'ชมรมนักศึกษาวิชาทหาร', 'capacity' => 570],
            ['slug' => 'volunteer-spirit', 'name' => 'ชมรมจิตอาสา มหาวิทยาลัยราชภัฏสุราษฎร์ธานี', 'capacity' => 570],
            ['slug' => 'creative-community', 'name' => 'ชมรมคนสร้างสรรค์ สานฝันชุมชน', 'capacity' => 570],
            ['slug' => 'rescue-volunteer', 'name' => 'ชมรมอาสากู้ชีพ-กู้ภัย มรส.', 'capacity' => 570],
            ['slug' => 'volunteer-development', 'name' => 'ชมรมรวมพลคนอาสาพัฒนา', 'capacity' => 570],
            ['slug' => 'power-volunteers', 'name' => 'ชมรมยกกำลังอาสา', 'capacity' => 570],
            ['slug' => 'ratchaphruek-hearts', 'name' => 'ชมรมรวมใจลูกราชพฤกษ์', 'capacity' => 570],
            ['slug' => 'sports-recreation', 'name' => 'ชมรมกีฬาและนันทนาการ', 'capacity' => 570],
            ['slug' => 'martial-arts', 'name' => 'ชมรมศิลปะการต่อสู้', 'capacity' => 570],
            ['slug' => 'to-be-number-one', 'name' => 'ชมรม TO BE NUMBER ONE', 'capacity' => 570],
            ['slug' => 'peer-support-center', 'name' => 'ชมรมศูนย์เพื่อนใจ', 'capacity' => 570],
            ['slug' => 'e-sports', 'name' => 'ชมรม E-Sports', 'capacity' => 570],
            ['slug' => 'sru-sting-cheer', 'name' => 'ชมรม SRU Sting Cheer', 'capacity' => 570],
            ['slug' => 'pr-sru-creator', 'name' => 'ชมรม PR SRU Creator', 'capacity' => 570],
            ['slug' => 'buddhist-studies', 'name' => 'ชมรมพุทธศาสตร์', 'capacity' => 570],
            ['slug' => 'muslim-relations', 'name' => 'ชมรมมุสลิมสัมพันธ์', 'capacity' => 570],
            ['slug' => 'christian-relations', 'name' => 'ชมรมคริสเตียนสัมพันธ์', 'capacity' => 570],
            ['slug' => 'environment-conservation', 'name' => 'ชมรมอนุรักษ์ทรัพยากรธรรมชาติและสิ่งแวดล้อม', 'capacity' => 570],
            ['slug' => 'sru-young-startup', 'name' => 'ชมรม SRU Young Start up', 'capacity' => 570],
        ];

        $firstClub = null;

        foreach ($clubs as $index => $data) {
            $club = Club::query()->updateOrCreate(
                [
                    'registration_round_id' => $round->id,
                    'slug' => $data['slug'],
                ],
                [
                    'name' => $data['name'],
                    'is_open' => true,
                    'allow_cancel' => true,
                    'allow_waitlist' => true,
                    'sort_order' => $index + 1,
                ]
            );

            ClubQuota::query()->updateOrCreate(
                ['club_id' => $club->id],
                [
                    'capacity' => $data['capacity'],
                    'registered_count' => 0,
                    'version' => 0,
                    'updated_at' => now(),
                ]
            );

            // ClubMedia::query()->firstOrCreate(
            //     ['club_id' => $club->id, 'sort_order' => 0],
            //     [
            //         'type' => 'image',
            //         'url' => 'https://picsum.photos/200/300?random='.urlencode((string) ($index + 1)),
            //         'title' => 'โลโก้'.$data['name'],
            //     ]
            // );

            if ($index === 0) {
                $firstClub = $club;
            }
        }

        $studentRole = Role::query()->where('name', 'student')->firstOrFail();
        $officerRole = Role::query()->where('name', 'club_officer')->firstOrFail();
        $staffRole = Role::query()->where('name', 'staff')->firstOrFail();
        $adminRole = Role::query()->where('name', 'admin')->firstOrFail();

        $student = User::query()->updateOrCreate(
            ['student_code' => '65010001'],
            [
                'name' => 'นักศึกษาตัวอย่าง',
                'email' => 'student@example.ac.th',
                'phone' => '0812345678',
                'password' => null,
                'auth_provider' => 'student_code',
                'is_active' => true,
            ]
        );
        $student->roles()->syncWithoutDetaching([$studentRole->id]);
        StudentProfile::query()->updateOrCreate(
            ['user_id' => $student->id],
            [
                'status' => 'eligible',
                'faculty_code' => 'ENG',
                'major_code' => 'CPE',
                'study_year' => 2,
                'synced_at' => now(),
            ]
        );

        $staff = User::query()->updateOrCreate(
            ['email' => 'staff@example.ac.th'],
            [
                'name' => 'เจ้าหน้าที่ตัวอย่าง',
                'student_code' => 'staff',
                'password' => Hash::make('password'),
                'auth_provider' => 'student_code',
                'is_active' => true,
            ]
        );
        $staff->roles()->syncWithoutDetaching([$staffRole->id]);

        $officer = User::query()->updateOrCreate(
            ['email' => 'officer@example.ac.th'],
            [
                'name' => 'นายธรรมวัตร ศรีษา',
                'student_code' => 'officer',
                'password' => Hash::make('password'),
                'auth_provider' => 'student_code',
                'is_active' => true,
            ]
        );
        $officer->roles()->syncWithoutDetaching([$officerRole->id]);

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@example.ac.th'],
            [
                'name' => 'ผู้ดูแลระบบตัวอย่าง',
                'student_code' => 'admin',
                'password' => Hash::make('password'),
                'auth_provider' => 'student_code',
                'is_active' => true,
            ]
        );
        $admin->roles()->syncWithoutDetaching([$adminRole->id]);

        if ($firstClub) {
            $firstClub->officers()->syncWithoutDetaching([
                $officer->id => ['title' => 'ประธาน'],
            ]);
        }
    }
}
