<?php

use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\Webhooks\SmsController;
use App\Http\Controllers\Webhooks\UssdController;
use App\Http\Controllers\Webhooks\VoiceController;
use App\Http\Middleware\VerifierSecretWebhook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// Vérification rapide : l'API répond et la base fournie est bien chargée.
Route::get('/health', function () {
    $villages = DB::table('villages')->count();

    return response()->json([
        'status' => $villages > 0 ? 'ok' : 'base_vide',
        'villages' => $villages,
        'mode' => config('jokkoo.mode'),
    ], $villages > 0 ? 200 : 503);
});

// Canaux : appelés par le simulateur (puis par un vrai opérateur). Secret + limitation de débit.
Route::prefix('webhooks')->middleware([VerifierSecretWebhook::class, 'throttle:webhooks'])->group(function () {
    Route::post('ussd', [UssdController::class, 'recevoir']);
    Route::post('voice', [VoiceController::class, 'recevoir']);

    Route::post('sms', [SmsController::class, 'recevoir']);
});

Route::prefix('simulator')->middleware([VerifierSecretWebhook::class, 'throttle:webhooks'])->group(function () {
    Route::get('outbox', [SimulatorController::class, 'outbox']);
    Route::get('relais', [SimulatorController::class, 'relais']);
});
