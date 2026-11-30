<?php

namespace Tests\Feature;

use App\Models\TopCampus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TopCampusDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::create(['name' => 'siswa', 'guard_name' => 'api']);
        Role::create(['name' => 'admin', 'guard_name' => 'api']);
    }

    public function test_student_dashboard_includes_active_top_campuses(): void
    {
        $student = User::factory()->create();
        $student->assignRole('siswa');
        $token = auth('api')->login($student);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/dashboard');

        $response->assertStatus(200)
            ->assertJsonPath('dashboard_type', 'student')
            ->assertJsonStructure([
                'top_campuses' => [
                    '*' => [
                        'name',
                        'abbreviation',
                        'location',
                        'national_rank',
                        'world_rank',
                        'accreditation',
                        'min_utbk_score',
                        'favorite_majors',
                        'highlight',
                        'website_url',
                    ],
                ],
            ]);

        $this->assertNotEmpty($response->json('top_campuses'));
        $this->assertEquals('Universitas Indonesia', $response->json('top_campuses.0.name'));
    }

    public function test_admin_can_crud_top_campuses_and_inactive_items_are_hidden_from_students(): void
    {
        TopCampus::query()->delete();

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $adminToken = auth('api')->login($admin);

        // Create
        $createRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/admin/top-campuses', [
                'name' => 'Universitas Hasanuddin',
                'abbreviation' => 'UNHAS',
                'location' => 'Makassar, Sulawesi Selatan',
                'national_rank' => 11,
                'world_rank' => 'QS WUR #1001-1200',
                'accreditation' => 'Unggul',
                'min_utbk_score' => 625,
                'favorite_majors' => 'Kedokteran, Teknik Pertambangan, Hukum',
                'highlight' => 'PTN terbaik di kawasan Indonesia Timur.',
                'website_url' => 'https://www.unhas.ac.id',
                'is_active' => true,
                'sort_order' => 1,
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('campus.abbreviation', 'UNHAS');

        $campusId = $createRes->json('campus.id');

        // Student dashboard sees created campus
        $student = User::factory()->create();
        $student->assignRole('siswa');
        $studentToken = auth('api')->login($student);

        $this->withHeader('Authorization', "Bearer {$studentToken}")
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonCount(1, 'top_campuses')
            ->assertJsonPath('top_campuses.0.abbreviation', 'UNHAS');

        // Update to inactive
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->putJson("/api/admin/top-campuses/{$campusId}", [
                'min_utbk_score' => 630,
                'is_active' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('campus.min_utbk_score', 630)
            ->assertJsonPath('campus.is_active', false);

        // Student dashboard hides inactive campus
        $this->withHeader('Authorization', "Bearer {$studentToken}")
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonCount(0, 'top_campuses');

        // Delete
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->deleteJson("/api/admin/top-campuses/{$campusId}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('top_campuses', ['id' => $campusId]);
    }

    public function test_admin_can_sync_top_campuses_from_external_source_and_fallback(): void
    {
        TopCampus::query()->delete();

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $adminToken = auth('api')->login($admin);

        Http::fake([
            'http://universities.hipolabs.com/*' => Http::response([
                [
                    'name' => 'Universitas Indonesia',
                    'web_pages' => ['https://www.ui.ac.id/'],
                ],
                [
                    'name' => 'Institut Teknologi Bandung',
                    'web_pages' => ['https://www.itb.ac.id/'],
                ],
            ], 200),
        ]);

        $res = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/admin/top-campuses/sync');

        $res->assertStatus(200)
            ->assertJsonPath('external_fetched', true)
            ->assertJsonPath('count', 10);

        $this->assertDatabaseHas('top_campuses', [
            'name' => 'Universitas Indonesia',
            'source' => 'Hipolabs API + QS WUR',
        ]);
    }
}
