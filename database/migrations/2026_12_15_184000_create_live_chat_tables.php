<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('live_chat_conversations')) {
            Schema::create('live_chat_conversations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('guest_token', 64)->nullable()->index();
                $table->string('visitor_name');
                $table->string('visitor_email')->nullable();
                $table->string('visitor_phone', 30)->nullable();
                $table->string('status', 20)->default('open')->index();
                $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('last_message_at')->nullable()->index();
                $table->unsignedInteger('unread_for_admin')->default(0);
                $table->unsignedInteger('unread_for_user')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('live_chat_messages')) {
            Schema::create('live_chat_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('live_chat_conversations')->cascadeOnDelete();
                $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('sender_type', 20); // 'user' | 'guest' | 'admin'
                $table->string('sender_name');
                $table->text('message');
                $table->boolean('is_read')->default(false);
                $table->timestamps();
            });
        }

        // Register '/admin/live-chat' menu for the admin role if menus table exists
        if (Schema::hasTable('menus') && Schema::hasTable('roles') && Schema::hasTable('menu_role')) {
            $now = now();
            $menu = DB::table('menus')->where('path', '/admin/live-chat')->first();

            if (! $menu) {
                $menuId = DB::table('menus')->insertGetId([
                    'label' => 'Live Chat',
                    'path' => '/admin/live-chat',
                    'icon' => 'fa-headset',
                    'section' => 'system',
                    'sort_order' => 14,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $menuId = $menu->id;
            }

            $adminRole = DB::table('roles')->where('name', 'admin')->first();
            if ($adminRole && $menuId) {
                $exists = DB::table('menu_role')
                    ->where('menu_id', $menuId)
                    ->where('role_id', $adminRole->id)
                    ->exists();

                if (! $exists) {
                    DB::table('menu_role')->insert([
                        'menu_id' => $menuId,
                        'role_id' => $adminRole->id,
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('menus')) {
            $menu = DB::table('menus')->where('path', '/admin/live-chat')->first();
            if ($menu && Schema::hasTable('menu_role')) {
                DB::table('menu_role')->where('menu_id', $menu->id)->delete();
                DB::table('menus')->where('id', $menu->id)->delete();
            }
        }

        Schema::dropIfExists('live_chat_messages');
        Schema::dropIfExists('live_chat_conversations');
    }
};
