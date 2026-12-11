<?php

namespace App\Http\Controllers;

use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Settings → Day-end run. The page itself is the DayEndRun Livewire component.
 */
class DayEndRunController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:day-end-view'),
        ];
    }

    public function index(): View
    {
        return view('settings.day-end.index');
    }

    public function help(): View
    {
        return view('settings.day-end.help');
    }
}
