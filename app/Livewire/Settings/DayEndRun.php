<?php

namespace App\Livewire\Settings;

use App\Jobs\RunDayEndJobs;
use App\Models\AppSetting;
use App\Models\ScheduledTask;
use App\Models\ScheduledTaskRun;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DayEnd\DayEndRunner;
use App\Support\DayEnd\DayEndAccess;
use App\Support\DayEnd\TaskCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Settings → Day-end run: the nightly jobs and the jobs at their own time, their settings, Run
 * now and the history of every run.
 *
 * Who sees what ({@see DayEndAccess}): every button has its own permission (view, run a job,
 * run the whole day-end, change, add, delete, all companies). Super admins pass every check;
 * nobody else has any of them until given. A user without all companies only sees the jobs that
 * can be limited to one company, runs them only for the companies ticked for them, changes only
 * those companies' own steps, and only sees those companies' runs. The nightly start time, the
 * order and the shared jobs stay with users who have all companies.
 */
class DayEndRun extends Component
{
    use WithPagination;

    public string $dayEndTime = '23:40';

    public bool $dayEndEnabled = true;

    public bool $stopOnFailure = false;

    /** Task being edited, or 0 for a new one; null when the form is closed. */
    public ?int $editingTaskId = null;

    /** @var array{catalog_key: string, mode: string, run_time: ?string, supplier_id: ?string, is_enabled: bool, notes: ?string, options: array<string, mixed>} */
    public array $form = ['catalog_key' => '', 'mode' => ScheduledTask::MODE_DAY_END, 'run_time' => null, 'supplier_id' => null, 'is_enabled' => true, 'notes' => null, 'options' => []];

    /** Task whose Run now form is open. */
    public ?int $runningTaskId = null;

    /** @var array<string, mixed> */
    public array $runOptions = [];

    public ?string $runSupplierId = null;

    public bool $confirmingDayEnd = false;

    /** The company a Run day-end now is limited to ('' = every company). */
    public ?string $dayEndSupplierId = null;

    public ?int $viewingRunId = null;

    #[Url(as: 'job')]
    public string $historyTask = '';

    #[Url(as: 'status')]
    public string $historyStatus = '';

    #[Url(as: 'on')]
    public string $historyDate = '';

    public function mount(): void
    {
        $this->authorize('day-end-view');

        $this->dayEndTime = DayEndRunner::dayEndTime();
        $this->dayEndEnabled = DayEndRunner::dayEndEnabled();
        $this->stopOnFailure = DayEndRunner::stopOnFailure();
    }

    /**
     * The companies the user may work for; null for every company.
     *
     * @return list<int>|null
     */
    #[Computed]
    public function allowedSupplierIds(): ?array
    {
        /** @var User $user */
        $user = auth()->user();

        return DayEndAccess::allowedSupplierIds($user);
    }

    /**
     * @return Collection<int, ScheduledTask>
     */
    #[Computed]
    public function dayEndTasks(): Collection
    {
        return ScheduledTask::query()->dayEnd()->visibleToSupplier($this->allowedSupplierIds)->with('supplier')->get();
    }

    /**
     * @return Collection<int, ScheduledTask>
     */
    #[Computed]
    public function ownTimeTasks(): Collection
    {
        return ScheduledTask::query()->ownTime()->visibleToSupplier($this->allowedSupplierIds)->with('supplier')->get();
    }

    /**
     * The latest run of each task that the user may see: a user limited to some companies does
     * not see how another company's run of a shared job went.
     *
     * @return Collection<int, ScheduledTaskRun>
     */
    #[Computed]
    public function latestRuns(): Collection
    {
        $ids = $this->runsQuery()->whereNotNull('scheduled_task_id')
            ->selectRaw('MAX(id) as id')->groupBy('scheduled_task_id')->pluck('id');

        return ScheduledTaskRun::whereKey($ids)->get()->keyBy('scheduled_task_id');
    }

    /**
     * @return Collection<int|string, string>
     */
    #[Computed]
    public function suppliers(): Collection
    {
        return Supplier::query()
            ->when($this->allowedSupplierIds !== null, fn (Builder $query) => $query->whereKey($this->allowedSupplierIds))
            ->orderBy('supplier_name')
            ->pluck('supplier_name', 'id');
    }

    /**
     * @return array{alive: bool, last_seen: ?Carbon, next_day_end: ?Carbon, last_batch: Collection<int, ScheduledTaskRun>, active: bool, alert_email: ?string}
     */
    #[Computed]
    public function status(): array
    {
        ScheduledTaskRun::closeAbandoned();

        $heartbeat = Cache::get(DayEndRunner::HEARTBEAT_KEY);
        $lastSeen = $heartbeat ? Carbon::parse($heartbeat) : null;

        $lastBatchId = $this->runsQuery()->whereNotNull('batch')->where('trigger', 'schedule')->latest('id')->value('batch');

        return [
            'alive' => $lastSeen !== null && $lastSeen->gt(now()->subMinutes(3)),
            'last_seen' => $lastSeen,
            'next_day_end' => DayEndRunner::nextDayEnd(),
            'last_batch' => $lastBatchId ? ScheduledTaskRun::where('batch', $lastBatchId)->orderBy('id')->get() : collect(),
            'active' => $this->runsQuery()->whereIn('status', [ScheduledTaskRun::QUEUED, ScheduledTaskRun::RUNNING])->exists(),
            'alert_email' => $this->allowedSupplierIds === null ? config('backup.notifications.mail.to') : null,
        ];
    }

    public function render(): View
    {
        $runs = $this->runsQuery()
            ->with(['supplier', 'triggeredBy'])
            ->when($this->historyTask !== '', fn (Builder $query) => $query->where('catalog_key', $this->historyTask))
            ->when($this->historyStatus !== '', fn (Builder $query) => $query->where('status', $this->historyStatus))
            ->when($this->historyDate !== '' && strtotime($this->historyDate) !== false, fn (Builder $query) => $query->whereDate('created_at', $this->historyDate))
            ->latest('id')
            ->paginate(20);

        return view('livewire.settings.day-end-run', [
            'runs' => $runs,
            'viewingRun' => $this->viewingRunId ? $this->runsQuery()->with(['supplier', 'triggeredBy'])->find($this->viewingRunId) : null,
            'catalog' => TaskCatalog::TASKS,
            'canManageShared' => auth()->user()->can('day-end-manage') && $this->allowedSupplierIds === null,
            'canManageAccess' => auth()->user()->can('manage-day-end-access'),
        ]);
    }

    public function updating(string $name): void
    {
        if (str_starts_with($name, 'history')) {
            $this->resetPage();
        }
    }

    public function saveDayEndSettings(): void
    {
        $this->authorizeShared();

        $this->validate([
            'dayEndTime' => ['required', 'date_format:H:i'],
            'dayEndEnabled' => ['boolean'],
            'stopOnFailure' => ['boolean'],
        ]);

        AppSetting::put('day_end.time', $this->dayEndTime, auth()->id());
        AppSetting::put('day_end.enabled', $this->dayEndEnabled ? '1' : '0', auth()->id());
        AppSetting::put('day_end.stop_on_failure', $this->stopOnFailure ? '1' : '0', auth()->id());

        unset($this->status);
        session()->flash('success', 'Day-end run settings saved. The scheduler uses them from the next minute.');
    }

    public function toggleEnabled(int $taskId): void
    {
        $task = $this->manageableTask($taskId);
        $task->update(['is_enabled' => ! $task->is_enabled, 'updated_by' => auth()->id()]);
        $this->forgetTasks();
    }

    public function move(int $taskId, string $direction): void
    {
        $this->authorizeShared();

        $task = ScheduledTask::query()->dayEnd()->findOrFail($taskId);
        $ordered = ScheduledTask::query()->dayEnd()->get()->values();
        $index = $ordered->search(fn (ScheduledTask $row) => $row->id === $task->id);
        $swapWith = $ordered->get($direction === 'up' ? $index - 1 : $index + 1);

        if ($swapWith === null) {
            return;
        }

        $ordered[$index] = $swapWith;
        $ordered[$direction === 'up' ? $index - 1 : $index + 1] = $task;

        foreach ($ordered as $position => $row) {
            $row->update(['sort_order' => ($position + 1) * 10]);
        }

        $this->forgetTasks();
    }

    public function newTask(string $mode = ScheduledTask::MODE_DAY_END): void
    {
        $this->authorizeAdd();

        $key = $this->allowedSupplierIds === null ? 'snapshot-rebuild' : $this->companyScopedKeys()[0];

        $this->editingTaskId = 0;
        $this->form = [
            'catalog_key' => $key,
            'mode' => $mode === ScheduledTask::MODE_OWN_TIME ? ScheduledTask::MODE_OWN_TIME : ScheduledTask::MODE_DAY_END,
            'run_time' => $mode === ScheduledTask::MODE_OWN_TIME ? '06:00' : null,
            'supplier_id' => $this->allowedSupplierIds ? (string) $this->allowedSupplierIds[0] : null,
            'is_enabled' => true,
            'notes' => null,
            'options' => TaskCatalog::defaults($key),
        ];
        $this->resetValidation();
    }

    /**
     * When a new job's command changes, its fields start from that command's defaults.
     */
    public function updatedFormCatalogKey(string $key): void
    {
        if (TaskCatalog::has($key)) {
            $this->form['options'] = TaskCatalog::defaults($key);

            if (! TaskCatalog::get($key)['company_scoped']) {
                $this->form['supplier_id'] = null;
            }
        }
    }

    public function editTask(int $taskId): void
    {
        $task = $this->manageableTask($taskId);

        $this->editingTaskId = $task->id;
        $this->form = [
            'catalog_key' => $task->catalog_key,
            'mode' => $task->mode,
            'run_time' => $task->run_time,
            'supplier_id' => $task->supplier_id ? (string) $task->supplier_id : null,
            'is_enabled' => $task->is_enabled,
            'notes' => $task->notes,
            'options' => $task->effectiveOptions(),
        ];
        $this->resetValidation();
    }

    public function saveTask(): void
    {
        $isNew = $this->editingTaskId === 0;
        $task = $isNew ? null : $this->manageableTask((int) $this->editingTaskId);

        if ($isNew) {
            $this->authorizeAdd();
        }

        $key = $isNew ? (string) $this->form['catalog_key'] : $task->catalog_key;
        $allowedKeys = $this->allowedSupplierIds === null ? TaskCatalog::keys() : $this->companyScopedKeys();

        $this->validate(array_merge([
            'form.catalog_key' => $isNew ? ['required', Rule::in($allowedKeys)] : ['nullable'],
            'form.mode' => ['required', Rule::in([ScheduledTask::MODE_DAY_END, ScheduledTask::MODE_OWN_TIME])],
            'form.run_time' => [Rule::requiredIf($this->form['mode'] === ScheduledTask::MODE_OWN_TIME), 'nullable', 'date_format:H:i'],
            'form.supplier_id' => $this->allowedSupplierIds === null || ($task?->is_system ?? false)
                ? ['nullable', Rule::exists('suppliers', 'id')]
                : ['required', Rule::in($this->allowedSupplierIds)],
            'form.is_enabled' => ['boolean'],
            'form.notes' => ['nullable', 'string', 'max:500'],
        ], TaskCatalog::has($key) ? TaskCatalog::rules($key, 'form.options.', manual: false) : []), [], [
            'form.run_time' => 'time',
            'form.supplier_id' => 'company',
        ]);

        $definition = TaskCatalog::get($key);
        $supplierId = $definition['company_scoped'] && filled($this->form['supplier_id']) ? (int) $this->form['supplier_id'] : null;

        // A job carried over from the old schedule keeps where and for whom it runs.
        $attributes = [
            'options' => TaskCatalog::clean($key, $this->form['options'] ?? [], manual: false),
            'is_enabled' => (bool) $this->form['is_enabled'],
            'notes' => $this->form['notes'] ?: null,
            'run_time' => $this->form['mode'] === ScheduledTask::MODE_OWN_TIME ? $this->form['run_time'] : null,
            'updated_by' => auth()->id(),
        ];

        if ($isNew) {
            ScheduledTask::create($attributes + [
                'catalog_key' => $key,
                'mode' => $this->form['mode'],
                'supplier_id' => $supplierId,
                'is_system' => false,
                'sort_order' => (int) ScheduledTask::where('mode', $this->form['mode'])->max('sort_order') + 10,
                'created_by' => auth()->id(),
            ]);
        } else {
            $task->update($attributes + ($task->is_system ? [] : ['supplier_id' => $supplierId]));
        }

        $this->editingTaskId = null;
        $this->forgetTasks();
        session()->flash('success', $isNew ? 'Job added.' : 'Job saved.');
    }

    public function deleteTask(int $taskId): void
    {
        $this->authorize('day-end-delete-step');
        $task = $this->taskInScope($taskId);

        abort_if($task->is_system, 403, 'A job carried over from the old schedule can be switched off, not deleted.');

        $task->delete();
        $this->forgetTasks();
        session()->flash('success', 'Job deleted. Its run history is kept.');
    }

    public function openRun(int $taskId): void
    {
        $task = $this->runnableTask($taskId);

        $this->runningTaskId = $task->id;
        $this->runOptions = TaskCatalog::clean($task->catalog_key, $task->effectiveOptions(), manual: true);
        $this->runSupplierId = $task->supplier_id ? (string) $task->supplier_id : ($this->allowedSupplierIds ? (string) $this->allowedSupplierIds[0] : null);
        $this->resetValidation();
    }

    public function runTask(DayEndRunner $runner): void
    {
        $task = $this->runnableTask((int) $this->runningTaskId);

        $this->validate(array_merge(
            ['runSupplierId' => $this->allowedSupplierIds === null || ! $task->definition()['company_scoped']
                ? ['nullable', Rule::exists('suppliers', 'id')]
                : ['required', Rule::in($this->allowedSupplierIds)]],
            TaskCatalog::rules($task->catalog_key, 'runOptions.', manual: true),
        ), [], ['runSupplierId' => 'company']);

        if (filled($this->runOptions['start_date'] ?? null) && filled($this->runOptions['end_date'] ?? null) && $this->runOptions['start_date'] > $this->runOptions['end_date']) {
            $this->addError('runOptions.end_date', 'The To date must be on or after the From date.');

            return;
        }

        $supplierId = filled($this->runSupplierId) ? (int) $this->runSupplierId : null;

        // A company's own step only ever runs for that company.
        if ($task->supplier_id !== null) {
            $supplierId = $task->supplier_id;
        }
        $run = $runner->queue($task, 'manual', auth()->user(), $supplierId, $this->runOptions);

        RunDayEndJobs::dispatchAfterResponse([$run->id]);

        $this->runningTaskId = null;
        $this->forgetTasks();
        session()->flash('success', "{$task->name()} started. Its result appears below as soon as it finishes.");
    }

    public function confirmDayEnd(): void
    {
        $this->authorize('day-end-run-all');

        $this->dayEndSupplierId = $this->allowedSupplierIds ? (string) $this->allowedSupplierIds[0] : '';
        $this->confirmingDayEnd = true;
    }

    public function runDayEnd(DayEndRunner $runner): void
    {
        $this->authorize('day-end-run-all');

        $this->validate(['dayEndSupplierId' => $this->allowedSupplierIds === null
            ? ['nullable', Rule::exists('suppliers', 'id')]
            : ['required', Rule::in($this->allowedSupplierIds)]], [], ['dayEndSupplierId' => 'company']);

        // Any company's day-end run counts, also one this user cannot see in the history.
        if (ScheduledTaskRun::query()->whereNotNull('batch')->whereIn('status', [ScheduledTaskRun::QUEUED, ScheduledTaskRun::RUNNING])->exists()) {
            $this->confirmingDayEnd = false;
            session()->flash('error', 'A day-end run is still going. Wait for it to finish.');

            return;
        }

        $runs = $runner->queueDayEnd('manual', auth()->user(), filled($this->dayEndSupplierId) ? (int) $this->dayEndSupplierId : null);

        if ($runs->isEmpty()) {
            $this->confirmingDayEnd = false;
            session()->flash('error', 'No day-end step is switched on.');

            return;
        }

        RunDayEndJobs::dispatchAfterResponse($runs->pluck('id')->all(), DayEndRunner::stopOnFailure());

        $this->confirmingDayEnd = false;
        $this->forgetTasks();
        session()->flash('success', "Day-end run started: {$runs->count()} step(s), one after another.");
    }

    public function viewRun(int $runId): void
    {
        $this->viewingRunId = $this->runsQuery()->findOrFail($runId)->id;
    }

    public function closeModals(): void
    {
        $this->editingTaskId = null;
        $this->runningTaskId = null;
        $this->viewingRunId = null;
        $this->confirmingDayEnd = false;
    }

    /**
     * @return Builder<ScheduledTaskRun>
     */
    private function runsQuery(): Builder
    {
        return ScheduledTaskRun::query()->when($this->allowedSupplierIds !== null, fn (Builder $query) => $query->whereIn('supplier_id', $this->allowedSupplierIds));
    }

    private function manageableTask(int $taskId): ScheduledTask
    {
        $this->authorize('day-end-manage');

        return $this->taskInScope($taskId);
    }

    /**
     * A task the user may change: any task with all companies, otherwise only the own steps of
     * the companies ticked for them.
     */
    private function taskInScope(int $taskId): ScheduledTask
    {
        $task = ScheduledTask::query()->visibleToSupplier($this->allowedSupplierIds)->findOrFail($taskId);

        abort_if($this->allowedSupplierIds !== null && ! in_array((int) $task->supplier_id, $this->allowedSupplierIds, true), 403, 'Shared jobs are changed by a user with all companies.');

        return $task;
    }

    private function runnableTask(int $taskId): ScheduledTask
    {
        $this->authorize('day-end-run');

        return ScheduledTask::query()->visibleToSupplier($this->allowedSupplierIds)->findOrFail($taskId);
    }

    private function authorizeShared(): void
    {
        $this->authorize('day-end-manage');

        abort_if($this->allowedSupplierIds !== null, 403, 'The nightly run is set by a user with all companies.');
    }

    private function authorizeAdd(): void
    {
        $this->authorize('day-end-add-step');

        abort_if($this->allowedSupplierIds === [], 403, 'No company is ticked for you on this page.');
    }

    /**
     * @return list<string>
     */
    private function companyScopedKeys(): array
    {
        return array_values(array_keys(array_filter(TaskCatalog::TASKS, fn (array $task) => $task['company_scoped'])));
    }

    private function forgetTasks(): void
    {
        unset($this->dayEndTasks, $this->ownTimeTasks, $this->latestRuns, $this->status);
    }
}
