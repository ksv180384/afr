<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\FeedbackMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $status = in_array($request->query('status'), ['unread', 'read'], true) ? $request->query('status') : null;
        $messages = FeedbackMessage::query()
            ->with('user:id,name,email')
            ->when($status === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($status === 'read', fn ($query) => $query->whereNotNull('read_at'))
            ->latest('id')
            ->paginate(20)
            ->appends(['status' => $status]);

        if ($messages->currentPage() > $messages->lastPage()) {
            return redirect()->to($messages->url($messages->lastPage()));
        }

        return Inertia::render('Feedback/Index', [
            'authUser' => Helper::getUserData(),
            'messages' => $messages,
            'status' => $status,
        ]);
    }

    public function updateReadStatus(Request $request, FeedbackMessage $feedback): RedirectResponse
    {
        $request->validate(['read' => ['required', 'boolean']]);
        $read = $request->boolean('read');
        if ($read !== ($feedback->read_at !== null)) {
            $feedback->read_at = $read ? now() : null;
            $feedback->save();
        }

        return back();
    }
}
