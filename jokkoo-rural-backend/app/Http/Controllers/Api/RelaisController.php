<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RelaisRequest;
use App\Http\Resources\RelaisResource;
use App\Models\Relais;
use App\Models\Signalement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class RelaisController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Relais::query()->orderBy('id_relais');
        if ($request->filled('village')) {
            $q->where('code_village', $request->query('village'));
        }

        return response()->json(['data' => RelaisResource::collection($q->get())->resolve($request)]);
    }

    public function store(RelaisRequest $request): JsonResponse
    {
        $v = $request->validated();

        $relais = DB::transaction(function () use ($v) {
            DB::statement("select pg_advisory_xact_lock(hashtext('relais_id'))");
            $n = DB::selectOne("select coalesce(max(cast(substr(id_relais, 3) as integer)), 0) + 1 as n from relais where id_relais ~ '^R-[0-9]+$'")->n;

            return Relais::create([
                'id_relais' => sprintf('R-%03d', $n),
                'nom_relais' => $v['nom_relais'],
                'role' => $v['role'],
                'priorite' => $v['priorite'] ?? ($v['role'] === 'chef_de_village' ? 1 : 2),
                'code_village' => $v['code_village'],
                'telephone' => $v['telephone'],
                'actif' => ($v['actif'] ?? true) ? 'oui' : 'non',
                'numero_fictif' => 'non',
            ]);
        });

        return (new RelaisResource($relais))->response()->setStatusCode(201);
    }

    public function update(RelaisRequest $request, string $id): RelaisResource
    {
        $relais = Relais::find($id) ?? throw new NotFoundHttpException('Relais introuvable');
        $v = $request->validated();
        if (array_key_exists('actif', $v)) {
            $v['actif'] = $v['actif'] ? 'oui' : 'non';
        }
        $relais->update($v);

        return new RelaisResource($relais->refresh());
    }

    public function destroy(string $id)
    {
        $relais = Relais::find($id) ?? throw new NotFoundHttpException('Relais introuvable');

        $n = Signalement::where('id_relais', $id)->count();
        if ($n > 0) {
            throw ValidationException::withMessages(['id_relais' => ["Ce relais est référencé par $n signalement(s). Désactivez-le (actif = false) plutôt que de le supprimer."]]);
        }
        $relais->delete();

        return response()->noContent();
    }
}
