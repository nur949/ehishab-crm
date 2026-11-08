<?php

namespace App\Http\Controllers;

use App\Support\Sanitizer;
use App\Support\Uploader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * One controller for every resource declared in config/admin.php.
 */
class ResourceController extends Controller
{
    protected function resource(string $key): array
    {
        $res = config("admin.resources.$key");
        abort_unless($res, 404);
        // A list can need a permission of its own on top of the office pages.
        abort_if(isset($res['can']) && Gate::denies($res['can']), 403);

        return $res + ['key' => $key];
    }

    protected function newModel(array $res): Model
    {
        return new $res['model'];
    }

    public function index(Request $request, string $resource)
    {
        $res = $this->resource($resource);
        if (isset($res['home'])) {
            return redirect()->route($res['home']);
        }
        $query = $this->newModel($res)->newQuery()->with($res['with'] ?? []);

        foreach ($res['columns'] as $col) {
            if (($col['type'] ?? null) === 'relation') {
                $query->with($col['relation']);
            }
            if (($col['type'] ?? null) === 'count') {
                $query->withCount($col['relation']);
            }
        }

        if ($q = trim((string) $request->get('q'))) {
            $query->where(function ($w) use ($res, $q) {
                foreach ($res['search'] ?? [] as $field) {
                    $w->orWhere($field, 'like', "%{$q}%");
                }
            });
        }

        $filterOptions = null;
        if ($f = $res['filter'] ?? null) {
            $relModel = $res['fields'][$f]['model'];
            $filterOptions = $relModel::orderBy($res['fields'][$f]['display'])->pluck($res['fields'][$f]['display'], 'id');
            if ($request->filled('filter')) {
                $query->where($f, $request->get('filter'));
            }
        }
        if ($fs = $res['filter_select'] ?? null) {
            $filterOptions = collect($fs[1]);
            if ($request->filled('filter')) {
                $query->where($fs[0], $request->get('filter'));
            }
        }

        [$orderCol, $orderDir] = $res['order'] ?? ['id', 'desc'];
        $query->orderBy($orderCol, $orderDir)->orderByDesc('id');

        if ($request->get('export') && ($res['export'] ?? false)) {
            return $this->export($res, $query->get());
        }

        $items = $query->paginate($res['per_page'] ?? 20)->withQueryString();

        return view('resource.index', compact('res', 'items', 'filterOptions'));
    }

    public function create(string $resource)
    {
        $res = $this->resource($resource);
        abort_if($res['no_create'] ?? false, 404);
        $item = $this->newModel($res);
        foreach ($res['fields'] as $name => $field) {
            if (array_key_exists('default', $field)) {
                $item->{$name} = $field['default'];
            }
            if (! empty($field['default_now'])) {
                $item->{$name} = now();
            }
        }

        return view('resource.form', compact('res', 'item'));
    }

    public function store(Request $request, string $resource)
    {
        $res = $this->resource($resource);
        abort_if($res['no_create'] ?? false, 404);
        $item = $this->newModel($res);
        $this->save($request, $res, $item);

        return $this->done($res['singular'].' created.', isset($res['home']) ? route($res['home']) : route('resource.edit', [$resource, $item->id]));
    }

    public function edit(string $resource, int $id)
    {
        $res = $this->resource($resource);
        $item = $this->newModel($res)->findOrFail($id);

        return view('resource.form', compact('res', 'item'));
    }

    public function update(Request $request, string $resource, int $id)
    {
        $res = $this->resource($resource);
        $item = $this->newModel($res)->findOrFail($id);
        $this->save($request, $res, $item);

        return $this->done($res['singular'].' saved.', isset($res['home']) ? route($res['home']) : null);
    }

    public function destroy(string $resource, int $id)
    {
        $res = $this->resource($resource);
        $item = $this->newModel($res)->findOrFail($id);
        if (($p = $res['protect_delete'] ?? null) && $item->{$p}) {
            return $this->failed('This item is protected. Switch it off instead of deleting.');
        }
        foreach ($res['keep_if_has'] ?? [] as $relation) {
            if ($item->{$relation}()->exists()) {
                return $this->failed('This has history, so it stays. Switch it off instead of deleting.');
            }
        }
        foreach ($res['fields'] as $name => $field) {
            if (in_array($field['type'], ['image', 'file', 'video'])) {
                Uploader::delete($item->{$name});
            }
        }
        $item->delete();
        $this->flushCaches();

        return $this->done($res['singular'].' deleted.', route('resource.index', $resource));
    }

    public function toggle(Request $request, string $resource, int $id)
    {
        $res = $this->resource($resource);
        $field = $request->get('field', 'is_active');
        abort_unless(($res['fields'][$field]['type'] ?? null) === 'toggle', 422);
        $item = $this->newModel($res)->findOrFail($id);
        $item->{$field} = ! $item->{$field};
        $item->save();

        return response()->json(['value' => (bool) $item->{$field}]);
    }

    protected function save(Request $request, array $res, Model $item): void
    {
        $rules = [];
        foreach ($res['fields'] as $name => $field) {
            $rule = $field['rules'] ?? 'nullable';
            if ($field['type'] === 'image' && ! str_contains($rule, 'image')) {
                $rule = str_replace('required_without:id', $item->exists ? 'nullable' : 'required', $rule).'|image|mimes:jpg,jpeg,png,gif,webp|max:8192';
                $rules[$name] = $rule;

                continue;
            }
            if ($field['type'] === 'video') {
                $rules[$name] = 'nullable|file|mimes:'.implode(',', Uploader::VIDEO_EXT).'|max:61440';

                continue;
            }
            if ($field['type'] === 'file') {
                $rules[$name] = 'nullable|file|mimes:'.implode(',', Uploader::DOC_EXT).'|max:51200';

                continue;
            }
            if ($field['type'] === 'gallery') {
                $rules['gallery'] = 'nullable|array|max:20';
                $rules['gallery.*'] = 'image|mimes:jpg,jpeg,png,gif,webp|max:8192';

                continue;
            }
            if ($field['type'] === 'months') {
                $rules[$name] = 'nullable|array';
                $rules[$name.'.*'] = 'integer|between:1,12';

                continue;
            }
            if ($field['type'] === 'decimal') {
                $rules[$name] = $field['rules'] ?? 'nullable|numeric|min:0';

                continue;
            }
            if (in_array($field['type'], ['toggle', 'gallery', 'list', 'keyvalue'])) {
                continue;
            }
            if ($field['type'] === 'slug') {
                $rules[$name] = 'nullable|max:200|regex:/^[a-z0-9\-]*$/';

                continue;
            }
            if ($field['type'] === 'select') {
                $rules[$name] = [$rule, Rule::in(array_map('strval', array_keys($field['options'])))];

                continue;
            }
            if ($field['type'] === 'code_upper') {
                $request->merge([$name => strtoupper(trim((string) $request->input($name)))]);
                $rule .= '|unique:'.$item->getTable().','.$name.($item->exists ? ','.$item->id : '');
            }
            // {id} in a rule is the record being edited (unique:suppliers,name,{id}).
            $rules[$name] = str_replace('{id}', $item->exists ? (string) $item->id : 'NULL', $rule);
        }
        $request->validate($rules);

        foreach ($res['fields'] as $name => $field) {
            if (($lock = $field['lock'] ?? null) && $item->exists && $item->{$lock}) {
                continue;
            }
            switch ($field['type']) {
                case 'toggle':
                    $item->{$name} = $request->boolean($name);
                    break;
                case 'image':
                case 'file':
                case 'video':
                    if ($request->hasFile($name)) {
                        Uploader::delete($item->{$name});
                        $item->{$name} = Uploader::store($request->file($name), $res['key']);
                    } elseif ($request->boolean("remove_$name")) {
                        Uploader::delete($item->{$name});
                        $item->{$name} = null;
                    }
                    break;
                case 'gallery':
                    break;
                case 'list':
                    $lines = preg_split('/\r\n|\r|\n/', (string) $request->input($name));
                    $item->{$name} = array_values(array_filter(array_map(fn ($l) => clean_dashes(trim($l)), $lines), 'strlen'));
                    break;
                case 'keyvalue':
                    $keys = $request->input("{$name}_keys", []);
                    $vals = $request->input("{$name}_values", []);
                    $pairs = [];
                    foreach ($keys as $i => $k) {
                        if (trim((string) $k) !== '') {
                            $pairs[] = ['label' => clean_dashes(trim($k)), 'value' => clean_dashes(trim((string) ($vals[$i] ?? '')))];
                        }
                    }
                    $item->{$name} = $pairs;
                    break;
                case 'slug':
                    $slug = Str::slug($request->input($name) ?: $request->input($field['source']));
                    $item->{$name} = $this->uniqueSlug($item, $name, $slug ?: Str::random(6), isset($field['scope']) ? [$field['scope'] => $request->input($field['scope']) ?? $item->{$field['scope']}] : []);
                    break;
                case 'belongs':
                    $val = $request->input($name) ?: null;
                    if (! empty($field['self']) && $item->exists && (int) $val === $item->id) {
                        $val = null;
                    }
                    $item->{$name} = $val;
                    break;
                case 'number':
                    $item->{$name} = $request->input($name) === null
                        ? (! empty($field['nullable']) ? null : ($field['default'] ?? 0))
                        : (int) $request->input($name);
                    break;
                case 'decimal':
                    $item->{$name} = $request->filled($name) ? round((float) $request->input($name), 2) : null;
                    break;
                case 'months':
                    $item->{$name} = collect($request->input($name, []))->map(fn ($m) => (int) $m)->unique()->sort()->values()->all();
                    break;
                case 'money':
                    $item->{$name} = $request->filled($name) ? round((float) $request->input($name), 2) : null;
                    break;
                case 'code_upper':
                    $item->{$name} = strtoupper(trim((string) $request->input($name)));
                    break;
                case 'richtext':
                    $item->{$name} = $request->filled($name) ? Sanitizer::html(clean_dashes($request->input($name))) : null;
                    break;
                case 'url':
                    $url = trim((string) $request->input($name));
                    $item->{$name} = preg_match('#^https?://#i', $url) ? $url : null;
                    break;
                case 'textarea':
                case 'text':
                    $item->{$name} = $request->filled($name) ? clean_dashes($request->input($name)) : null;
                    break;
                default:
                    $item->{$name} = $request->input($name);
            }
        }

        $item->save();

        $this->flushCaches();
    }

    protected function flushCaches(): void
    {
        foreach (['site_settings'] as $key) {
            Cache::forget($key);
        }
    }

    protected function uniqueSlug(Model $item, string $column, string $slug, array $scope = []): string
    {
        $base = $slug;
        $i = 2;
        while ($item->newQuery()->where($column, $slug)->where($scope)->when($item->exists, fn ($q) => $q->where('id', '!=', $item->id))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    protected function plainValue($value): string
    {
        return match (true) {
            $value instanceof \BackedEnum => method_exists($value, 'label') ? $value->label() : (string) $value->value,
            $value instanceof Model => (string) ($value->name ?? $value->reference ?? $value->title ?? $value->getKey()),
            is_array($value) => implode(', ', $value),
            default => (string) $value,
        };
    }

    protected function export(array $res, $rows)
    {
        $cols = array_keys($res['columns']);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $cols);
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($c) => Sanitizer::csvCell($this->plainValue($row->{$c})), $cols));
        }
        rewind($out);
        $csv = stream_get_contents($out);

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$res['key'].'-'.now()->format('Y-m-d').'.csv"',
        ]);
    }
}
