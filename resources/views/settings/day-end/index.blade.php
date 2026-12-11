{{--
    Settings → Day-end run: the nightly jobs and the jobs at their own time, their settings, Run now and
    the history of every run. Everything on the page is the DayEndRun Livewire component.
--}}
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block">Day-end run</h2>
    </x-slot>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;600&display=swap" rel="stylesheet">

    @livewire('settings.day-end-run')
</x-app-layout>
