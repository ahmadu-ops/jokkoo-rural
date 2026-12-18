<?php

namespace App\Services;

use App\Exceptions\TransitionInvalide;
use App\Models\Responsable;
use App\Models\Signalement;
use App\Models\TypePanne;
use App\Models\TypeSignalement;
use App\Models\Village;
use App\Support\Temps;
use Illuminate\Support\Facades\DB;

/**
 * Rappel (RECU ≥ RAPPEL_JOURS) puis escalade (RECU/RAPPELE ≥ ESCALADE_JOURS) des dossiers sans suite.
 * Idempotent : un dossier déjà passé au statut visé n'est jamais retraité. Les doublons rattachés sont ignorés
 * (seul le dossier parent est relancé). SMS sans aucun détail d'état civil (code, type, village).
 */
class EscaladeService
{
    public function __construct(private SignalementService $signalements, private SmsOutbox $sms, private Textes $textes)
    {
    }

    /** @return array{rappels: string[], escalades: string[]} codes concernés */
    public function executer(bool $simulation = false): array
    {
        $rappelJ = (int) config('jokkoo.rappel_jours');
        $escJ = (int) config('jokkoo.escalade_jours');
        $res = ['rappels' => [], 'escalades' => []];

        foreach ($this->candidats(['RECU', 'RAPPELE'], $escJ) as $s) {
            if (! $simulation) {
                try {
                    $this->signalements->changerStatut($s, 'REMONTE', 'systeme', "Sans suite depuis $escJ jours", true);
                } catch (TransitionInvalide) {
                    continue;   // traité entre-temps
                }
                $this->notifier($s, 'sms_escalade', ['jours' => $escJ, 'responsable' => Responsable::find($s->id_responsable)?->fonction ?? $s->id_responsable],
                    Responsable::where('recoit', 'escalade')->first());
            }
            $res['escalades'][] = $s->code;
        }

        foreach ($this->candidats(['RECU'], $rappelJ) as $s) {
            if (in_array($s->code, $res['escalades'], true)) {
                continue;
            }
            if (! $simulation) {
                try {
                    $this->signalements->changerStatut($s, 'RAPPELE', 'systeme', "Sans suite depuis $rappelJ jours", true);
                } catch (TransitionInvalide) {
                    continue;
                }
                $this->notifier($s, 'sms_rappel', ['jours' => $rappelJ], Responsable::find($s->id_responsable));
            }
            $res['rappels'][] = $s->code;
        }

        return $res;
    }

    private function candidats(array $statuts, int $jours)
    {
        $limite = now()->subSeconds((int) round(Temps::minutes($jours) * 60))->format('Y-m-d H:i:s');
        $q = Signalement::query()->whereIn('statut', $statuts)
            ->whereNotExists(fn ($w) => $w->select(DB::raw(1))->from('signalement_liens')->whereColumn('signalement_liens.code_enfant', 'signalements.code'));

        $t0 = Temps::debutDemo();
        $t0 ? $q->whereRaw('greatest(date_reception, ?) <= ?', [$t0->format('Y-m-d H:i:s'), $limite])
            : $q->where('date_reception', '<=', $limite);

        return $q->orderBy('date_reception')->get();
    }

    private function notifier(Signalement $s, string $cle, array $params, ?Responsable $destinataire): void
    {
        if (! $destinataire?->telephone) {
            return;
        }
        $libelle = $s->type === 'PAN'
            ? TypePanne::where('type_equipement', $s->equipement)->value('libelle')
            : TypeSignalement::where('code', $s->type)->value('libelle');

        $this->sms->envoyer($destinataire->telephone, $this->textes->t($cle, $params + [
            'code' => $s->code, 'libelle' => $libelle, 'village' => Village::where('code', $s->code_village)->value('nom_village'),
        ]), $s->code);
    }
}
