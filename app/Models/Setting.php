<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Setting extends Model
{
    use RecordsActivity;

    protected $fillable = ['key', 'value'];

    protected function activityName(): string
    {
        return 'setting';
    }

    protected function activityLabel(): string
    {
        return (string) $this->key;
    }

    protected function activityDescription(string $event, array $changes): ?string
    {
        if (($event === 'created' && blank($this->value)) || $this->key === 'push_vapid') {
            return null;
        }

        return 'Changed setting '.$this->key.($event === 'created' ? ' to '.Str::limit((string) $this->value, 80) : '');
    }
}
