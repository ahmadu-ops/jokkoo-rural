<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RejeterRequest;
use App\Http\Requests\Api\ValiderRequest;
use App\Http\Resources\SignalementDetailResource;
use App\Models\AnalyseIa;
use App\Models\HistoriqueStatut;
use App\Models\JournalAcces;
use App\Models\MessageAVerifier;
use App\Models\Relais;
use App\Models\Village;
use App\Services\SignalementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Messages que le système n'a pas osé classer seul. Aucun dossier n'existe tant qu'un agent n'a pas validé. */
class AVerifierController extends Controller
{
    public function __construct(private SignalementService $signalements)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $parPage = min(100, max(1, (int) $request->query('par_page', 25)));

        $p = MessageAVerifier::with('message')->where('statut', 'a_traiter')
            ->orderByDesc('created_at')->orderByDesc('id_message')
            ->paginate($parPage, ['*'], 'page', $page);

        // Dernière analyse exploitable de chaque message (IA, ou repli mots-clés si l'IA a échoué)
        $ids = $p->getCollection()->pluck('id_message');
        $analyses = AnalyseIa::whereIn('id_message', $ids)->whereNotNull('intention')->orderBy('id')->get()->keyBy('id_message');
        $villages = Village::whereIn('code', $p->getCollection()->pluck('code_village')->filter())->pluck('nom_village', 'code');

        return response()->json([
            'data' => $p->getCollection()->map(function (MessageAVerifier $i) use ($analyses, $villages) {
                $a = $analyses->get($i->id_message);

                return [
                    'id' => $i->id_message,
                    'date' => $i->message?->date?->toIso8601String(),
                    'telephone' => $i->message?->telephone,
                    'code_village' => $i->code_village,
                    'village' => $villages[$i->code_village] ?? null,
                    'texte' => $i->message?->texte,
                    'raison' => $i->raison,
                    'analyse' => $a ? [
                        'intention' => $a->intention,
                        'equipement' => $a->equipement,
                        'confiance' => $a->confiance,
                        'resume_fr' => $a->sortie_json['resume_fr'] ?? null,
                        'village_cite' => $a->sortie_json['village_cite'] ?? null,
                    ] : null,
                ];
            })->values()->all(),
            'meta' => ['page' => $p->currentPage(), 'par_page' => $p->perPage(), 'total' => $p->total(), 'derniere_page' => $p->lastPage()],
        ]);
    }

    /** Un agent tranche : crée le signalement (lu_par = AGENT) et enregistre la correction humaine. */
    public function valider(ValiderRequest $request, int $id): JsonResponse
    {
        $item = $this->aTraiter($id);
        $v = $request->validated();

        $codeVillage = $v['code_village'] ?? $item->code_village;
        if (! $codeVillage) {
            throw ValidationException::withMessages(['code_village' => ["Obligatoire : le numéro de l'expéditeur est inconnu."]]);
        }

        $message = $item->message;
        $relais = Relais::where('telephone', $message->telephone)->first();

        $signalement = DB::transaction(function () use ($request, $item, $v, $codeVillage, $message, $relais) {
            $s = $this->signalements->creer([
                'type' => $v['type'],
                'equipement' => $v['type'] === 'PAN' ? $v['equipement'] : null,
                'code_village' => $codeVillage,
                'id_relais' => $relais?->id_relais,
                'telephone' => $message->telephone,
                'canal' => 'SMS',
                'texte' => $message->texte,
                'lu_par' => 'AGENT',
                'relais_verifie' => $relais !== null,
            ]);

            $message->update(['code_signalement' => $s->code]);
            $item->update([
                'statut' => 'valide', 'code_signalement' => $s->code, 'commentaire' => $v['commentaire'] ?? null,
                'traite_par' => $request->user()->id, 'traite_at' => now(),
            ]);
            $this->enregistrerCorrection($item->id_message, $message->texte, $s->code, [
                'decision' => 'valide', 'type' => $v['type'], 'equipement' => $v['type'] === 'PAN' ? $v['equipement'] : null,
                'code_village' => $codeVillage, 'commentaire' => $v['commentaire'] ?? null,
                'par' => $request->user()->email, 'le' => now()->toIso8601String(),
            ]);
            HistoriqueStatut::create([
                'code_signalement' => $s->code, 'acteur' => $request->user()->email, 'action' => 'validation_agent',
                'ancien_statut' => 'RECU', 'nouveau_statut' => 'RECU', 'commentaire' => "Validé depuis « à vérifier » (raison : {$item->raison})",
            ]);

            return $s;
        });

        JournalAcces::noter($request->user(), $signalement, 'validation');
        $signalement = \App\Models\Signalement::with(['typeRef', 'village', 'responsable', 'relais', 'historique'])->find($signalement->code);

        return (new SignalementDetailResource($signalement))->response()->setStatusCode(201);
    }

    public function rejeter(RejeterRequest $request, int $id)
    {
        $item = $this->aTraiter($id);

        DB::transaction(function () use ($request, $item) {
            $item->update([
                'statut' => 'rejete', 'commentaire' => $request->validated('commentaire'),
                'traite_par' => $request->user()->id, 'traite_at' => now(),
            ]);
            $this->enregistrerCorrection($item->id_message, $item->message->texte, null, [
                'decision' => 'rejete', 'commentaire' => $request->validated('commentaire'),
                'par' => $request->user()->email, 'le' => now()->toIso8601String(),
            ]);
        });

        return response()->noContent();
    }

    private function aTraiter(int $id): MessageAVerifier
    {
        $item = MessageAVerifier::with('message')->find($id) ?? throw new NotFoundHttpException('Message introuvable');
        if ($item->statut !== 'a_traiter') {
            throw ValidationException::withMessages(['id' => ['Ce message a déjà été traité.']]);
        }

        return $item;
    }

    /** Correction humaine => analyses_ia.correction_humaine (sert à mesurer puis améliorer l'IA). */
    private function enregistrerCorrection(int $idMessage, string $texte, ?string $codeSignalement, array $correction): void
    {
        $json = json_encode($correction, JSON_UNESCAPED_UNICODE);
        $n = AnalyseIa::where('id_message', $idMessage)->update(['correction_humaine' => $json, 'code_signalement' => $codeSignalement]);

        if ($n === 0) {   // message sans analyse (numéro inconnu) : on garde quand même la décision humaine
            AnalyseIa::create([
                'id_message' => $idMessage, 'code_signalement' => $codeSignalement, 'modele' => 'agent', 'version_prompt' => 'humain',
                'entree' => $texte, 'correction_humaine' => $correction,
            ]);
        }
    }
}
