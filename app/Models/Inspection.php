<?php

namespace App\Models;

use App\Notifications\InspectionChangedNotification;
use Database\Factories\InspectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable(['uuid', 'extinguisher_id', 'inspector_id', 'inspection_date', 'status', 'notes'])]
class Inspection extends Model implements HasMedia
{
    /** @use HasFactory<InspectionFactory> */
    use HasFactory, InteractsWithMedia, LogsActivity;

    protected static function booted(): void
    {
        static::creating(function (Inspection $inspection): void {
            $inspection->uuid ??= (string) Str::uuid();
        });

        static::created(function (Inspection $inspection): void {
            $inspection->notifyAdministrators('criada');
        });

        static::updated(function (Inspection $inspection): void {
            $inspection->notifyAdministrators('atualizada');
        });
    }

    private function notifyAdministrators(string $event): void
    {
        $this->loadMissing('extinguisher');

        User::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'Administrator')->where('guard_name', 'web'))
            ->where('is_active', true)
            ->get()
            ->each(fn (User $administrator) => $administrator->notify(new InspectionChangedNotification($this, $event)));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('inspecoes')
            ->logOnly(['extinguisher_id', 'inspector_id', 'inspection_date', 'notes'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => 'Inspeção criada',
                'updated' => 'Inspeção atualizada',
                default => "Inspeção {$eventName}",
            });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('inspection-photos');
    }

    public function registerMediaConversions(?Media $media = null): void {}

    protected function casts(): array
    {
        return [
            'inspection_date' => 'date',
        ];
    }

    public function extinguisher(): BelongsTo
    {
        return $this->belongsTo(Extinguisher::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InspectionItem::class);
    }
}
