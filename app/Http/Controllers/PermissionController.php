<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The superadmin decides who may do what. Each person either follows their
 * role's defaults or has their own list of permissions.
 */
class PermissionController extends Controller
{
    public function edit()
    {
        return view('permissions.edit', [
            'people' => User::query()->orderByDesc('is_superadmin')->orderByDesc('is_active')->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'designation', 'is_active', 'is_superadmin', 'permissions']),
            'permissions' => Permission::cases(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'people' => ['required', 'array'],
            'people.*.custom' => ['nullable', 'boolean'],
            'people.*.allow' => ['nullable', 'array'],
            'people.*.allow.*' => [Rule::enum(Permission::class)],
        ]);

        $changed = 0;
        DB::transaction(function () use ($data, &$changed) {
            $people = User::query()->whereIn('id', array_keys($data['people']))->where('is_superadmin', false)->get();
            foreach ($people as $person) {
                $row = $data['people'][$person->id];
                $list = ! empty($row['custom'])
                    ? array_values(array_intersect(array_map(fn (Permission $p) => $p->value, Permission::cases()), $row['allow'] ?? []))
                    : null;
                if ($list === $person->permissions) {
                    continue;
                }
                $before = implode(', ', array_map(fn (Permission $p) => $p->label(), $person->permissionList())) ?: 'nothing extra';
                $person->forceFill(['permissions' => $list])->save();
                $after = implode(', ', array_map(fn (Permission $p) => $p->label(), $person->permissionList())) ?: 'nothing extra';
                Activity::log('permissions.updated', "Permissions of {$person->name}: {$before} -> {$after}".($list === null ? ' (role defaults)' : ''), $person, label: $person->name);
                $changed++;
            }
        });

        return $this->done($changed ? "Permissions saved for {$changed} ".str('person')->plural($changed).'.' : 'Nothing changed.');
    }
}
