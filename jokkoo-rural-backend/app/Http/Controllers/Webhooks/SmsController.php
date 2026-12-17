<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Http\Requests\SmsRequest;
use App\Services\SmsService;
use Illuminate\Http\JsonResponse;

/** Adaptateur de canal SMS : {from, text} => {reply}. Toute la logique est dans SmsService. */
class SmsController extends Controller
{
    public function recevoir(SmsRequest $request, SmsService $sms): JsonResponse
    {
        return response()->json([
            'reply' => $sms->traiter($request->input('from'), $request->input('text')),
        ]);
    }
}
