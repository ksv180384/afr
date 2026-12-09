<?php

namespace App\Http\Controllers\Admin\DailySession;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Services\Learning\PracticeRetention;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PracticeRetentionController extends Controller
{
    public function index(Request $request, PracticeRetention $retention): Response
    {
        return Inertia::render('DailySession/Retention', [
            'authUser' => Helper::getUserData(),
            'candidates' => fn () => $request->boolean('scan') ? $retention->search() : null,
            'result' => $request->session()->get('practiceResetResult'),
        ]);
    }

    public function reset(Request $request, PracticeRetention $retention): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.PracticeRetention::PAGE_SIZE],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'confirmed' => ['accepted'],
        ]);
        $cleared = $retention->reset($data['ids']);

        return redirect()->route('admin.daily-practice.retention', ['scan' => 1])
            ->with('practiceResetResult', ['cleared' => $cleared, 'skipped' => count($data['ids']) - $cleared]);
    }
}
