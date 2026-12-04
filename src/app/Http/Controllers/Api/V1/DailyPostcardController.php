<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\DailyPostcard;
use Illuminate\Http\JsonResponse;

class DailyPostcardController
{
    public function __invoke(string $day): JsonResponse
    {
        return response()->json(['postcard' => DailyPostcard::find($day)]);
    }
}
