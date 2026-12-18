<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StatsRequest;
use App\Models\Signalement;
use App\Models\Village;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class StatsController extends Controller
{
    /**
     * Bilan d'un mois (dossiers REÇUS ce mois-là), limité aux dossiers que l'utilisateur voit.
     * Même calcul que la vue SQL `bilan_delais`, mais filtré par mois et par périmètre.
     */
    public function mensuel(StatsRequest $request): JsonResponse
    {
        $debut = Carbon::createFromFormat('!Y-m', $request->validated('mois'));
        $fin = $debut->copy()->addMonth();

        $base = Signalement::query()->visiblePar($request->user())
            ->where('signalements.date_reception', '>=', $debut)
            ->where('signalements.date_reception', '<', $fin);

        $noms = Village::pluck('nom_village', 'code');

        $pannes = (clone $base)->where('type', 'PAN')
            ->select('code_village', DB::raw('count(*) as pannes'))
            ->groupBy('code_village')->orderByDesc('pannes')->orderBy('code_village')->get();

        $delais = (clone $base)
            ->select('type', 'equipement', DB::raw('count(*) as recus'), DB::raw('count(date_reglement) as regles'),
                DB::raw('round(avg(extract(epoch from date_reglement - date_reception) / 86400)::numeric, 1) as delai_moyen_jours'))
            ->groupBy('type', 'equipement')->orderBy('type')->orderBy('equipement')->get();

        return response()->json([
            'mois' => $request->validated('mois'),
            'total_signalements' => (clone $base)->count(),
            'dossiers_regles' => (clone $base)->where('statut', 'REGLE')->count(),
            'pannes_par_village' => $pannes->map(fn ($r) => [
                'code_village' => $r->code_village, 'village' => $noms[$r->code_village] ?? $r->code_village, 'pannes' => (int) $r->pannes,
            ])->all(),
            'delais_moyens' => $delais->map(fn ($r) => [
                'type' => $r->type, 'equipement' => $r->equipement, 'recus' => (int) $r->recus, 'regles' => (int) $r->regles,
                'delai_moyen_jours' => $r->delai_moyen_jours === null ? null : (float) $r->delai_moyen_jours,
            ])->all(),
            'pre_declarations_transmises' => [
                'naissances' => (clone $base)->where('type', 'NAI')->count(),
                'deces' => (clone $base)->where('type', 'DEC')->count(),
            ],
        ]);
    }
}
