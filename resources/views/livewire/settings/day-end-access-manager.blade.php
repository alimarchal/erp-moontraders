{{-- Settings → Day-end run → Access (super admins only): who may press which button, for which companies. --}}
<section class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-200" data-access-section>
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 p-4 sm:p-5">
        <div>
            <h3 class="text-base font-semibold text-gray-900">Access <span class="ms-2 text-xs font-normal text-gray-400" dir="rtl" lang="ur" style="font-family: 'Noto Nastaliq Urdu', serif">کس کو کیا اجازت</span></h3>
            <p class="text-sm text-gray-500">Only super admins see this. Give a user exactly the buttons they need, and the companies they may run for. Without <b>All companies</b> a user only sees the jobs that can run for one company, only for the companies ticked here (and their own).</p>
        </div>
        <button type="button" wire:click="open" class="inline-flex items-center gap-1.5 rounded-xl bg-blue-950 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-900" data-give-access>+ Give access</button>
    </div>

    @if (session('access-saved'))
        <div class="mx-4 mt-4 rounded-xl bg-emerald-50 px-4 py-2 text-sm text-emerald-800 ring-1 ring-emerald-200 sm:mx-5" role="status">{{ session('access-saved') }}</div>
    @endif

    <ul class="divide-y divide-gray-100">
        @forelse ($this->grants as $grant)
            @php $user = $grant['user']; $all = in_array('day-end-all-companies', array_merge($grant['direct'], $grant['via_roles']), true); @endphp
            <li class="flex flex-col gap-2 p-4 sm:px-5 lg:flex-row lg:items-center" wire:key="grant-{{ $user->id }}" data-grant="{{ $user->id }}">
                <div class="min-w-0 lg:w-64">
                    <div class="font-semibold text-gray-900">{{ $user->name }}</div>
                    <div class="truncate text-xs text-gray-500">{{ $user->email }} @if ($user->supplier) · {{ $user->supplier->supplier_name }} @endif</div>
                </div>
                <div class="flex flex-1 flex-wrap gap-1">
                    @foreach ($definitions as $name => $definition)
                        @if (in_array($name, $grant['direct'], true))
                            <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">{{ $definition['label'] }}</span>
                        @elseif (in_array($name, $grant['via_roles'], true))
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600" title="From a role: change it on Roles">{{ $definition['label'] }} (role)</span>
                        @endif
                    @endforeach
                </div>
                <div class="text-xs lg:w-56">
                    @if ($all)
                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700">All companies</span>
                    @elseif ($grant['companies']->isEmpty())
                        <span class="rounded-full bg-amber-50 px-2 py-0.5 font-medium text-amber-800">No company ticked</span>
                    @else
                        <span class="text-gray-600">{{ $grant['companies']->join(', ') }}</span>
                    @endif
                </div>
                <div class="flex gap-1.5">
                    <button type="button" wire:click="open({{ $user->id }})" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Edit</button>
                    <button type="button" wire:click="remove({{ $user->id }})" wire:confirm="Take away every Day-end run permission and company from {{ $user->name }}? Permissions from a role stay." class="rounded-lg px-3 py-1.5 text-xs font-semibold text-red-700 ring-1 ring-red-200 hover:bg-red-50">Remove</button>
                </div>
            </li>
        @empty
            <li class="p-6 text-center text-sm text-gray-400">Only super admins can use this page. Give access to let someone else.</li>
        @endforelse
    </ul>

    @if ($formOpen)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-3 sm:items-center" wire:click.self="close" role="dialog" aria-modal="true">
            <form wire:submit="save" class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl" data-access-form>
                <h3 class="text-lg font-semibold text-gray-900">Day-end access</h3>
                <label class="mt-4 block">
                    <span class="block text-sm font-medium text-gray-700">User</span>
                    <select wire:model.live="userId" class="mt-1 w-full rounded-lg border-gray-300 text-sm shadow-sm">
                        <option value="">Choose a user…</option>
                        @foreach ($this->users as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}{{ $option->supplier ? ' — '.$option->supplier->supplier_name : '' }}</option>
                        @endforeach
                    </select>
                    @error('userId') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
                </label>

                <fieldset class="mt-4">
                    <legend class="text-sm font-medium text-gray-700">Buttons this user may use</legend>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($definitions as $name => $definition)
                            <label class="flex cursor-pointer gap-2 rounded-xl p-3 ring-1 ring-gray-200 has-[:checked]:bg-indigo-50/60 has-[:checked]:ring-indigo-300">
                                <input type="checkbox" wire:model.live="permissions" value="{{ $name }}" class="mt-0.5 rounded border-gray-300 text-indigo-600">
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-gray-900">{{ $definition['label'] }} <span class="ms-1 text-xs font-normal text-gray-400" dir="rtl" lang="ur" style="font-family: 'Noto Nastaliq Urdu', serif">{{ $definition['urdu'] }}</span></span>
                                    <span class="block text-xs text-gray-500">{{ $definition['help'] }}</span>
                                    <span class="block font-mono text-[11px] text-gray-400">{{ $name }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                @unless (in_array('day-end-all-companies', $permissions, true))
                    <fieldset class="mt-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <legend class="text-sm font-medium text-gray-700">Companies this user may run for</legend>
                            <span class="text-xs">
                                <button type="button" wire:click="selectAllCompanies(true)" class="font-semibold text-indigo-700 hover:underline">Select all</button> ·
                                <button type="button" wire:click="selectAllCompanies(false)" class="font-semibold text-indigo-700 hover:underline">None</button>
                            </span>
                        </div>
                        @if ($editingUser?->supplier)
                            <p class="text-xs text-gray-500">{{ $editingUser->supplier->supplier_name }} is this user's own company and always counts.</p>
                        @endif
                        <div class="mt-2 grid max-h-64 grid-cols-1 gap-1 overflow-y-auto rounded-xl p-2 ring-1 ring-gray-200 sm:grid-cols-2" data-company-checklist>
                            @foreach ($this->suppliers as $id => $name)
                                <label class="flex items-center gap-2 rounded-lg px-2 py-1 text-sm text-gray-800 hover:bg-gray-50">
                                    <input type="checkbox" wire:model="supplierIds" value="{{ $id }}" class="rounded border-gray-300 text-indigo-600"> {{ $name }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endunless

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" wire:click="close" class="rounded-lg px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Cancel</button>
                    <button type="submit" class="rounded-lg bg-blue-950 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900">Save access</button>
                </div>
            </form>
        </div>
    @endif
</section>
