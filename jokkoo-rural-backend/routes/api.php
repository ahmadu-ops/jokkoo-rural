<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AVerifierController;
use App\Http\Controllers\Api\MapController;
use App\Http\Controllers\Api\ReferentielController;
use App\Http\Controllers\Api\RelaisController;
use App\Http\Controllers\Api\ResponsableController;
use App\Http\Controllers\Api\SignalementController;
use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\Webhooks\SmsController;
use App\Http\Controllers\Webhooks\UssdController;
use App\Http\Controllers\Webhooks\VoiceController;
use App\Http\Middleware\RoleRequis;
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

// ---------------------------------------------------------------------------------------------
// Canaux : appelés par le simulateur (puis par un vrai opérateur). Secret + limitation de débit.
// ---------------------------------------------------------------------------------------------
Route::prefix('webhooks')->middleware([VerifierSecretWebhook::class, 'throttle:webhooks'])->group(function () {
    Route::post('ussd', [UssdController::class, 'recevoir']);
    Route::post('voice', [VoiceController::class, 'recevoir']);
    Route::post('sms', [SmsController::class, 'recevoir']);
});

Route::prefix('simulator')->middleware([VerifierSecretWebhook::class, 'throttle:webhooks'])->group(function () {
    Route::get('outbox', [SimulatorController::class, 'outbox']);
    Route::get('relais', [SimulatorController::class, 'relais']);
});

// ---------------------------------------------------------------------------------------------
// Tableau de bord (Sanctum). Cloisonnement par rôle : voir User, Signalement::visiblePar, SignalementPolicy.
// ---------------------------------------------------------------------------------------------
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'moi']);

    Route::get('map/villages', [MapController::class, 'villages']);
    Route::get('map/commune', [MapController::class, 'commune']);

    Route::get('signalements', [SignalementController::class, 'index']);
    Route::prefix('signalements/{code}')->where(['code' => '[PND]-[0-9]{4}'])->group(function () {
        Route::get('/', [SignalementController::class, 'show']);
        Route::patch('statut', [SignalementController::class, 'statut']);
        Route::post('affecter', [SignalementController::class, 'affecter']);
        Route::post('lier', [SignalementController::class, 'lier']);
        Route::post('delier', [SignalementController::class, 'delier']);
    });

    Route::middleware(RoleRequis::class.':admin,secretaire,agent_technique,agent_etat_civil')->prefix('a-verifier')->group(function () {
        Route::get('/', [AVerifierController::class, 'index']);
        Route::post('{id}/valider', [AVerifierController::class, 'valider'])->whereNumber('id');
        Route::post('{id}/rejeter', [AVerifierController::class, 'rejeter'])->whereNumber('id');
    });

    Route::get('stats/mensuel', [StatsController::class, 'mensuel']);

    Route::get('villages', [ReferentielController::class, 'villages']);
    Route::get('types', [ReferentielController::class, 'types']);
    Route::get('relais', [RelaisController::class, 'index']);
    Route::get('responsables', [ResponsableController::class, 'index']);

    // Administration : réservé au rôle admin
    Route::middleware(RoleRequis::class.':admin')->group(function () {
        Route::post('relais', [RelaisController::class, 'store']);
        Route::patch('relais/{id_relais}', [RelaisController::class, 'update']);
        Route::delete('relais/{id_relais}', [RelaisController::class, 'destroy']);
        Route::post('responsables', [ResponsableController::class, 'store']);
        Route::patch('responsables/{id_responsable}', [ResponsableController::class, 'update']);
        Route::delete('responsables/{id_responsable}', [ResponsableController::class, 'destroy']);
    });
});
