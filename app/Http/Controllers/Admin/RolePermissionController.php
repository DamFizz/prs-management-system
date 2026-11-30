<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionController extends Controller
{
    public function index(): View
    {
        return view('admin.roles', [
            'roles' => Role::with('permissions')->withCount('users')->get()->sortByDesc(fn (Role $r) => Access::roles()[$r->name]['level'] ?? 0)->values(),
            'groups' => Access::PERMISSIONS,
        ]);
    }

    /**
     * Admin creates a new role, e.g. Bendahari or AJK Media, starting from another role's access.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'level' => ['required', 'integer', Rule::in([10, 50, 80])],
            'copy_from' => ['nullable', 'exists:roles,name'],
        ]);

        $name = Str::slug($data['label'], '_');

        if ($name === '' || Role::where('name', $name)->exists()) {
            return back()->withInput()->with('error', 'A role with that name already exists.');
        }

        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $role->forceFill(['label' => $data['label'], 'level' => $data['level']])->save();

        if ($data['copy_from'] ?? null) {
            $role->syncPermissions(Role::findByName($data['copy_from'])->permissions->pluck('name')->reject(fn ($p) => $data['copy_from'] === Access::ADMIN && in_array($p, ['roles.manage', 'settings.manage', 'audit.view', 'users.manage'], true)));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Access::flush();
        AuditLog::record('role_created', 'members', "Created role {$data['label']}");

        return back()->with('success', "Role \"{$data['label']}\" created. Tick its permissions below, then assign it to people in Members.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        if (in_array($role->name, Access::CORE, true)) {
            return back()->with('error', 'Built-in roles cannot be deleted.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', 'Move the people with this role to another role first.');
        }

        $label = Access::roleLabel($role->name);
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Access::flush();
        AuditLog::record('role_deleted', 'members', "Deleted role {$label}");

        return back()->with('success', "Role \"{$label}\" deleted.");
    }

    /**
     * The admin role always keeps every management permission, so nobody can lock the system.
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['array'],
            'permissions.*.*' => [Rule::in(Access::allPermissions())],
        ]);

        foreach (Role::all() as $role) {
            if ($role->name === Access::ADMIN) {
                continue;
            }

            $before = $role->permissions->pluck('name')->sort()->values()->all();
            $after = collect($data['permissions'][$role->name] ?? [])->unique()->sort()->values()->all();

            if ($before !== $after) {
                $role->syncPermissions($after);
                AuditLog::record('role_permissions', 'members', 'Changed permissions of role '.Access::roleLabel($role->name), ['before' => $before, 'after' => $after]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('success', 'Role permissions saved.');
    }
}
