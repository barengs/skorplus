<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class RoleMenuController extends Controller
{
    /**
     * Return Role x Menu CRUD Matrix.
     */
    public function index(): JsonResponse
    {
        $menus = Menu::with('roles')
            ->orderByRaw("CASE WHEN section = 'main' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $roles = Role::where('guard_name', 'api')->orderBy('id')->get();

        $matrix = $menus->map(function (Menu $menu) {
            $permissions = [];
            $readableRoleIds = [];

            foreach ($menu->roles as $role) {
                $crud = [
                    'create' => (bool) $role->pivot->can_create,
                    'read' => (bool) $role->pivot->can_read,
                    'update' => (bool) $role->pivot->can_update,
                    'delete' => (bool) $role->pivot->can_delete,
                ];

                $permissions[(string) $role->id] = $crud;

                if ($crud['read'] || $crud['create'] || $crud['update'] || $crud['delete']) {
                    $readableRoleIds[] = $role->id;
                }
            }

            return [
                'id' => $menu->id,
                'label' => $menu->label,
                'path' => $menu->path,
                'section' => $menu->section,
                'icon' => $menu->icon,
                'sort_order' => (int) $menu->sort_order,
                'is_active' => (bool) $menu->is_active,
                'roles' => $readableRoleIds,
                'permissions' => $permissions,
            ];
        })->values();

        return response()->json([
            'menus' => $matrix,
            'roles' => $roles,
        ]);
    }

    /**
     * Update CRUD permission assignment for a (menu, role) pair.
     */
    public function toggle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'menu_id' => 'required|exists:menus,id',
            'role_id' => 'required|exists:roles,id',
            'permission' => 'nullable|string|in:create,read,update,delete,all',
            'value' => 'nullable|boolean',
            'has_access' => 'nullable|boolean',
            'permissions' => 'nullable|array',
            'permissions.create' => 'nullable|boolean',
            'permissions.read' => 'nullable|boolean',
            'permissions.update' => 'nullable|boolean',
            'permissions.delete' => 'nullable|boolean',
        ]);

        $menu = Menu::findOrFail($validated['menu_id']);
        $roleId = (int) $validated['role_id'];

        $existingPivot = $menu->roles()->where('roles.id', $roleId)->first()?->pivot;

        $state = [
            'can_create' => (bool) ($existingPivot?->can_create ?? false),
            'can_read' => (bool) ($existingPivot?->can_read ?? false),
            'can_update' => (bool) ($existingPivot?->can_update ?? false),
            'can_delete' => (bool) ($existingPivot?->can_delete ?? false),
        ];

        if (! empty($validated['permissions'])) {
            $p = $validated['permissions'];
            $state['can_create'] = (bool) ($p['create'] ?? $state['can_create']);
            $state['can_read'] = (bool) ($p['read'] ?? $state['can_read']);
            $state['can_update'] = (bool) ($p['update'] ?? $state['can_update']);
            $state['can_delete'] = (bool) ($p['delete'] ?? $state['can_delete']);
        } elseif (! empty($validated['permission'])) {
            $val = (bool) ($validated['value'] ?? false);
            $perm = $validated['permission'];

            if ($perm === 'all') {
                $state = [
                    'can_create' => $val,
                    'can_read' => $val,
                    'can_update' => $val,
                    'can_delete' => $val,
                ];
            } else {
                $state['can_'.$perm] = $val;
            }
        } elseif (array_key_exists('has_access', $validated)) {
            $val = (bool) $validated['has_access'];
            $state = [
                'can_create' => $val,
                'can_read' => $val,
                'can_update' => $val,
                'can_delete' => $val,
            ];
        }

        $anyEnabled = $state['can_create'] || $state['can_read'] || $state['can_update'] || $state['can_delete'];

        if (! $anyEnabled) {
            $menu->roles()->detach($roleId);
        } elseif ($existingPivot) {
            $menu->roles()->updateExistingPivot($roleId, $state);
        } else {
            $menu->roles()->attach($roleId, $state);
        }

        return response()->json([
            'message' => 'Matrix permission CRUD berhasil diperbarui',
            'menu_id' => $menu->id,
            'role_id' => $roleId,
            'permissions' => [
                'create' => $state['can_create'],
                'read' => $state['can_read'],
                'update' => $state['can_update'],
                'delete' => $state['can_delete'],
            ],
        ]);
    }

    /**
     * List all menus stored in the database ordered by section and sort_order.
     */
    public function menus(): JsonResponse
    {
        $menus = Menu::with('roles')
            ->orderByRaw("CASE WHEN section = 'main' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json($menus);
    }

    /**
     * Create a new menu in the database.
     */
    public function storeMenu(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'path' => 'required|string|max:255',
            'icon' => 'nullable|string|max:100',
            'section' => 'required|string|in:main,system',
            'is_active' => 'boolean',
            'assign_admin' => 'nullable|boolean',
        ]);

        $nextOrder = ((int) Menu::where('section', $validated['section'])->max('sort_order')) + 1;

        $menu = Menu::create([
            'label' => trim($validated['label']),
            'path' => trim($validated['path']),
            'icon' => $validated['icon'] ? trim($validated['icon']) : 'fa-circle',
            'section' => $validated['section'],
            'sort_order' => $nextOrder,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        if ($validated['assign_admin'] ?? true) {
            $adminRole = Role::where('name', 'admin')->where('guard_name', 'api')->first();
            if ($adminRole) {
                $menu->roles()->attach($adminRole->id, [
                    'can_create' => true,
                    'can_read' => true,
                    'can_update' => true,
                    'can_delete' => true,
                ]);
            }
        }

        return response()->json($menu->load('roles'), 201);
    }

    /**
     * Update a menu in the database.
     */
    public function updateMenu(Request $request, Menu $menu): JsonResponse
    {
        $validated = $request->validate([
            'label' => 'sometimes|required|string|max:120',
            'path' => 'sometimes|required|string|max:255',
            'icon' => 'nullable|string|max:100',
            'section' => 'sometimes|required|string|in:main,system',
            'is_active' => 'boolean',
        ]);

        $targetSection = $validated['section'] ?? $menu->section;
        if ($targetSection !== $menu->section) {
            $validated['sort_order'] = ((int) Menu::where('section', $targetSection)->max('sort_order')) + 1;
        }

        $menu->update($validated);

        return response()->json($menu->fresh()->load('roles'));
    }

    /**
     * Delete a menu from the database and resequence remaining items in its section.
     */
    public function destroyMenu(Menu $menu): JsonResponse
    {
        $section = $menu->section;
        $menu->delete();

        $remaining = Menu::where('section', $section)->orderBy('sort_order')->orderBy('id')->get();
        foreach ($remaining as $index => $item) {
            $item->update(['sort_order' => $index + 1]);
        }

        return response()->json(['message' => 'Menu berhasil dihapus']);
    }

    /**
     * Persist drag-and-drop menu positions (and optional section moves) into the database.
     */
    public function reorderMenus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|exists:menus,id',
            'items.*.section' => 'nullable|string|in:main,system',
            'items.*.sort_order' => 'nullable|integer|min:1',
        ]);

        DB::transaction(function () use ($validated): void {
            $sectionCounters = ['main' => 0, 'system' => 0];

            foreach ($validated['items'] as $entry) {
                $menu = Menu::find($entry['id']);
                if (! $menu) {
                    continue;
                }

                $section = $entry['section'] ?? $menu->section;
                $sectionCounters[$section] = ($sectionCounters[$section] ?? 0) + 1;
                $order = $entry['sort_order'] ?? $sectionCounters[$section];

                $menu->update([
                    'section' => $section,
                    'sort_order' => (int) $order,
                ]);
            }
        });

        $menus = Menu::with('roles')
            ->orderByRaw("CASE WHEN section = 'main' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'message' => 'Posisi menu berhasil disimpan ke database',
            'menus' => $menus,
        ]);
    }

    /**
     * Get menus accessible to the authenticated user (for Sidebar & frontend permissions).
     */
    public function myMenus(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([]);
        }

        $roleIds = $user->roles->pluck('id')->toArray();
        if (empty($roleIds)) {
            return response()->json([]);
        }

        $menus = Menu::with(['roles' => function ($q) use ($roleIds): void {
            $q->whereIn('roles.id', $roleIds);
        }])
            ->whereHas('roles', function ($q) use ($roleIds): void {
                $q->whereIn('roles.id', $roleIds)
                    ->where(function ($permQuery): void {
                        $permQuery->where('menu_role.can_read', true)
                            ->orWhere('menu_role.can_create', true)
                            ->orWhere('menu_role.can_update', true)
                            ->orWhere('menu_role.can_delete', true);
                    });
            })
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN section = 'main' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (Menu $menu) {
                $merged = [
                    'create' => false,
                    'read' => false,
                    'update' => false,
                    'delete' => false,
                ];

                foreach ($menu->roles as $role) {
                    $merged['create'] = $merged['create'] || (bool) $role->pivot->can_create;
                    $merged['read'] = $merged['read'] || (bool) $role->pivot->can_read;
                    $merged['update'] = $merged['update'] || (bool) $role->pivot->can_update;
                    $merged['delete'] = $merged['delete'] || (bool) $role->pivot->can_delete;
                }

                return [
                    'id' => $menu->id,
                    'label' => $menu->label,
                    'path' => $menu->path,
                    'icon' => $menu->icon,
                    'section' => $menu->section,
                    'sort_order' => (int) $menu->sort_order,
                    'is_active' => (bool) $menu->is_active,
                    'permissions' => $merged,
                ];
            })
            ->values();

        return response()->json($menus);
    }
}
