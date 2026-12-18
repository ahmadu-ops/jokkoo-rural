<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VillageResource;
use App\Models\Canal;
use App\Models\Statut;
use App\Models\TypePanne;
use App\Models\TypeSignalement;
use App\Models\Village;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Listes de référence (lecture seule) pour filtres et formulaires. */
class ReferentielController extends Controller
{
    public function villages(Request $request): JsonResponse
    {
        return response()->json(['data' => VillageResource::collection(Village::orderBy('numero_ussd')->get())->resolve($request)]);
    }

    public function types(): JsonResponse
    {
        return response()->json([
            'types_signalement' => TypeSignalement::orderBy('touche_ussd')->get()
                ->map(fn ($t) => ['code' => $t->code, 'libelle' => $t->libelle, 'touche_ussd' => $t->touche_ussd])->all(),
            'types_panne' => TypePanne::orderBy('touche_ussd')->get()
                ->map(fn ($t) => ['type_equipement' => $t->type_equipement, 'libelle' => $t->libelle, 'touche_ussd' => $t->touche_ussd, 'id_responsable' => $t->id_responsable])->all(),
            'statuts' => Statut::orderByRaw("case code when 'RECU' then 1 when 'RAPPELE' then 2 when 'REMONTE' then 3 else 4 end")->get()
                ->map(fn ($t) => ['code' => $t->code, 'libelle' => $t->libelle])->all(),
            'canaux' => Canal::orderBy('code')->get()
                ->map(fn ($t) => ['code' => $t->code, 'libelle' => $t->libelle])->all(),
        ]);
    }
}
