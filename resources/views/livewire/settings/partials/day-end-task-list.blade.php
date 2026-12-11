{{--
    The jobs of one section of Settings → Day-end run. $ordered: the nightly steps, numbered and movable;
    otherwise the jobs at their own time, with their time instead of a number.
--}}
@php
    $user = auth()->user();
@endphp
<ul class="divide-y divide-gray-100" data-task-list="{{ $ordered ? 'day_end' : 'own_time' }}">
    @forelse ($tasks as $task)
        @php
            $definition = $task->definition();
            $latestRun = $this->latestRuns->get($task->id);
            [$label, $classes] = $badge($latestRun?->status);
            $inScope = $allowedSupplierIds === null || in_array($task->supplier_id, $allowedSupplierIds, true);
            $canEditThis = $user->can('day-end-manage') && $inScope;
            $canDeleteThis = $user->can('day-end-delete-step') && $inScope && ! $task->is_system;
        @endphp
        <li class="flex flex-col gap-3 p-4 sm:px-5 lg:flex-row lg:items-center {{ $task->is_enabled ? '' : 'bg-gray-50/80' }}" wire:key="task-{{ $task->id }}" data-task="{{ $task->catalog_key }}">
            <div class="flex min-w-0 flex-1 items-start gap-3">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold {{ $task->is_enabled ? 'bg-indigo-50 text-indigo-700' : 'bg-gray-100 text-gray-400' }}">
                    @if ($ordered) {{ $loop->iteration }} @else <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg> @endif
                </span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="font-semibold {{ $task->is_enabled ? 'text-gray-900' : 'text-gray-400 line-through' }}">{{ $definition['name'] }}</span>
                        <span class="text-xs leading-6 text-gray-400" dir="rtl" lang="ur" style="font-family: 'Noto Nastaliq Urdu', serif">{{ $definition['urdu'] }}</span>
                        @unless ($ordered)
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700">{{ \Illuminate\Support\Carbon::parse($task->run_time)->format('h:i A') }}</span>
                        @endunless
                        @if ($task->supplier)
                            <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">{{ $task->supplier->supplier_name }} only</span>
                        @elseif ($definition['company_scoped'])
                            <span class="rounded-full bg-gray-50 px-2 py-0.5 text-xs text-gray-500 ring-1 ring-gray-200">All companies</span>
                        @endif
                        @unless ($task->is_enabled)
                            <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800">Off</span>
                        @endunless
                    </div>
                    <div class="mt-0.5 truncate font-mono text-xs text-gray-400" title="php artisan {{ $task->commandLine() }}">{{ $task->commandLine() }}</div>
                    @if ($task->notes)
                        <div class="mt-0.5 text-xs text-gray-500">{{ $task->notes }}</div>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-2 text-xs text-gray-500 lg:w-56 lg:justify-end">
                <button type="button" @if ($latestRun) wire:click="viewRun({{ $latestRun->id }})" @endif class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 font-semibold ring-1 {{ $classes }}">
                    @if ($latestRun?->status === 'running')<span class="h-1.5 w-1.5 animate-pulse rounded-full bg-blue-600"></span>@endif {{ $label }}
                </button>
                @if ($latestRun)
                    <span title="{{ $when($latestRun->started_at ?? $latestRun->created_at) }}">{{ ($latestRun->started_at ?? $latestRun->created_at)->diffForHumans() }}</span>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-1.5 lg:justify-end">
                @if ($user->can('day-end-run'))
                    <button type="button" wire:click="openRun({{ $task->id }})" class="inline-flex items-center gap-1 rounded-lg bg-blue-950 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-900" data-run-task="{{ $task->catalog_key }}">
                        <svg class="h-3 w-3" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5.14v13.72a1 1 0 001.5.86l11-6.86a1 1 0 000-1.72l-11-6.86A1 1 0 008 5.14z"/></svg> Run now
                    </button>
                @endif
                @if ($canEditThis)
                    <button type="button" wire:click="toggleEnabled({{ $task->id }})" class="rounded-lg px-3 py-1.5 text-xs font-semibold ring-1 {{ $task->is_enabled ? 'text-gray-700 ring-gray-300 hover:bg-gray-50' : 'text-emerald-700 ring-emerald-300 hover:bg-emerald-50' }}">{{ $task->is_enabled ? 'Switch off' : 'Switch on' }}</button>
                    <button type="button" wire:click="editTask({{ $task->id }})" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50" data-edit-task="{{ $task->catalog_key }}">Edit</button>
                    @if ($ordered && $allowedSupplierIds === null)
                        <span class="inline-flex overflow-hidden rounded-lg ring-1 ring-gray-300">
                            <button type="button" wire:click="move({{ $task->id }}, 'up')" @disabled($loop->first) class="px-2 py-1.5 text-xs text-gray-600 hover:bg-gray-50 disabled:opacity-30" aria-label="Move up">↑</button>
                            <button type="button" wire:click="move({{ $task->id }}, 'down')" @disabled($loop->last) class="border-s border-gray-300 px-2 py-1.5 text-xs text-gray-600 hover:bg-gray-50 disabled:opacity-30" aria-label="Move down">↓</button>
                        </span>
                    @endif
                @endif
                @if ($canDeleteThis)
                    <button type="button" wire:click="deleteTask({{ $task->id }})" wire:confirm="Delete this job? Its run history is kept." class="rounded-lg px-3 py-1.5 text-xs font-semibold text-red-700 ring-1 ring-red-200 hover:bg-red-50" data-delete-task>Delete</button>
                @endif
            </div>
        </li>
    @empty
        <li class="p-6 text-center text-sm text-gray-400">No jobs here.</li>
    @endforelse
</ul>
