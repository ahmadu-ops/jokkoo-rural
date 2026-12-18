<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ResponsableRequest;
use App\Http\Resources\ResponsableResource;
use App\Models\Responsable;
use App\Models\Signalement;
use App\Models\TypePanne;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * NB : modifier un responsable (nom, téléphone) change qui reçoit les SMS. Créer un NOUVEAU responsable ne
 * change pas l'affectation automatique (table types_panne) : c'est le cas d'usage rare, la modification est le cas courant.
 */
class ResponsableController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => ResponsableResource::collection(Responsable::orderBy('id_responsable')->get())->resolve($request)]);
    }

    public function store(ResponsableRequest $request): JsonResponse
    {
        $v = $request->validated();

        $responsable = DB::transaction(function () use ($v) {
            DB::statement("select pg_advisory_xact_lock(hashtext('responsable_id'))");
            $n = DB::selectOne("select coalesce(max(cast(substr(id_responsable, 6) as integer)), 0) + 1 as n from responsables where id_responsable ~ '^RESP-[0-9]+$'")->n;

            return Responsable::create($v + ['id_responsable' => sprintf('RESP-%02d', $n), 'numero_fictif' => 'non']);
        });

        return (new ResponsableResource($responsable))->response()->setStatusCode(201);
    }

    public function update(ResponsableRequest $request, string $id): ResponsableResource
    {
        $r = Responsable::find($id) ?? throw new NotFoundHttpException('Responsable introuvable');
        $r->update($request->validated());

        return new ResponsableResource($r->refresh());
    }

    public function destroy(string $id)
    {
        $r = Responsable::find($id) ?? throw new NotFoundHttpException('Responsable introuvable');

        $refs = Signalement::where('id_responsable', $id)->count() + TypePanne::where('id_responsable', $id)->count() + User::where('id_responsable', $id)->count();
        if ($refs > 0) {
            throw ValidationException::withMessages(['id_responsable' => ['Ce responsable est encore utilisé (dossiers, affectation automatique ou comptes).']]);
        }
        $r->delete();

        return response()->noContent();
    }
}
