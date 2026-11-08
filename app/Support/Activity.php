<?php

namespace App\Support;

use App\Http\Controllers\ImpersonationController;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes the activity report. Every line carries the signed-in person, the
 * administrator behind a "Sign in as", the IP and a readable description.
 * Passwords, tokens and NID numbers are never written, only that they changed.
 */
class Activity
{
    /** Switched off for bulk jobs such as the sheet import. */
    public static bool $enabled = true;

    private const SECRET_FIELDS = ['password', 'remember_token', 'nid_number'];

    private const NAMES = [
        'sold_by' => 'Sold by', 'engineer_id' => 'Engineer', 'received_by' => 'Received by', 'reviewed_by' => 'Reviewed by',
        'user_id' => 'Engineer', 'customer_id' => 'Client', 'deal_id' => 'Sale', 'nid_number' => 'NID number',
        'nid_received' => 'NID received', 'is_active' => 'Can sign in', 'bkash_number' => 'bKash number',
        'maintenance_fee' => 'Maintenance charge', 'billing_cycle' => 'Charged every', 'software_price' => 'Software price',
        'install_note' => 'Install note', 'installed_at' => 'Installed on', 'approved_amount' => 'Approved amount',
        'paid_on' => 'Paid on', 'paid_method' => 'Paid by', 'paid_reference' => 'TrxID', 'spent_on' => 'Date spent',
        'requirement_text' => 'Requirement text', 'logo_received' => 'Logo received', 'card_received' => 'Visiting card received',
    ];

    public static function log(string $action, string $description, ?Model $subject = null, array $changes = [], ?string $label = null, ?User $actor = null): void
    {
        if (! self::$enabled) {
            return;
        }

        try {
            $request = app()->bound('request') ? request() : null;
            $hasSession = $request && $request->hasSession();
            $actor ??= auth()->user();

            ActivityLog::create([
                'user_id' => $actor?->getKey(),
                'impersonator_id' => $hasSession ? $request->session()->get(ImpersonationController::SESSION_KEY) : null,
                'action' => $action,
                'subject_type' => $subject ? Str::snake(class_basename($subject)) : null,
                'subject_id' => $subject?->getKey(),
                'subject_label' => $label !== null ? Str::limit($label, 185) : null,
                'description' => Str::limit($description, 495),
                'changes' => $changes ?: null,
                'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
            ]);
        } catch (Throwable $e) {
            // The report must never stop real work; the failure still goes to the log.
            report($e);
        }
    }

    /**
     * Readable list of what changed on a model: [['field' => 'Status', 'old' => 'Pending', 'new' => 'Scheduled'], ...].
     *
     * @param  list<string>  $ignore
     */
    public static function diff(Model $model, array $ignore = []): array
    {
        $ignore = array_merge(['updated_at', 'created_at', 'deleted_at', 'last_login_at', 'email_verified_at'], $ignore);
        $rows = [];

        foreach (array_keys($model->getChanges()) as $field) {
            if (in_array($field, $ignore, true)) {
                continue;
            }
            $name = self::NAMES[$field] ?? Str::ucfirst(str_replace('_', ' ', $field));
            if (in_array($field, self::SECRET_FIELDS, true)) {
                $rows[] = ['field' => $name, 'old' => null, 'new' => 'changed'];

                continue;
            }
            $old = self::readable($field, $model->getOriginal($field));
            $new = self::readable($field, $model->getAttribute($field));
            if ($old !== $new) {
                $rows[] = ['field' => $name, 'old' => $old, 'new' => $new];
            }
        }

        return $rows;
    }

    public static function readable(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }
        if ($value instanceof BackedEnum) {
            return method_exists($value, 'label') ? $value->label() : (string) $value->value;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i:s') === '00:00:00' ? $value->format('d M Y') : $value->format('d M Y, h:i A');
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (in_array($field, ['sold_by', 'engineer_id', 'received_by', 'reviewed_by', 'user_id'], true)) {
            return self::userName($value);
        }
        if ($field === 'customer_id') {
            return self::customerName($value) ?? '#'.$value;
        }
        if ($field === 'deal_id') {
            return self::dealRef($value) ?? '#'.$value;
        }
        if (is_array($value)) {
            return Str::limit(implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $value)), 200);
        }
        if (is_numeric($value) && preg_match('/(price|fee|total|amount|discount)$/', $field)) {
            return money($value);
        }

        return Str::limit((string) $value, 200);
    }

    public static function userName(mixed $id): string
    {
        static $names = [];

        return $names[$id] ??= (string) (User::whereKey($id)->value('name') ?? '#'.$id);
    }

    public static function customerName(mixed $id): ?string
    {
        $c = Customer::withTrashed()->whereKey($id)->first(['business_name', 'owner_name']);

        return $c ? ($c->business_name ?: $c->owner_name) : null;
    }

    public static function dealRef(mixed $id): ?string
    {
        return Deal::withTrashed()->whereKey($id)->value('reference');
    }
}
