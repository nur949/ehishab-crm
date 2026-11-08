<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\Sanitizer;
use App\Support\Uploader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SettingController extends Controller
{
    /** Flatten a group's fields, including section-based groups. */
    protected function fields(array $group): array
    {
        if (isset($group['fields'])) {
            return $group['fields'];
        }

        return collect($group['sections'] ?? [])->flatMap(fn ($s) => $s['fields'])->all();
    }

    public function edit(string $group = 'general')
    {
        $groups = config('settings');
        abort_unless(isset($groups[$group]), 404);

        return view('settings.edit', [
            'groups' => $groups,
            'current' => $group,
            'group' => $groups[$group],
            'values' => Setting::pluck('value', 'key'),
        ]);
    }

    public function update(Request $request, string $group)
    {
        $groups = config('settings');
        abort_unless(isset($groups[$group]), 404);
        $fields = $this->fields($groups[$group]);

        $rules = [];
        foreach ($fields as $key => $f) {
            $rules[$key] = match ($f['type']) {
                'image' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:8192',
                'video' => 'nullable|file|mimes:mp4,webm|max:61440',
                'email' => 'nullable|email',
                'url' => 'nullable|url:http,https',
                'code' => 'nullable|string|max:20000',
                'number' => 'nullable|numeric',
                default => 'nullable',
            };
        }
        $request->validate($rules);

        foreach ($fields as $key => $f) {
            $current = Setting::firstOrNew(['key' => $key]);
            switch ($f['type']) {
                case 'image':
                case 'video':
                    if ($request->hasFile($key)) {
                        Uploader::delete($current->value);
                        $current->value = Uploader::store($request->file($key), 'settings');
                    } elseif ($request->boolean("remove_$key")) {
                        Uploader::delete($current->value);
                        $current->value = null;
                    } else {
                        continue 2;
                    }
                    break;
                case 'toggle':
                    $current->value = $request->boolean($key) ? '1' : '0';
                    break;
                case 'code':
                    // Raw scripts can run on every page: only full administrators may change them.
                    if (! $request->user()?->is_superadmin) {
                        continue 2;
                    }
                    $current->value = $request->input($key);
                    break;
                case 'richtext':
                    $current->value = $request->filled($key) ? Sanitizer::html(clean_dashes((string) $request->input($key))) : null;
                    break;
                case 'keyvalue':
                    $pairs = [];
                    foreach ((array) $request->input("{$key}_keys", []) as $i => $label) {
                        if (trim((string) $label) !== '') {
                            $pairs[] = ['label' => clean_dashes(trim((string) $label)), 'value' => clean_dashes(trim((string) ($request->input("{$key}_values")[$i] ?? '')))];
                        }
                    }
                    $current->value = $pairs ? json_encode($pairs, JSON_UNESCAPED_UNICODE) : null;
                    break;
                default:
                    $current->value = $request->filled($key) ? clean_dashes(trim((string) $request->input($key))) : null;
            }
            $current->save();
        }

        Cache::forget('site_settings');

        return $this->done($groups[$group]['title'].' settings saved.');
    }
}
