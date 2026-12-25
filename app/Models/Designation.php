<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Designation list. Employees also keep the name as text for older pages and prints; a rename updates it. */
class Designation extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    protected static function booted(): void
    {
        static::updated(function (self $record) {
            if ($record->wasChanged('name')) {
                Employee::withTrashed()->where('designation_id', $record->id)->update(['designation' => $record->name]);
            }
        });
    }
}
