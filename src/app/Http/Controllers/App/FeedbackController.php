<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\FeedbackMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedbackController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:4000']], [
            'message.required' => 'Введите сообщение.',
            'message.string' => 'Введите текст сообщения.',
            'message.max' => 'Сократите сообщение до 4000 символов.',
        ]);

        $feedback = FeedbackMessage::create([
            'user_id' => $request->user()->id,
            'message' => $data['message'],
        ]);

        return response()->json(['id' => $feedback->id], 201);
    }
}
