<?php

namespace App\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Classification par l'API Gemini (REST generateContent), appelée UNIQUEMENT depuis le backend.
 * - ne reçoit QUE le texte du SMS (pas de numéro, pas de nom de relais) ;
 * - sortie JSON forcée (responseMimeType + responseSchema), température 0 ;
 * - timeout AI_TIMEOUT, un nouvel essai en cas d'erreur réseau, 429 ou 5xx ;
 * - la clé passe par l'en-tête x-goog-api-key : jamais dans l'URL, jamais journalisée.
 */
class GeminiProvider implements AiProvider
{
    public function __construct(private PromptBuilder $prompt)
    {
    }

    public function modele(): string
    {
        return (string) config('jokkoo.ai.model');
    }

    public function versionPrompt(): string
    {
        return $this->prompt->version();
    }

    public function classifier(string $texte, array $contexte = []): ResultatClassification
    {
        $cle = (string) config('jokkoo.ai.api_key');
        if ($cle === '') {
            throw new AiException('Clé API Gemini absente (GEMINI_API_KEY).');
        }

        $url = rtrim((string) config('jokkoo.ai.endpoint'), '/').'/models/'.$this->modele().':generateContent';
        $reponse = null;
        $erreur = 'échec de l\'appel';

        for ($essai = 1; $essai <= 2; $essai++) {          // 1 appel + 1 nouvel essai
            try {
                $r = Http::withHeaders(['x-goog-api-key' => $cle])
                    ->timeout((int) config('jokkoo.ai.timeout'))
                    ->acceptJson()
                    ->post($url, $this->corps($texte));

                if ($r->successful()) {
                    $reponse = $r;
                    break;
                }
                $erreur = 'HTTP '.$r->status();
                if (! in_array($r->status(), [429, 500, 502, 503, 504], true)) {
                    break;   // erreur définitive (clé refusée, requête invalide...) : inutile de réessayer
                }
            } catch (ConnectionException $e) {
                $erreur = 'connexion ou délai dépassé';
            }
        }

        if ($reponse === null) {
            throw new AiException('Gemini : '.$erreur);
        }

        return ResultatClassification::depuisSortie($this->extraire($reponse), 'IA', $this->modele(), $this->versionPrompt());
    }

    private function corps(string $texte): array
    {
        $config = [
            'temperature' => 0,
            'responseMimeType' => 'application/json',
            'responseSchema' => $this->schema(),
        ];
        if (config('jokkoo.ai.thinking_budget') !== null) {
            $config['thinkingConfig'] = ['thinkingBudget' => (int) config('jokkoo.ai.thinking_budget')];
        }

        return [
            'systemInstruction' => ['parts' => [['text' => $this->prompt->construire()]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $texte]]]],   // uniquement le texte du SMS
            'generationConfig' => $config,
        ];
    }

    private function schema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'intention' => ['type' => 'STRING', 'enum' => ResultatClassification::INTENTIONS],
                // pas d'enum ici (valeur null possible) : validé côté serveur
                'equipement' => ['type' => 'STRING', 'nullable' => true],
                'village_cite' => ['type' => 'STRING', 'nullable' => true],
                'langue' => ['type' => 'STRING', 'enum' => ResultatClassification::LANGUES],
                'confiance' => ['type' => 'NUMBER'],
                'resume_fr' => ['type' => 'STRING'],
            ],
            'required' => ['intention', 'equipement', 'village_cite', 'langue', 'confiance', 'resume_fr'],
            'propertyOrdering' => ['intention', 'equipement', 'village_cite', 'langue', 'confiance', 'resume_fr'],
        ];
    }

    /** @throws AiException */
    private function extraire(Response $r): array
    {
        $json = $r->json();
        if (isset($json['promptFeedback']['blockReason'])) {
            throw new AiException('Gemini a bloqué la requête ('.$json['promptFeedback']['blockReason'].').');
        }

        $texte = '';
        foreach ($json['candidates'][0]['content']['parts'] ?? [] as $partie) {
            if (empty($partie['thought']) && isset($partie['text'])) {
                $texte .= $partie['text'];
            }
        }
        $texte = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($texte)));   // si jamais des balises ```json
        if ($texte === '') {
            throw new AiException('Réponse Gemini vide.');
        }

        $sortie = json_decode($texte, true);
        if (! is_array($sortie)) {
            throw new AiException('Réponse Gemini : JSON invalide.');
        }

        return $sortie;
    }
}
