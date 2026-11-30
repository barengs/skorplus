<?php

use App\Models\TopCampus;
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
        if (! Schema::hasTable('top_campuses')) {
            Schema::create('top_campuses', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('abbreviation', 30)->nullable();
                $table->string('location')->nullable();
                $table->unsignedInteger('national_rank')->default(1);
                $table->string('world_rank', 60)->nullable();
                $table->string('accreditation', 50)->default('Unggul');
                $table->unsignedInteger('min_utbk_score')->nullable();
                $table->string('favorite_majors', 500)->nullable();
                $table->text('highlight')->nullable();
                $table->string('website_url')->nullable();
                $table->string('source', 100)->default('Admin SkorPluss');
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (DB::table('top_campuses')->count() === 0) {
            $now = now();
            $rows = array_map(function (array $campus) use ($now): array {
                return array_merge($campus, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }, TopCampus::defaultTopCampuses());

            DB::table('top_campuses')->insert($rows);
        }

        // Register '/admin/top-campuses' menu for the admin role if menus table exists
        if (Schema::hasTable('menus') && Schema::hasTable('roles') && Schema::hasTable('menu_role')) {
            $now = now();
            $menu = DB::table('menus')->where('path', '/admin/top-campuses')->first();

            if (! $menu) {
                $menuId = DB::table('menus')->insertGetId([
                    'label' => 'Info Kampus Terbaik',
                    'path' => '/admin/top-campuses',
                    'icon' => 'fa-building-columns',
                    'section' => 'system',
                    'sort_order' => 13,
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
            $menu = DB::table('menus')->where('path', '/admin/top-campuses')->first();
            if ($menu && Schema::hasTable('menu_role')) {
                DB::table('menu_role')->where('menu_id', $menu->id)->delete();
                DB::table('menus')->where('id', $menu->id)->delete();
            }
        }

        Schema::dropIfExists('top_campuses');
    }
};
