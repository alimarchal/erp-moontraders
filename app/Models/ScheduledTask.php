<?php

namespace App\Models;

use App\Support\DayEnd\TaskCatalog;
use Database\Factories\ScheduledTaskFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One job of Settings → Day-end run: either a step of the nightly day-end run (mode day_end,
 * done in sort_order one after another) or a job that runs alone at its own time (own_time).
 * What it runs is a key of {@see TaskCatalog}, never a command line.
 *
 * @property array<string, mixed>|null $options
 */
class ScheduledTask extends Model
{
    /** @use HasFactory<ScheduledTaskFactory> */
    use HasFactory;

    public const MODE_DAY_END = 'day_end';

    public const MODE_OWN_TIME = 'own_time';

    protected $fillable = [
        'catalog_key', 'mode', 'run_time', 'options', 'supplier_id', 'is_enabled', 'is_system',
        'sort_order', 'notes', 'last_scheduled_for', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_enabled' => 'boolean',
            'is_system' => 'boolean',
            'last_scheduled_for' => 'date',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ScheduledTaskRun::class);
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(ScheduledTaskRun::class)->latestOfMany();
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @param  Builder<ScheduledTask>  $query
     */
    public function scopeDayEnd(Builder $query): void
    {
        $query->where('mode', self::MODE_DAY_END)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @param  Builder<ScheduledTask>  $query
     */
    public function scopeOwnTime(Builder $query): void
    {
        $query->where('mode', self::MODE_OWN_TIME)->orderBy('run_time')->orderBy('id');
    }

    /**
     * Tasks a user limited to some companies may see: only jobs that can be limited to one
     * company, and of those the shared ones and the ones of their companies. Null: every task.
     *
     * @param  Builder<ScheduledTask>  $query
     * @param  list<int>|int|null  $supplierIds
     */
    public function scopeVisibleToSupplier(Builder $query, array|int|null $supplierIds): void
    {
        if ($supplierIds === null) {
            return;
        }

        $companyScopedKeys = collect(TaskCatalog::TASKS)->filter(fn (array $task) => $task['company_scoped'])->keys()->all();

        $query->whereIn('catalog_key', $companyScopedKeys)
            ->where(fn (Builder $q) => $q->whereNull('supplier_id')->orWhereIn('supplier_id', (array) $supplierIds));
    }

    /**
     * @return array{command: string, name: string, urdu: string, description: string, company_scoped: bool, timeout: int, fields: array<string, array<string, mixed>>}
     */
    public function definition(): array
    {
        return TaskCatalog::get($this->catalog_key);
    }

    public function name(): string
    {
        return $this->definition()['name'];
    }

    /**
     * Stored options merged over the catalog defaults, so a field added to the catalog later
     * still has a value on an older row.
     *
     * @return array<string, mixed>
     */
    public function effectiveOptions(): array
    {
        return TaskCatalog::clean($this->catalog_key, $this->options ?? [], manual: false);
    }

    public function commandLine(): string
    {
        return TaskCatalog::commandLine(
            $this->catalog_key,
            TaskCatalog::parameters($this->catalog_key, $this->effectiveOptions(), $this->supplier_id),
        );
    }
}
