<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleMenuCrudAndReorderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'tutor', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
    }

    public function test_admin_can_create_update_reorder_and_delete_menus_persisted_in_database(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        // Create two menus in 'main'
        $menuA = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/menus', [
                'label' => 'Menu Pertama',
                'path' => '/menu-pertama',
                'icon' => 'fa-house',
                'section' => 'main',
                'is_active' => true,
            ])
            ->assertStatus(201)
            ->json();

        $menuB = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/menus', [
                'label' => 'Menu Kedua',
                'path' => '/menu-kedua',
                'icon' => 'fa-video',
                'section' => 'main',
                'is_active' => true,
            ])
            ->assertStatus(201)
            ->json();

        $this->assertDatabaseHas('menus', [
            'id' => $menuA['id'],
            'label' => 'Menu Pertama',
            'section' => 'main',
        ]);

        // Reorder so Menu Kedua comes first and Menu Pertama becomes second in 'system'
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/menus/reorder', [
                'items' => [
                    ['id' => $menuB['id'], 'section' => 'main', 'sort_order' => 1],
                    ['id' => $menuA['id'], 'section' => 'system', 'sort_order' => 1],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('menus', [
            'id' => $menuB['id'],
            'section' => 'main',
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('menus', [
            'id' => $menuA['id'],
            'section' => 'system',
            'sort_order' => 1,
        ]);

        // Update menu label
        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/admin/menus/{$menuB['id']}", [
                'label' => 'Menu Kedua Revisi',
            ])
            ->assertOk()
            ->assertJsonPath('label', 'Menu Kedua Revisi');

        // Verify /api/my-menus returns main before system in persisted order
        $myMenus = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/my-menus')
            ->assertOk()
            ->json();

        $paths = collect($myMenus)->pluck('path')->values()->all();
        $idxB = array_search('/menu-kedua', $paths, true);
        $idxA = array_search('/menu-pertama', $paths, true);
        $this->assertNotFalse($idxB);
        $this->assertNotFalse($idxA);
        $this->assertTrue($idxB < $idxA);

        // Delete menu
        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/admin/menus/{$menuA['id']}")
            ->assertOk();

        $this->assertDatabaseMissing('menus', ['id' => $menuA['id']]);
    }

    public function test_role_menu_matrix_manages_granular_crud_permissions(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $adminToken = auth('api')->login($admin);

        $tutorRole = Role::where('name', 'tutor')->where('guard_name', 'api')->firstOrFail();
        $tutor = User::factory()->create();
        $tutor->assignRole('tutor');

        $menu = Menu::create([
            'label' => 'Bank Soal Tryout',
            'path' => '/admin/cbt',
            'icon' => 'fa-list-check',
            'section' => 'system',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Grant only Read and Update for tutor
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/admin/roles/matrix/toggle', [
                'menu_id' => $menu->id,
                'role_id' => $tutorRole->id,
                'permission' => 'read',
                'value' => true,
            ])
            ->assertOk()
            ->assertJsonPath('permissions.read', true)
            ->assertJsonPath('permissions.create', false);

        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/admin/roles/matrix/toggle', [
                'menu_id' => $menu->id,
                'role_id' => $tutorRole->id,
                'permission' => 'update',
                'value' => true,
            ])
            ->assertOk()
            ->assertJsonPath('permissions.read', true)
            ->assertJsonPath('permissions.update', true);

        $this->assertDatabaseHas('menu_role', [
            'menu_id' => $menu->id,
            'role_id' => $tutorRole->id,
            'can_create' => 0,
            'can_read' => 1,
            'can_update' => 1,
            'can_delete' => 0,
        ]);

        // Matrix endpoint returns structured CRUD booleans keyed by role ID
        $matrixResponse = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/admin/roles/matrix')
            ->assertOk();

        $menuRow = collect($matrixResponse->json('menus'))->firstWhere('id', $menu->id);
        $this->assertNotNull($menuRow);
        $this->assertSame([
            'create' => false,
            'read' => true,
            'update' => true,
            'delete' => false,
        ], $menuRow['permissions'][(string) $tutorRole->id]);

        // Tutor /api/my-menus includes the CRUD permission flags
        $tutorMenus = $this->actingAs($tutor, 'api')
            ->getJson('/api/my-menus')
            ->assertOk()
            ->json();

        $tutorMenuRow = collect($tutorMenus)->firstWhere('id', $menu->id);
        $this->assertNotNull($tutorMenuRow);
        $this->assertSame([
            'create' => false,
            'read' => true,
            'update' => true,
            'delete' => false,
        ], $tutorMenuRow['permissions']);

        // Disabling all CRUD permissions removes the menu_role pivot row
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/admin/roles/matrix/toggle', [
                'menu_id' => $menu->id,
                'role_id' => $tutorRole->id,
                'permission' => 'all',
                'value' => false,
            ])
            ->assertOk();

        $this->assertDatabaseMissing('menu_role', [
            'menu_id' => $menu->id,
            'role_id' => $tutorRole->id,
        ]);
    }
}
