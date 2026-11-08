<?php

namespace App\Models\Concerns;

use App\Support\Activity;

/**
 * Writes an activity line when the model is created, changed or deleted.
 *
 * A model names itself (activityName, also the action prefix such as
 * "sale"), labels the record (activityLabel), and may list fields to leave
 * out (activityIgnore) or return its own sentence from activityDescription;
 * returning null from activityDescription skips the line.
 */
trait RecordsActivity
{
    public static function bootRecordsActivity(): void
    {
        static::created(fn ($model) => $model->recordActivity('created'));
        static::updated(fn ($model) => $model->recordActivity('updated'));
        static::deleted(fn ($model) => $model->recordActivity('deleted'));
    }

    protected function recordActivity(string $event): void
    {
        $changes = $event === 'updated' ? Activity::diff($this, $this->activityIgnore()) : [];
        if ($event === 'updated' && ! $changes) {
            return;
        }

        $description = $this->activityDescription($event, $changes);
        if ($description === null) {
            return;
        }

        $label = $this->activityLabel();
        Activity::log($this->activityName().'.'.$event, $description, $this, $changes, $label);
    }

    protected function activityIgnore(): array
    {
        return [];
    }

    protected function activityDescription(string $event, array $changes): ?string
    {
        $verb = ['created' => 'Added', 'updated' => 'Edited', 'deleted' => 'Deleted'][$event];

        return $verb.' '.$this->activityNoun().' '.$this->activityLabel();
    }

    protected function activityNoun(): string
    {
        return $this->activityName();
    }

    abstract protected function activityName(): string;

    abstract protected function activityLabel(): string;
}
