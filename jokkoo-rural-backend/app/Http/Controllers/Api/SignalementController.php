<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AffecterRequest;
use App\Http\Requests\Api\ChangerStatutRequest;
use App\Http\Requests\Api\LierRequest;
use App\Http\Requests\Api\ListeSignalementsRequest;
use App\Http\Resources\SignalementDetailResource;
use App\Http\Resources\SignalementResource;
use App\Models\JournalAcces;
use App\Models\Responsable;
use App\Models\Signalement;
use App\Models\Village;
use App\Services\DoublonService;
use App\Services\SignalementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class SignalementController extends Controller
{
    public function __construct(private SignalementService $service, private DoublonService $doublons)
    {
    }

    public function index(ListeSignalementsRequest $request): JsonResponse
    {
        $v = $request->validated();
        $q = Signalement::query()->visiblePar($request->user())->with(['typeRef', 'village', 'responsable']);

        foreach (['village' => 'code_village', 'type' => 'type', 'statut' => 'statut', 'canal' => 'canal', 'responsable' => 'id_responsable'] as $param => $colonne) {
            if (! empty($v[$param])) {
                $q->where("signalements.$colonne", $v[$param]);
            }
        }
        if (! empty($v['du'])) {
            $q->where('signalements.date_reception', '>=', $v['du'].' 00:00:00');
        }
        if (! empty($v['au'])) {
            $q->where('signalements.date_reception', '<=', $v['au'].' 23:59:59');
        }
        if (! empty($v['q'])) {   // code, village ou équipement (jamais le texte des messages)
            $like = '%'.addcslashes($v['q'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('signalements.code', 'ilike', $like)
                ->orWhere('signalements.equipement', 'ilike', $like)
                ->orWhereIn('signalements.code_village', Village::where('nom_village', 'ilike', $like)->select('code')));
        }

        $sens = ($v['ordre'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $tri = $v['tri'] ?? 'date_reception';
        if ($tri === 'statut') {   // ordre logique du cycle de vie, pas alphabétique
            $q->orderByRaw("case signalements.statut when 'RECU' then 1 when 'RAPPELE' then 2 when 'REMONTE' then 3 else 4 end $sens");
        } else {
            $q->orderBy("signalements.$tri", $sens);
        }
        $q->orderBy('signalements.code', 'desc');

        $p = $q->paginate($v['par_page'] ?? 25, ['signalements.*'], 'page', $v['page'] ?? 1);

        return response()->json([
            'data' => SignalementResource::collection($p->getCollection())->resolve($request),
            'meta' => ['page' => $p->currentPage(), 'par_page' => $p->perPage(), 'total' => $p->total(), 'derniere_page' => $p->lastPage()],
        ]);
    }

    public function show(Request $request, string $code): SignalementDetailResource
    {
        $s = $this->charger($request, $code);
        if ($request->user()->peutVoirDetailEtatCivil()) {
            JournalAcces::noter($request->user(), $s, 'consultation');   // seulement si le détail est réellement montré
        }

        return new SignalementDetailResource($s);
    }

    public function statut(ChangerStatutRequest $request, string $code): SignalementDetailResource
    {
        $s = $this->charger($request, $code);
        Gate::authorize('changerStatut', $s);

        $this->service->changerStatut($s, $request->validated('statut'), $request->user()->email, $request->validated('commentaire'));
        JournalAcces::noter($request->user(), $s, 'changement_statut');

        return new SignalementDetailResource($this->charger($request, $code));
    }

    public function affecter(AffecterRequest $request, string $code): SignalementDetailResource
    {
        $s = $this->charger($request, $code);
        Gate::authorize('affecter', $s);

        // Un dossier d'état civil ne va qu'à un responsable d'état civil, et inversement
        $cible = Responsable::findOrFail($request->validated('id_responsable'));
        if ($s->estEtatCivil() !== ($cible->recoit === 'etat_civil')) {
            throw ValidationException::withMessages(['id_responsable' => [
                $s->estEtatCivil()
                    ? "Une naissance ou un décès ne peut être affecté qu'à l'agent d'état civil."
                    : "Une panne ne peut pas être affectée à l'agent d'état civil.",
            ]]);
        }

        $this->service->affecter($s, $cible->id_responsable, $request->user()->email);
        JournalAcces::noter($request->user(), $s, 'affectation');

        return new SignalementDetailResource($this->charger($request, $code));
    }

    public function lier(LierRequest $request, string $code): SignalementDetailResource
    {
        $enfant = $this->charger($request, $code);
        Gate::authorize('gererDoublons', $enfant);
        $parent = Signalement::visiblePar($request->user())->find($request->validated('code_parent'));

        $this->doublons->lier($enfant, $parent, $request->user());
        JournalAcces::noter($request->user(), $enfant, 'lien');

        return new SignalementDetailResource($this->charger($request, $code));
    }

    public function delier(Request $request, string $code): SignalementDetailResource
    {
        $enfant = $this->charger($request, $code);
        Gate::authorize('gererDoublons', $enfant);

        $this->doublons->delier($enfant, $request->user());
        JournalAcces::noter($request->user(), $enfant, 'delien');

        return new SignalementDetailResource($this->charger($request, $code));
    }

    /** Un dossier hors du périmètre de l'utilisateur répond 404 (on ne révèle pas qu'il existe). */
    private function charger(Request $request, string $code): Signalement
    {
        return Signalement::visiblePar($request->user())
            ->with(['typeRef', 'village', 'responsable', 'relais', 'historique'])
            ->find($code) ?? throw new NotFoundHttpException('Signalement introuvable');
    }
}
