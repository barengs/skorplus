<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        $siswa = Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
        $tutor = Role::firstOrCreate(['name' => 'tutor', 'guard_name' => 'api']);
        $adminSekolah = Role::firstOrCreate(['name' => 'admin_sekolah', 'guard_name' => 'api']);

        $fullCrud = ['can_create' => true, 'can_read' => true, 'can_update' => true, 'can_delete' => true];
        $readOnly = ['can_create' => false, 'can_read' => true, 'can_update' => false, 'can_delete' => false];

        $menus = [
            // Main
            [
                'label' => 'Beranda', 'path' => '/dashboard', 'icon' => 'fa-house', 'section' => 'main', 'sort_order' => 1,
                'role_permissions' => [
                    $admin->id => $fullCrud,
                    $siswa->id => $readOnly,
                    $tutor->id => $readOnly,
                    $adminSekolah->id => $readOnly,
                ],
            ],
            [
                'label' => 'Ujian CBT', 'path' => '/cbt', 'icon' => 'fa-file-signature', 'section' => 'main', 'sort_order' => 2,
                'role_permissions' => [
                    $siswa->id => ['can_create' => true, 'can_read' => true, 'can_update' => true, 'can_delete' => false],
                ],
            ],
            [
                'label' => 'Data Siswa', 'path' => '/school-admin/students', 'icon' => 'fa-user-graduate', 'section' => 'main', 'sort_order' => 3,
                'role_permissions' => [
                    $adminSekolah->id => $fullCrud,
                ],
            ],
            [
                'label' => 'E-Learning', 'path' => '/elearning', 'icon' => 'fa-video', 'section' => 'main', 'sort_order' => 4,
                'role_permissions' => [
                    $siswa->id => ['can_create' => true, 'can_read' => true, 'can_update' => true, 'can_delete' => false],
                ],
            ],
            [
                'label' => 'Forum Tanya Jawab', 'path' => '/forum', 'icon' => 'fa-comments', 'section' => 'main', 'sort_order' => 5,
                'role_permissions' => [
                    $admin->id => $fullCrud,
                    $siswa->id => $fullCrud,
                    $tutor->id => $fullCrud,
                    $adminSekolah->id => ['can_create' => true, 'can_read' => true, 'can_update' => true, 'can_delete' => false],
                ],
            ],

            // System
            ['label' => 'Kelola Pengguna', 'path' => '/admin/users', 'icon' => 'fa-users', 'section' => 'system', 'sort_order' => 1, 'role_permissions' => [$admin->id => $fullCrud]],
            ['label' => 'Master Tingkat Kelas', 'path' => '/admin/class-levels', 'icon' => 'fa-graduation-cap', 'section' => 'system', 'sort_order' => 2, 'role_permissions' => [$admin->id => $fullCrud]],
            ['label' => 'Kelola Sekolah', 'path' => '/admin/schools', 'icon' => 'fa-school', 'section' => 'system', 'sort_order' => 3, 'role_permissions' => [$admin->id => $fullCrud]],
            ['label' => 'Profil Sekolah', 'path' => '/school-admin/profile', 'icon' => 'fa-school', 'section' => 'system', 'sort_order' => 4, 'role_permissions' => [$adminSekolah->id => ['can_create' => false, 'can_read' => true, 'can_update' => true, 'can_delete' => false]]],
            ['label' => 'Kelola Program/Paket', 'path' => '/admin/learning-packages', 'icon' => 'fa-cubes', 'section' => 'system', 'sort_order' => 5, 'role_permissions' => [$admin->id => $fullCrud]],
            ['label' => 'Kelola Ujian & Soal', 'path' => '/admin/cbt', 'icon' => 'fa-list-check', 'section' => 'system', 'sort_order' => 6, 'role_permissions' => [$admin->id => $fullCrud, $tutor->id => $fullCrud]],
            ['label' => 'Kelola E-Learning', 'path' => '/admin/elearning', 'icon' => 'fa-book-open-reader', 'section' => 'system', 'sort_order' => 7, 'role_permissions' => [$admin->id => $fullCrud, $tutor->id => $fullCrud]],
            ['label' => 'Kelola Landing Page', 'path' => '/admin/landing', 'icon' => 'fa-palette', 'section' => 'system', 'sort_order' => 8, 'role_permissions' => [$admin->id => $fullCrud]],
            ['label' => 'Kelola Role & Menu', 'path' => '/admin/roles', 'icon' => 'fa-user-shield', 'section' => 'system', 'sort_order' => 9, 'role_permissions' => [$admin->id => $fullCrud]],
            ['label' => 'Laporan & Statistik', 'path' => '/admin/reports', 'icon' => 'fa-chart-pie', 'section' => 'system', 'sort_order' => 10, 'role_permissions' => [$admin->id => $readOnly]],
            ['label' => 'Log Audit Sistem', 'path' => '/admin/audit', 'icon' => 'fa-shield-halved', 'section' => 'system', 'sort_order' => 11, 'role_permissions' => [$admin->id => $readOnly]],
            ['label' => 'Pengaturan', 'path' => '/admin/settings', 'icon' => 'fa-gear', 'section' => 'system', 'sort_order' => 12, 'role_permissions' => [$admin->id => ['can_create' => false, 'can_read' => true, 'can_update' => true, 'can_delete' => false]]],
            ['label' => 'Buku Panduan', 'path' => '/admin/guide', 'icon' => 'fa-book-bookmark', 'section' => 'system', 'sort_order' => 13, 'role_permissions' => [$admin->id => $readOnly, $adminSekolah->id => $readOnly]],
            ['label' => 'Info Kampus Terbaik', 'path' => '/admin/top-campuses', 'icon' => 'fa-building-columns', 'section' => 'system', 'sort_order' => 14, 'role_permissions' => [$admin->id => $fullCrud]],
            ['label' => 'Live Chat', 'path' => '/admin/live-chat', 'icon' => 'fa-headset', 'section' => 'system', 'sort_order' => 15, 'role_permissions' => [$admin->id => $fullCrud]],
            ['label' => 'Kelola Berita', 'path' => '/admin/news', 'icon' => 'fa-newspaper', 'section' => 'system', 'sort_order' => 16, 'role_permissions' => [$admin->id => $fullCrud]],
        ];

        foreach ($menus as $m) {
            $menu = Menu::updateOrCreate(
                ['path' => $m['path']],
                [
                    'label' => $m['label'],
                    'icon' => $m['icon'],
                    'section' => $m['section'],
                    'sort_order' => $m['sort_order'],
                    'is_active' => true,
                ]
            );
            $menu->roles()->sync($m['role_permissions']);
        }

        $this->command->info('Menus & Matrix seeded.');
    }
}
