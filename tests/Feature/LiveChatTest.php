<?php

namespace Tests\Feature;

use App\Models\LiveChatConversation;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LiveChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'siswa', 'tutor', 'admin_sekolah'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'api']);
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_live_chat_menu_is_registered_for_admin_role(): void
    {
        $this->assertDatabaseHas('menus', [
            'path' => '/admin/live-chat',
            'label' => 'Live Chat',
            'is_active' => true,
        ]);

        $this->seed(MenuSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $menusResponse = $this->actingAs($admin, 'api')
            ->getJson('/api/my-menus');

        $menusResponse->assertOk();
        $paths = collect($menusResponse->json())->pluck('path')->all();
        $this->assertContains('/admin/live-chat', $paths);
    }

    public function test_guest_visitor_can_start_and_continue_isolated_live_chat(): void
    {
        // Missing name on initial guest message fails validation
        $this->postJson('/api/live-chat/messages', [
            'message' => 'Halo admin, saya mau tanya paket.',
        ])->assertStatus(422);

        // First valid guest message creates conversation + guest_token
        $res1 = $this->postJson('/api/live-chat/messages', [
            'name' => 'Calon Siswa',
            'email' => 'calon@example.com',
            'message' => 'Halo admin, berapa biaya paket intensif?',
        ]);

        $res1->assertCreated()
            ->assertJsonPath('conversation.visitor_name', 'Calon Siswa')
            ->assertJsonPath('conversation.unread_for_admin', 1)
            ->assertJsonPath('message.sender_type', 'guest');

        $guestToken = $res1->json('guest_token');
        $this->assertNotEmpty($guestToken);

        // Follow-up message with guest_token does not require name again
        $res2 = $this->postJson('/api/live-chat/messages', [
            'guest_token' => $guestToken,
            'message' => 'Apakah ada diskon sekolah?',
        ]);

        $res2->assertCreated()
            ->assertJsonPath('conversation.unread_for_admin', 2);

        // Guest can read own conversation via token
        $this->getJson('/api/live-chat/conversation?guest_token='.$guestToken)
            ->assertOk()
            ->assertJsonCount(2, 'messages');

        // Different guest token cannot access another guest's conversation
        $this->getJson('/api/live-chat/conversation?guest_token=invalid_other_token_123456')
            ->assertOk()
            ->assertJsonPath('conversation', null)
            ->assertJsonPath('messages', []);
    }

    public function test_authenticated_student_and_admin_can_exchange_live_chat_messages(): void
    {
        $student = User::factory()->create(['name' => 'Fathur Siswa', 'email' => 'fathur@test.com']);
        $student->assignRole('siswa');

        $admin = User::factory()->create(['name' => 'Admin Support', 'email' => 'support@test.com']);
        $admin->assignRole('admin');

        // 1. Student sends a message
        $sendRes = $this->actingAs($student, 'api')
            ->postJson('/api/live-chat/messages', [
                'message' => 'Halo admin, saya butuh bantuan CBT.',
            ]);

        $sendRes->assertCreated()
            ->assertJsonPath('conversation.user_id', $student->id)
            ->assertJsonPath('conversation.unread_for_admin', 1);

        $conversationId = $sendRes->json('conversation.id');

        // 2. Non-admin cannot access admin live chat endpoints
        $this->actingAs($student, 'api')
            ->getJson('/api/admin/live-chat/conversations')
            ->assertForbidden();

        // 3. Admin views list & opens conversation (clears unread_for_admin)
        $this->actingAs($admin, 'api')
            ->getJson('/api/admin/live-chat/conversations')
            ->assertOk()
            ->assertJsonPath('total_unread', 1)
            ->assertJsonCount(1, 'conversations');

        $this->actingAs($admin, 'api')
            ->getJson("/api/admin/live-chat/conversations/{$conversationId}")
            ->assertOk()
            ->assertJsonPath('conversation.unread_for_admin', 0)
            ->assertJsonCount(1, 'messages');

        // 4. Admin replies (increments unread_for_user)
        $this->actingAs($admin, 'api')
            ->postJson("/api/admin/live-chat/conversations/{$conversationId}/reply", [
                'message' => 'Halo Fathur, silakan sebutkan kendala CBT-nya ya.',
            ])
            ->assertCreated()
            ->assertJsonPath('conversation.unread_for_user', 1)
            ->assertJsonPath('message.sender_type', 'admin');

        // 5. Student reads conversation with mark_read=1 -> unread_for_user becomes 0
        $this->actingAs($student, 'api')
            ->getJson('/api/live-chat/conversation?mark_read=1')
            ->assertOk()
            ->assertJsonPath('conversation.unread_for_user', 0)
            ->assertJsonCount(2, 'messages');

        // 6. Admin resolves then deletes conversation
        $this->actingAs($admin, 'api')
            ->patchJson("/api/admin/live-chat/conversations/{$conversationId}/status", [
                'status' => 'resolved',
            ])
            ->assertOk()
            ->assertJsonPath('conversation.status', 'resolved');

        $this->actingAs($admin, 'api')
            ->deleteJson("/api/admin/live-chat/conversations/{$conversationId}")
            ->assertOk();

        $this->assertNull(LiveChatConversation::find($conversationId));
    }
}
