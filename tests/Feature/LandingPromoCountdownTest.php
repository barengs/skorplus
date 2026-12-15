<?php

namespace Tests\Feature;

use App\Models\LandingPromo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LandingPromoCountdownTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
    }

    public function test_landing_promo_remaining_seconds_decreases_across_refreshes_and_stops_at_zero(): void
    {
        $this->freezeTime();

        $promo = LandingPromo::create([
            'text' => 'Promo Diskon 40%',
            'countdown_seconds' => 3600,
            'is_active' => true,
        ]);

        $firstResponse = $this->getJson('/api/landing');
        $firstResponse->assertOk()
            ->assertJsonPath('promo.countdown_seconds', 3600)
            ->assertJsonPath('promo.remaining_seconds', 3600);

        $promo->refresh();
        $this->assertNotNull($promo->ends_at);
        $initialEndsAt = $promo->ends_at->getTimestamp();

        // Simulate user refreshing page 45 seconds later
        $this->travel(45)->seconds();

        $secondResponse = $this->getJson('/api/landing');
        $secondResponse->assertOk()
            ->assertJsonPath('promo.countdown_seconds', 3600)
            ->assertJsonPath('promo.remaining_seconds', 3555);
        $this->assertSame($initialEndsAt, $promo->fresh()->ends_at->getTimestamp());

        // Simulate time after countdown expiration
        $this->travel(3600)->seconds();

        $expiredResponse = $this->getJson('/api/landing');
        $expiredResponse->assertOk()
            ->assertJsonPath('promo.remaining_seconds', 0);
    }

    public function test_admin_updating_promo_text_preserves_ends_at_while_changing_duration_resets_it(): void
    {
        $this->freezeTime();

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        $createRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/admin/landing-promo', [
                'text' => 'Promo Awal',
                'countdown_seconds' => 1200,
                'is_active' => true,
            ]);

        $createRes->assertOk()
            ->assertJsonPath('remaining_seconds', 1200);

        $this->travel(30)->seconds();

        // Changing text only should preserve remaining countdown (~1170s)
        $textOnlyRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/admin/landing-promo', [
                'text' => 'Promo Revisi Teks',
                'countdown_seconds' => 1200,
                'is_active' => true,
            ]);

        $textOnlyRes->assertOk()
            ->assertJsonPath('text', 'Promo Revisi Teks')
            ->assertJsonPath('remaining_seconds', 1170);

        // Changing countdown_seconds should start a fresh countdown from new duration
        $durationRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/admin/landing-promo', [
                'text' => 'Promo Durasi Baru',
                'countdown_seconds' => 600,
                'is_active' => true,
            ]);

        $durationRes->assertOk()
            ->assertJsonPath('countdown_seconds', 600)
            ->assertJsonPath('remaining_seconds', 600);
    }
}
