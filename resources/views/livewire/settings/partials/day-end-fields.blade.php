{{-- The fields of one catalog job, bound to $model (form.options or runOptions). --}}
@foreach ($fields as $name => $field)
    @php $path = $model.'.'.$name; @endphp
    @if ($field['type'] === 'bool')
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" wire:model="{{ $path }}" class="rounded border-gray-300 text-indigo-600"> {{ $field['label'] }}
        </label>
    @else
        <label class="block">
            <span class="block text-sm font-medium text-gray-700">{{ $field['label'] }}</span>
            @if ($field['type'] === 'int')
                <input type="number" wire:model="{{ $path }}" min="{{ $field['min'] ?? 0 }}" max="{{ $field['max'] ?? '' }}" step="1" class="mt-1 w-40 rounded-lg border-gray-300 text-sm shadow-sm">
            @else
                <input type="date" wire:model="{{ $path }}" max="{{ now()->toDateString() }}" class="mt-1 rounded-lg border-gray-300 text-sm shadow-sm">
            @endif
            @if ($field['help'] ?? null)
                <span class="block text-xs text-gray-400">{{ $field['help'] }}</span>
            @endif
        </label>
    @endif
    @error($path) <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
@endforeach
