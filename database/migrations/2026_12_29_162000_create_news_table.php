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
        if (! Schema::hasTable('news')) {
            Schema::create('news', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title');
                $table->string('slug')->unique();
                $table->text('excerpt')->nullable();
                $table->longText('content');
                $table->string('cover_image', 2048)->nullable();
                $table->string('status', 20)->default('draft');
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'published_at']);
            });
        }

        // Register '/admin/news' menu for the admin role if menus table exists
        if (Schema::hasTable('menus') && Schema::hasTable('roles') && Schema::hasTable('menu_role')) {
            $now = now();
            $menu = DB::table('menus')->where('path', '/admin/news')->first();

            if (! $menu) {
                $maxOrder = (int) DB::table('menus')->where('section', 'system')->max('sort_order');
                $menuId = DB::table('menus')->insertGetId([
                    'label' => 'Kelola Berita',
                    'path' => '/admin/news',
                    'icon' => 'fa-newspaper',
                    'section' => 'system',
                    'sort_order' => $maxOrder + 1,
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
                    $pivotData = [
                        'menu_id' => $menuId,
                        'role_id' => $adminRole->id,
                    ];

                    if (Schema::hasColumn('menu_role', 'can_create')) {
                        $pivotData['can_create'] = true;
                        $pivotData['can_read'] = true;
                        $pivotData['can_update'] = true;
                        $pivotData['can_delete'] = true;
                    }

                    DB::table('menu_role')->insert($pivotData);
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
            $menu = DB::table('menus')->where('path', '/admin/news')->first();
            if ($menu && Schema::hasTable('menu_role')) {
                DB::table('menu_role')->where('menu_id', $menu->id)->delete();
                DB::table('menus')->where('id', $menu->id)->delete();
            }
        }

        Schema::dropIfExists('news');
    }
};
