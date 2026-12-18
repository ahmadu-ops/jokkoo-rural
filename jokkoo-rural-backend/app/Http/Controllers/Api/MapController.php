<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class MapController extends Controller
{
    /**
     * 58 villages en GeoJSON. Couleur : vue SQL `carte_villages` (rouge > orange > gris) ;
     * `vert` = rien d'ouvert mais un dossier réglé depuis moins de 24 h. Aucun détail d'état civil.
     */
    public function villages(): JsonResponse
    {
        $rows = DB::select(
            'select v.code, v.numero_ussd, v.nom_village, v.latitude, v.longitude,
                    c.pannes_en_cours, c.etat_civil_a_traiter, c.couleur,
                    exists (select 1 from signalements s
                            where s.code_village = v.code and s.statut = \'REGLE\' and s.date_reglement > ?) as regle_recent
             from villages v join carte_villages c on c.code = v.code
             order by v.numero_ussd',
            [now()->subDay()->format('Y-m-d H:i:s')]
        );

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => array_map(fn ($r) => [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [(float) $r->longitude, (float) $r->latitude]],   // [lon, lat]
                'properties' => [
                    'code' => $r->code,
                    'numero_ussd' => (int) $r->numero_ussd,
                    'nom' => $r->nom_village,
                    'couleur' => ($r->couleur === 'gris' && $r->regle_recent) ? 'vert' : $r->couleur,
                    'pannes_en_cours' => (int) $r->pannes_en_cours,
                    'etat_civil_a_traiter' => (int) $r->etat_civil_a_traiter,
                    'dossiers_ouverts' => (int) $r->pannes_en_cours + (int) $r->etat_civil_a_traiter,
                ],
            ], $rows),
        ]);
    }

    public function commune(): JsonResponse
    {
        $r = DB::selectOne('select nom, ST_AsGeoJSON(geom) as geojson from limite_commune order by id limit 1');
        abort_if($r === null, 404, 'Limite de la commune introuvable');

        return response()->json([
            'type' => 'Feature',
            'properties' => ['nom' => $r->nom],
            'geometry' => json_decode($r->geojson, true),
        ]);
    }
}
