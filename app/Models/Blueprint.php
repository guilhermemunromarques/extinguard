<?php

namespace App\Models;

use Database\Factories\BlueprintFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable(['floor_id', 'name', 'file_type', 'width', 'height', 'version'])]
class Blueprint extends Model implements HasMedia
{
    /** @use HasFactory<BlueprintFactory> */
    use HasFactory, InteractsWithMedia, LogsActivity;

    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Blueprint $blueprint): void {
            $blueprint->uuid ??= (string) Str::uuid();
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('dominio')
            ->logOnly(['floor_id', 'name', 'file_type', 'width', 'height', 'version'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => 'Planta criada',
                'updated' => 'Planta atualizada',
                'deleted' => 'Planta excluída',
                default => "Planta {$eventName}",
            });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('blueprint')->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void {}

    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }
}
