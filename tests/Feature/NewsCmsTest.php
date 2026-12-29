<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\News;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\NewsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NewsCmsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'api']);
    }

    public function test_non_admin_cannot_access_admin_news_endpoints(): void
    {
        $this->getJson('/api/admin/news')->assertUnauthorized();

        $student = User::factory()->create();
        $student->assignRole('siswa');
        $studentToken = auth('api')->login($student);

        $this->withHeader('Authorization', "Bearer {$studentToken}")
            ->getJson('/api/admin/news')
            ->assertForbidden();

        $this->withHeader('Authorization', "Bearer {$studentToken}")
            ->postJson('/api/admin/news', [
                'title' => 'Tidak Boleh',
                'content' => '<p>Konten</p>',
                'status' => 'published',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_crud_news_with_unique_slug_and_auto_published_at(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        // Create draft news
        $draftRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/news', [
                'title' => 'Tips UTBK 2027',
                'excerpt' => 'Ringkasan strategi UTBK.',
                'content' => '<p>Konten lengkap UTBK 2027.</p>',
                'cover_image' => '/storage/thumbnails/utbk.webp',
                'status' => 'draft',
            ]);

        $draftRes->assertCreated()
            ->assertJsonPath('news.slug', 'tips-utbk-2027')
            ->assertJsonPath('news.status', 'draft')
            ->assertJsonPath('news.published_at', null);

        $draftId = $draftRes->json('news.id');

        // Duplicate title gets unique slug and auto-fills published_at when published
        $pubRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/news', [
                'title' => 'Tips UTBK 2027',
                'excerpt' => 'Edisi kedua.',
                'content' => '<p>Konten kedua.</p>',
                'cover_image' => 'https://example.com/cover.webp',
                'status' => 'published',
            ]);

        $pubRes->assertCreated()
            ->assertJsonPath('news.slug', 'tips-utbk-2027-2')
            ->assertJsonPath('news.status', 'published');
        $this->assertNotNull($pubRes->json('news.published_at'));

        // Reject unsafe cover_image scheme
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/news', [
                'title' => 'Berita Berbahaya',
                'content' => '<p>Konten</p>',
                'cover_image' => 'javascript:alert(1)',
                'status' => 'draft',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cover_image');

        // Update draft to published with custom slug
        $updateRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/admin/news/{$draftId}", [
                'slug' => 'strategi-utbk-2027',
                'status' => 'published',
            ]);

        $updateRes->assertOk()
            ->assertJsonPath('news.slug', 'strategi-utbk-2027')
            ->assertJsonPath('news.status', 'published');
        $this->assertNotNull($updateRes->json('news.published_at'));

        // Admin index sees both items
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/admin/news')
            ->assertOk()
            ->assertJsonCount(2);

        // Delete item
        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/admin/news/{$draftId}")
            ->assertOk();

        $this->assertDatabaseMissing('news', ['id' => $draftId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'CREATE_NEWS']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'UPDATE_NEWS']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'DELETE_NEWS']);
    }

    public function test_excerpt_is_auto_generated_from_first_200_words_of_clean_content_on_store_and_update(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        $words = array_map(fn (int $i): string => "kata{$i}", range(1, 240));
        $htmlContent = '<p><strong>Halo&nbsp;dunia</strong> '
            .implode(' ', array_slice($words, 0, 120))
            .'</p><h3>Subjudul&amp;Info</h3><p>'
            .implode(' ', array_slice($words, 120))
            .'</p>';

        $storeRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/news', [
                'title' => 'Uji Auto Excerpt Panjang',
                'content' => $htmlContent,
                'status' => 'published',
            ]);

        $storeRes->assertCreated();
        $excerpt = (string) $storeRes->json('news.excerpt');

        $this->assertNotSame('', $excerpt);
        $this->assertStringNotContainsString('<p>', $excerpt);
        $this->assertStringNotContainsString('&nbsp;', $excerpt);
        $this->assertStringNotContainsString('&amp;', $excerpt);
        $this->assertStringContainsString('Halo dunia', $excerpt);
        $this->assertStringContainsString('Subjudul&Info', $excerpt);
        $excerptWords = preg_split('/\s+/u', trim($excerpt), -1, PREG_SPLIT_NO_EMPTY);
        $this->assertCount(200, $excerptWords);
        $this->assertStringNotContainsString('kata240', $excerpt);

        $newsId = $storeRes->json('news.id');

        $updateRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/admin/news/{$newsId}", [
                'content' => '<p>Konten&nbsp;baru <strong>yang&amp;ringkas</strong> saja.</p>',
            ]);

        $updateRes->assertOk()
            ->assertJsonPath('news.excerpt', 'Konten baru yang&ringkas saja.');
    }

    public function test_public_endpoints_and_landing_only_expose_published_past_news(): void
    {
        $author = User::factory()->create(['name' => 'Redaksi SkorPluss']);

        $publishedOlder = News::create([
            'author_id' => $author->id,
            'title' => 'Berita Lama',
            'slug' => 'berita-lama',
            'excerpt' => 'Ringkasan lama',
            'content' => '<p>Isi lama</p>',
            'status' => 'published',
            'published_at' => now()->subDays(5),
        ]);

        foreach (range(1, 3) as $i) {
            News::create([
                'author_id' => $author->id,
                'title' => "Berita Terbaru {$i}",
                'slug' => "berita-terbaru-{$i}",
                'excerpt' => "Ringkasan {$i}",
                'content' => "<p>Isi {$i}</p>",
                'status' => 'published',
                'published_at' => now()->subHours(4 - $i),
            ]);
        }

        $draft = News::create([
            'author_id' => $author->id,
            'title' => 'Berita Draft',
            'slug' => 'berita-draft',
            'content' => '<p>Rahasia</p>',
            'status' => 'draft',
            'published_at' => null,
        ]);

        $scheduled = News::create([
            'author_id' => $author->id,
            'title' => 'Berita Terjadwal',
            'slug' => 'berita-terjadwal',
            'content' => '<p>Belum tayang</p>',
            'status' => 'published',
            'published_at' => now()->addDays(2),
        ]);

        // Landing endpoint returns only latest 3 published news
        $landingRes = $this->getJson('/api/landing');
        $landingRes->assertOk()
            ->assertJsonCount(3, 'news')
            ->assertJsonPath('news.0.slug', 'berita-terbaru-3')
            ->assertJsonPath('news.0.author.name', 'Redaksi SkorPluss');

        // Public index returns all 4 published past news (excludes draft & scheduled)
        $listRes = $this->getJson('/api/news');
        $listRes->assertOk()
            ->assertJsonPath('total', 4);

        // Search filter works
        $searchRes = $this->getJson('/api/news?search=Lama');
        $searchRes->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.slug', $publishedOlder->slug);

        // Detail endpoint returns news + related published news
        $detailRes = $this->getJson('/api/news/berita-terbaru-3');
        $detailRes->assertOk()
            ->assertJsonPath('news.title', 'Berita Terbaru 3')
            ->assertJsonCount(3, 'related');

        // Draft and scheduled articles return 404
        $this->getJson("/api/news/{$draft->slug}")->assertNotFound();
        $this->getJson("/api/news/{$scheduled->slug}")->assertNotFound();
    }

    public function test_news_menu_is_registered_for_admin_role(): void
    {
        $this->assertDatabaseHas('menus', [
            'path' => '/admin/news',
            'label' => 'Kelola Berita',
        ]);

        $this->seed(MenuSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = auth('api')->login($admin);

        $menuRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/my-menus');

        $menuRes->assertOk();
        $paths = collect($menuRes->json())->pluck('path')->all();
        $this->assertContains('/admin/news', $paths);

        $newsMenu = Menu::where('path', '/admin/news')->firstOrFail();
        $this->assertTrue((bool) $newsMenu->roles()->where('name', 'admin')->first()?->pivot?->can_create);
    }

    public function test_news_seeder_is_idempotent_and_seeds_published_and_draft_articles(): void
    {
        $admin = User::factory()->create(['name' => 'Admin Berita']);
        $admin->assignRole('admin');

        $this->seed(NewsSeeder::class);
        $this->seed(NewsSeeder::class);

        $this->assertDatabaseCount('news', 5);
        $this->assertSame(4, News::where('status', News::STATUS_PUBLISHED)->count());
        $this->assertSame(1, News::where('status', News::STATUS_DRAFT)->whereNull('published_at')->count());
        $this->assertSame(5, News::where('author_id', $admin->id)->count());

        $publishedDates = News::latestPublished()->pluck('published_at')->map(fn ($date) => $date->getTimestamp())->all();
        $this->assertCount(4, array_unique($publishedDates));

        $this->getJson('/api/landing')
            ->assertOk()
            ->assertJsonCount(3, 'news');

        $this->getJson('/api/news')
            ->assertOk()
            ->assertJsonPath('total', 4);
    }
}
