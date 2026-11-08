<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Sanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The activity report: everything every account did, newest first. Administrators only. */
class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'user' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'in:'.implode(',', array_keys(ActivityLog::GROUPS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $query = ActivityLog::query()
            ->when($data['user'] ?? null, fn ($q, $id) => $q->where(fn ($w) => $w->where('user_id', $id)->orWhere('impersonator_id', $id)))
            ->inGroup($data['type'] ?? null)
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->when(trim((string) ($data['q'] ?? '')), fn ($q, $t) => $q->where(fn ($w) => $w->where('description', 'like', "%{$t}%")->orWhere('subject_label', 'like', "%{$t}%")))
            ->with(['user:id,name,designation,role', 'impersonator:id,name'])
            ->latest('id');

        if ($request->query('export') === 'csv') {
            return $this->export($query);
        }

        return view('activity.index', [
            'logs' => $query->paginate(50)->withQueryString(),
            'people' => User::orderBy('name')->pluck('name', 'id'),
            'groups' => collect(ActivityLog::GROUPS)->map(fn ($g) => $g[0]),
        ]);
    }

    private function export($query): StreamedResponse
    {
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['When', 'Who', 'Viewing as', 'Action', 'What', 'Changes', 'IP']);
            $query->chunk(1000, function ($logs) use ($out) {
                foreach ($logs as $log) {
                    $changes = collect($log->changes ?? [])->map(fn ($c) => $c['field'].': '.($c['old'] ?? '-').' -> '.$c['new'])->implode('; ');
                    $row = [
                        dhaka_time($log->created_at), $log->impersonator?->name ?? $log->user?->name ?? 'System',
                        $log->impersonator ? $log->user?->name : '', $log->action, $log->description, $changes, $log->ip,
                    ];
                    fputcsv($out, array_map(fn ($v) => Sanitizer::csvCell((string) $v), $row));
                }
            });
            fclose($out);
        }, 'activity-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
