<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use Illuminate\Database\Eloquent\Model;

class ExpenseItem extends Model
{
    protected $fillable = ['category', 'amount', 'note'];

    protected function casts(): array
    {
        return ['category' => ExpenseCategory::class, 'amount' => 'decimal:2'];
    }
}
