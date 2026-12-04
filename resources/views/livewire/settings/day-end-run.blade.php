@php
    $status = $this->status;
    $scoped = $this->allowedSupplierIds !== null;
    $badges = [
        'queued' => ['Waiting', 'bg-slate-100 text-slate-700 ring-slate-200'],
        'running' => ['Running', 'bg-blue-50 text-blue-700 ring-blue-200'],
        'succeeded' => ['Succeeded', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'failed' => ['Failed', 'bg-red-50 text-red-700 ring-red-200'],
        'skipped' => ['Skipped', 'bg-amber-50 text-amber-800 ring-amber-200'],
    ];
    $badge = fn (?string $state) => $badges[$state] ?? ['Never run', 'bg-gray-50 text-gray-500 ring-gray-200'];
    $when = fn ($time) => $time ? $time->format('d M Y, h:i A') : '—';
    $seconds = fn (?int $ms) => $ms === null ? '' : ($ms < 1000 ? $ms.' ms' : ($ms < 60000 ? round($ms / 1000, 1).' s' : floor($ms / 60000).' min '.round(($ms % 60000) / 1000).' s'));
    $lastBatch = $status['last_batch'];
    $lastFailed = $lastBatch->where('status', 'failed')->count();
    $canRun = auth()->user()->can('day-end-run');
    $canManage = auth()->user()->can('day-end-manage');
    $canAdd = auth()->user()->can('day-end-add-step');
    $canDelete = auth()->user()->can('day-end-delete-step');
    $canRunAll = auth()->user()->can('day-end-run-all');
    $allowedSupplierIds = $this->allowedSupplierIds;
@endphp

<div class="py-6 bg-[#F2F1F5] min-h-full" @if ($status['active']) wire:poll.3s @endif x-data x-on:keydown.escape.window="$wire.closeModals()">
    <div class="max-w-6xl mx-auto px-3 sm:px-6 lg:px-8 space-y-5">

        {{-- Top bar --}}
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('settings.index') }}" class="text-sm text-indigo-700 hover:underline">← Settings</a>
            <p class="text-sm text-gray-600 flex-1 min-w-[16rem]">
                The jobs that run every night after the day closes, and the ones at their own time. Change when they run, run them by hand, and see how every run ended.
                <span class="block text-xs text-gray-400" style="font-family: 'Noto Nastaliq Urdu', serif" dir="rtl">رات کو دن بند ہونے کے بعد چلنے والے کام: وقت بدلیں، ہاتھ سے چلائیں، اور ہر رن کا نتیجہ دیکھیں۔</span>
            </p>
            <a href="{{ route('settings.day-end.help') }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-xl bg-white px-3 py-2 text-sm font-semibold text-indigo-700 shadow-sm ring-1 ring-gray-200 hover:bg-indigo-50" data-help-link>
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z"/></svg>
                Help (Urdu)
            </a>
        </div>

        @if (session('success'))
            <div class="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200" role="alert">{{ session('error') }}</div>
        @endif
        @if ($scoped)
            <div class="rounded-xl bg-indigo-50 px-4 py-3 text-sm text-indigo-900 ring-1 ring-indigo-200">
                @if ($this->suppliers->isEmpty())
                    No company is ticked for you on this page yet, so there is nothing you can run. Ask a super admin.
                @else
                    You see the jobs that can run for one company, and they run only for <b>{{ $this->suppliers->join(', ') }}</b>. The nightly time and the shared jobs are set by a super admin.
                @endif
            </div>
        @endif

        {{-- Status cards --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 {{ $scoped ? 'lg:grid-cols-3' : 'lg:grid-cols-4' }}" data-status-cards>
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Scheduler</div>
                @if ($status['alive'])
                    <div class="mt-1 flex items-center gap-2 text-lg font-semibold text-emerald-700"><span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span> Running</div>
                    <div class="text-xs text-gray-500">Last seen {{ $status['last_seen']->diffForHumans() }}</div>
                @else
                    <div class="mt-1 flex items-center gap-2 text-lg font-semibold text-red-700"><span class="h-2.5 w-2.5 rounded-full bg-red-500"></span> Not running</div>
                    <div class="text-xs text-gray-500">
                        {{ $status['last_seen'] ? 'Last seen '.$status['last_seen']->diffForHumans().'.' : 'Never seen on this server.' }}
                        Nothing runs at night until the server's cron calls <code class="rounded bg-gray-100 px-1">php artisan schedule:run</code> every minute.
                    </div>
                @endif
            </div>
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Next day-end run</div>
                @if ($status['next_day_end'])
                    <div class="mt-1 text-lg font-semibold text-gray-900">{{ $status['next_day_end']->isToday() ? 'Tonight' : $status['next_day_end']->format('D d M') }}, {{ $status['next_day_end']->format('h:i A') }}</div>
                    <div class="text-xs text-gray-500">{{ $this->dayEndTasks->where('is_enabled', true)->count() }} step(s) switched on, one after another</div>
                @else
                    <div class="mt-1 text-lg font-semibold text-amber-700">Switched off</div>
                    <div class="text-xs text-gray-500">Nothing runs at night until it is switched on below.</div>
                @endif
            </div>
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Last nightly run</div>
                @if ($lastBatch->isEmpty())
                    <div class="mt-1 text-lg font-semibold text-gray-400">None yet</div>
                    <div class="text-xs text-gray-500">The first night's result shows here.</div>
                @else
                    <div class="mt-1 text-lg font-semibold {{ $lastFailed ? 'text-red-700' : 'text-emerald-700' }}">
                        {{ $lastFailed ? $lastFailed.' of '.$lastBatch->count().' failed' : 'All '.$lastBatch->count().' succeeded' }}
                    </div>
                    <div class="text-xs text-gray-500">{{ $when($lastBatch->first()->started_at ?? $lastBatch->first()->created_at) }}</div>
                @endif
            </div>
            @unless ($scoped)
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Alerts emailed to</div>
                    <div class="mt-1 truncate text-lg font-semibold text-gray-900" title="{{ $status['alert_email'] }}">{{ $status['alert_email'] ?: 'Nobody' }}</div>
                    <div class="text-xs text-gray-500">BACKUP_NOTIFICATION_EMAIL in the server's .env</div>
                </div>
            @endunless
        </div>

        {{-- Day-end run --}}
        <section class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-200" data-day-end-section>
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 p-4 sm:p-5">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">Nightly day-end run <span class="ms-2 text-xs font-normal text-gray-400" dir="rtl" lang="ur" style="font-family: 'Noto Nastaliq Urdu', serif">ڈے اینڈ رن</span></h3>
                    <p class="text-sm text-gray-500">The steps run one after another, top to bottom, so no two of them touch the stock at the same time.</p>
                </div>
                @if ($canRunAll && ! ($scoped && $this->suppliers->isEmpty()))
                    <button type="button" wire:click="confirmDayEnd" class="inline-flex items-center gap-2 rounded-xl bg-blue-950 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-900" data-run-day-end>
                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5.14v13.72a1 1 0 001.5.86l11-6.86a1 1 0 000-1.72l-11-6.86A1 1 0 008 5.14z"/></svg>
                        {{ $scoped ? 'Run for my company now' : 'Run day-end now' }}
                    </button>
                @endif
            </div>

            @if ($canManageShared)
                <form wire:submit="saveDayEndSettings" class="flex flex-wrap items-end gap-4 border-b border-gray-100 bg-gray-50/60 p-4 sm:px-5" data-day-end-settings>
                    <label class="block">
                        <span class="block text-xs font-semibold text-gray-600">Starts at</span>
                        <input type="time" wire:model="dayEndTime" class="mt-1 rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('dayEndTime') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="flex items-center gap-2 pb-2 text-sm text-gray-700">
                        <input type="checkbox" wire:model="dayEndEnabled" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"> Run every night
                    </label>
                    <label class="flex items-center gap-2 pb-2 text-sm text-gray-700" title="Off: a failed step is recorded and the next step still runs.">
                        <input type="checkbox" wire:model="stopOnFailure" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"> Stop at the first failure
                    </label>
                    <button type="submit" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-gray-800 shadow-sm ring-1 ring-gray-300 hover:bg-gray-50">Save</button>
                </form>
            @endif

            @include('livewire.settings.partials.day-end-task-list', ['tasks' => $this->dayEndTasks, 'ordered' => true])

            @if ($canAdd && ! ($scoped && $this->suppliers->isEmpty()))
                <div class="border-t border-gray-100 p-3 sm:px-5">
                    <button type="button" wire:click="newTask('day_end')" class="text-sm font-semibold text-indigo-700 hover:underline" data-add-day-end-step>+ Add a step{{ $scoped ? ' for my company' : '' }}</button>
                </div>
            @endif
        </section>

        {{-- Own-time jobs --}}
        @if ($this->ownTimeTasks->isNotEmpty() || ($canAdd && ! $scoped))
            <section class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-200" data-own-time-section>
                <div class="border-b border-gray-100 p-4 sm:p-5">
                    <h3 class="text-base font-semibold text-gray-900">Jobs at their own time</h3>
                    <p class="text-sm text-gray-500">Each runs alone every day at its time. A start missed by up to an hour (server restarted, cron late) is made up.</p>
                </div>
                @include('livewire.settings.partials.day-end-task-list', ['tasks' => $this->ownTimeTasks, 'ordered' => false])
                @if ($canAdd && ! $scoped)
                    <div class="border-t border-gray-100 p-3 sm:px-5">
                        <button type="button" wire:click="newTask('own_time')" class="text-sm font-semibold text-indigo-700 hover:underline">+ Add a job at its own time</button>
                    </div>
                @endif
            </section>
        @endif

        {{-- History --}}
        <section class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-200" data-history-section>
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-gray-100 p-4 sm:p-5">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">Run history</h3>
                    <p class="text-sm text-gray-500">Every run, nightly or by hand, with what it printed. Kept for 180 days.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <select wire:model.live="historyTask" class="rounded-lg border-gray-300 text-sm shadow-sm">
                        <option value="">All jobs</option>
                        @foreach ($catalog as $key => $definition)
                            @if (! $scoped || $definition['company_scoped'])
                                <option value="{{ $key }}">{{ $definition['name'] }}</option>
                            @endif
                        @endforeach
                    </select>
                    <select wire:model.live="historyStatus" class="rounded-lg border-gray-300 text-sm shadow-sm">
                        <option value="">Any result</option>
                        @foreach ($badges as $value => [$label])
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="date" wire:model.live="historyDate" class="rounded-lg border-gray-300 text-sm shadow-sm" aria-label="Run date">
                </div>
            </div>

            {{-- Desktop table --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-2">When</th>
                            <th class="px-4 py-2">Job</th>
                            <th class="px-4 py-2">Started by</th>
                            <th class="px-4 py-2">Result</th>
                            <th class="px-4 py-2 text-right">Took</th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($runs as $run)
                            @php [$label, $classes] = $badge($run->status); @endphp
                            <tr class="hover:bg-gray-50" wire:key="run-{{ $run->id }}" data-run-row="{{ $run->status }}">
                                <td class="whitespace-nowrap px-4 py-2 text-gray-700">{{ $when($run->started_at ?? $run->created_at) }}</td>
                                <td class="px-4 py-2">
                                    <div class="font-medium text-gray-900">{{ $run->name() }} @if ($run->supplier) <span class="ms-1 rounded-full bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700">{{ $run->supplier->supplier_name }}</span> @endif</div>
                                    <div class="font-mono text-xs text-gray-400">{{ $run->command_line }}</div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ $run->trigger === 'schedule' ? 'Nightly schedule' : ($run->triggeredBy?->name ?? 'Terminal') }}</td>
                                <td class="px-4 py-2"><span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $classes }}">@if ($run->status === 'running')<span class="h-1.5 w-1.5 animate-pulse rounded-full bg-blue-600"></span>@endif {{ $label }}</span></td>
                                <td class="whitespace-nowrap px-4 py-2 text-right text-gray-600">{{ $seconds($run->duration_ms) }}</td>
                                <td class="px-4 py-2 text-right"><button type="button" wire:click="viewRun({{ $run->id }})" class="text-sm font-semibold text-indigo-700 hover:underline">Output</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">No runs yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Phone cards --}}
            <ul class="divide-y divide-gray-100 md:hidden">
                @forelse ($runs as $run)
                    @php [$label, $classes] = $badge($run->status); @endphp
                    <li class="p-4" wire:key="run-card-{{ $run->id }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-medium text-gray-900">{{ $run->name() }}</div>
                                <div class="text-xs text-gray-500">{{ $when($run->started_at ?? $run->created_at) }} · {{ $run->trigger === 'schedule' ? 'Nightly' : ($run->triggeredBy?->name ?? 'Terminal') }} {{ $run->supplier ? '· '.$run->supplier->supplier_name : '' }}</div>
                            </div>
                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $classes }}">{{ $label }}</span>
                        </div>
                        <div class="mt-2 flex items-center justify-between text-xs text-gray-500">
                            <span>{{ $seconds($run->duration_ms) }}</span>
                            <button type="button" wire:click="viewRun({{ $run->id }})" class="text-sm font-semibold text-indigo-700">Output</button>
                        </div>
                    </li>
                @empty
                    <li class="p-6 text-center text-gray-400">No runs yet.</li>
                @endforelse
            </ul>

            @if ($runs->hasPages())
                <div class="border-t border-gray-100 p-3">{{ $runs->links() }}</div>
            @endif
        </section>

        @if ($canManageAccess)
            @livewire('settings.day-end-access-manager', key('day-end-access'))
        @endif
    </div>

    {{-- Confirm whole run --}}
    @if ($confirmingDayEnd)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-3 sm:items-center" wire:click.self="closeModals" role="dialog" aria-modal="true">
            <div class="w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl">
                <h3 class="text-lg font-semibold text-gray-900">{{ $scoped ? 'Run day-end for my company now?' : 'Run the day-end run now?' }}</h3>
                <p class="mt-1 text-sm text-gray-600">These steps run now, one after another, exactly as they run at night. You can keep working; this page shows each result as it finishes.</p>
                <label class="mt-3 block">
                    <span class="block text-sm font-medium text-gray-700">Company</span>
                    <select wire:model.live="dayEndSupplierId" class="mt-1 w-full rounded-lg border-gray-300 text-sm shadow-sm" data-day-end-company>
                        @unless ($scoped)<option value="">All companies (the full nightly run)</option>@endunless
                        @foreach ($this->suppliers as $id => $name)
                            <option value="{{ $id }}">{{ $name }} only</option>
                        @endforeach
                    </select>
                    <span class="block text-xs text-gray-400">For one company only the steps that can run for one company are done (stock rebuild, stock check), for that company.</span>
                    @error('dayEndSupplierId') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
                <ol class="mt-3 list-decimal space-y-1 ps-5 text-sm text-gray-800">
                    @foreach ($this->dayEndTasks->where('is_enabled', true) as $task)
                        @continue(filled($dayEndSupplierId) && (! $task->definition()['company_scoped'] || ($task->supplier_id && (string) $task->supplier_id !== (string) $dayEndSupplierId)))
                        <li>{{ $task->name() }} @if (filled($dayEndSupplierId)) <span class="text-xs text-indigo-700">({{ $this->suppliers[$dayEndSupplierId] ?? '' }})</span> @elseif ($task->supplier) <span class="text-xs text-indigo-700">({{ $task->supplier->supplier_name }})</span> @endif</li>
                    @endforeach
                </ol>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="rounded-lg px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Cancel</button>
                    <button type="button" wire:click="runDayEnd" wire:loading.attr="disabled" class="rounded-lg bg-blue-950 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900" data-confirm-run-day-end>Start</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Run one job --}}
    @if ($runningTaskId)
        @php $runTask = $this->dayEndTasks->merge($this->ownTimeTasks)->firstWhere('id', $runningTaskId); @endphp
        @if ($runTask)
            @php $definition = $runTask->definition(); @endphp
            <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-3 sm:items-center" wire:click.self="closeModals" role="dialog" aria-modal="true">
                <form wire:submit="runTask" class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-5 shadow-xl" data-run-form>
                    <h3 class="text-lg font-semibold text-gray-900">Run now: {{ $definition['name'] }}</h3>
                    <p class="mt-1 text-sm text-gray-600">{{ $definition['description'] }}</p>
                    <p class="mt-1 text-xs text-gray-400">These values are for this run only; the nightly settings do not change.</p>
                    <div class="mt-4 space-y-3">
                        @if ($definition['company_scoped'])
                            <label class="block">
                                <span class="block text-sm font-medium text-gray-700">Company</span>
                                <select wire:model="runSupplierId" class="mt-1 w-full rounded-lg border-gray-300 text-sm shadow-sm" @disabled($runTask->supplier_id !== null) data-run-company>
                                    @unless ($scoped)<option value="">All companies</option>@endunless
                                    @foreach ($this->suppliers as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                                @error('runSupplierId') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
                            </label>
                        @endif
                        @include('livewire.settings.partials.day-end-fields', ['fields' => $definition['fields'], 'model' => 'runOptions'])
                    </div>
                    <div class="mt-5 flex justify-end gap-2">
                        <button type="button" wire:click="closeModals" class="rounded-lg px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-blue-950 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900">Run now</button>
                    </div>
                </form>
            </div>
        @endif
    @endif

    {{-- Add / edit a job --}}
    @if ($editingTaskId !== null)
        @php
            $formKey = $form['catalog_key'];
            $formDefinition = \App\Support\DayEnd\TaskCatalog::has($formKey) ? \App\Support\DayEnd\TaskCatalog::get($formKey) : null;
            $editingTask = $editingTaskId ? \App\Models\ScheduledTask::find($editingTaskId) : null;
        @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-3 sm:items-center" wire:click.self="closeModals" role="dialog" aria-modal="true">
            <form wire:submit="saveTask" class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-5 shadow-xl" data-task-form>
                <h3 class="text-lg font-semibold text-gray-900">{{ $editingTaskId ? 'Edit: '.($formDefinition['name'] ?? '') : ($form['mode'] === 'own_time' ? 'Add a job at its own time' : 'Add a day-end step') }}</h3>
                @if ($formDefinition)
                    <p class="mt-1 text-sm text-gray-600">{{ $formDefinition['description'] }}</p>
                @endif
                <div class="mt-4 space-y-3">
                    @if ($editingTaskId === 0)
                        <label class="block">
                            <span class="block text-sm font-medium text-gray-700">Job</span>
                            <select wire:model.live="form.catalog_key" class="mt-1 w-full rounded-lg border-gray-300 text-sm shadow-sm">
                                @foreach ($catalog as $key => $definition)
                                    @if (! $scoped || $definition['company_scoped'])
                                        <option value="{{ $key }}">{{ $definition['name'] }}</option>
                                    @endif
                                @endforeach
                            </select>
                            @error('form.catalog_key') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>
                    @endif
                    @if ($form['mode'] === 'own_time')
                        <label class="block">
                            <span class="block text-sm font-medium text-gray-700">Runs every day at</span>
                            <input type="time" wire:model="form.run_time" class="mt-1 rounded-lg border-gray-300 text-sm shadow-sm">
                            @error('form.run_time') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>
                    @endif
                    @if ($formDefinition && $formDefinition['company_scoped'] && ! ($editingTask?->is_system))
                        <label class="block">
                            <span class="block text-sm font-medium text-gray-700">Company</span>
                            <select wire:model="form.supplier_id" class="mt-1 w-full rounded-lg border-gray-300 text-sm shadow-sm">
                                @unless ($scoped)<option value="">All companies</option>@endunless
                                @foreach ($this->suppliers as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <span class="block text-xs text-gray-400">A company's own step, for example a longer rebuild for one company.</span>
                            @error('form.supplier_id') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>
                    @endif
                    @if ($formDefinition)
                        @include('livewire.settings.partials.day-end-fields', ['fields' => \App\Support\DayEnd\TaskCatalog::storedFields($formKey), 'model' => 'form.options'])
                    @endif
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" wire:model="form.is_enabled" class="rounded border-gray-300 text-indigo-600"> Switched on
                    </label>
                    <label class="block">
                        <span class="block text-sm font-medium text-gray-700">Note <span class="font-normal text-gray-400">(optional)</span></span>
                        <input type="text" wire:model="form.notes" maxlength="500" class="mt-1 w-full rounded-lg border-gray-300 text-sm shadow-sm" placeholder="Why this setting">
                    </label>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="rounded-lg px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Cancel</button>
                    <button type="submit" class="rounded-lg bg-blue-950 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900">Save</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Output --}}
    @if ($viewingRun)
        @php [$label, $classes] = $badge($viewingRun->status); @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-3 sm:items-center" wire:click.self="closeModals" role="dialog" aria-modal="true">
            <div class="flex max-h-[92vh] w-full max-w-3xl flex-col rounded-2xl bg-white shadow-xl" data-run-output>
                <div class="flex items-start justify-between gap-3 border-b border-gray-100 p-4">
                    <div class="min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900">{{ $viewingRun->name() }} <span class="ms-1 rounded-full px-2.5 py-0.5 align-middle text-xs font-semibold ring-1 {{ $classes }}">{{ $label }}</span></h3>
                        <div class="font-mono text-xs text-gray-500 break-all">php artisan {{ $viewingRun->command_line }}</div>
                    </div>
                    <button type="button" wire:click="closeModals" class="rounded-lg p-1 text-gray-400 hover:bg-gray-100" aria-label="Close">✕</button>
                </div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-1 border-b border-gray-100 p-4 text-sm sm:grid-cols-4">
                    <div><dt class="text-xs text-gray-500">Started</dt><dd>{{ $when($viewingRun->started_at) }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Finished</dt><dd>{{ $when($viewingRun->finished_at) }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Started by</dt><dd>{{ $viewingRun->trigger === 'schedule' ? 'Nightly schedule' : ($viewingRun->triggeredBy?->name ?? 'Terminal') }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Exit code</dt><dd>{{ $viewingRun->exit_code ?? '—' }}</dd></div>
                </dl>
                <pre class="min-h-[8rem] flex-1 overflow-auto whitespace-pre bg-slate-900 p-4 font-mono text-xs leading-relaxed text-slate-100">{{ $viewingRun->output ?: ($viewingRun->isActive() ? 'Still running… this updates by itself.' : 'No output.') }}</pre>
            </div>
        </div>
    @endif
</div>
