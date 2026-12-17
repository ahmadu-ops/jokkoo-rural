<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\Relais;
use App\Support\Telephone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Routes réservées au simulateur de téléphone (protégées par X-Webhook-Secret). */
class SimulatorController extends Controller
{
    /** SMS sortants reçus par ce numéro depuis since_id. */
    public function outbox(Request $request): JsonResponse
    {
        $v = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'since_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $messages = Message::where('sens', 'sortant')
            ->where('telephone', Telephone::normaliser($v['phone']))
            ->where('id', '>', (int) ($v['since_id'] ?? 0))
            ->orderBy('id')
            ->limit(100)
            ->get();

        return response()->json(['data' => $messages->map(fn (Message $m) => [
            'id' => $m->id,
            'date' => $m->date?->toIso8601String(),
            'texte' => $m->texte,
            'code_signalement' => $m->code_signalement,
        ])->all()]);
    }

    /** Liste des relais pour choisir "quel téléphone je suis". */
    public function relais(): JsonResponse
    {
        return response()->json(['data' => Relais::where('actif', 'oui')
            ->orderBy('id_relais')
            ->get(['id_relais', 'nom_relais', 'telephone', 'code_village'])
            ->all()]);
    }
}
