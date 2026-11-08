<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Where devices are bought from. */
class Supplier extends Model
{
    use RecordsActivity;

    protected $fillable = ['name', 'phone', 'address', 'note', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(SupplierPurchase::class);
    }

    public function challans(): HasMany
    {
        return $this->hasMany(DeviceChallan::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('name');
    }

    protected function activityName(): string
    {
        return 'supplier';
    }

    protected function activityLabel(): string
    {
        return (string) $this->name;
    }
}
