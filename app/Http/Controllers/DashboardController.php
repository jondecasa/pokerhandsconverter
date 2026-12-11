<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('dashboard', [
            'recent' => $user->conversions()->notFailed()->latest()->take(10)->get(),
            'stats' => [
                'files' => $user->conversions()->done()->count(),
                'hands' => (int) $user->conversions()->done()->sum('hand_count'),
            ],
        ]);
    }
}
