<?php

namespace App\Ai;

/**
 * Construit le prompt système : gabarit (resources/ai/prompt_systeme.md) + vocabulaire (vocabulaire.json)
 * + exemples few-shot (exemples.json). La version = "v1-" + empreinte du texte final, tracée dans analyses_ia.
 */
class PromptBuilder
{
    private ?string $prompt = null;

    public function construire(): string
    {
        return $this->prompt ??= strtr((string) file_get_contents(resource_path('ai/prompt_systeme.md')), [
            '{{VOCABULAIRE}}' => $this->vocabulaire(),
            '{{EXEMPLES}}' => $this->exemples(),
        ]);
    }

    public function version(): string
    {
        return 'v1-'.substr(sha1($this->construire()), 0, 8);
    }

    private function vocabulaire(): string
    {
        $lignes = [];
        foreach ($this->json('vocabulaire.json')['termes'] ?? [] as $t) {
            $lignes[] = "- {$t['mot']} : {$t['sens']}";
        }

        return implode("\n", $lignes);
    }

    private function exemples(): string
    {
        $blocs = [];
        foreach ($this->json('exemples.json')['exemples'] ?? [] as $e) {
            $blocs[] = 'Message : « '.$e['message']." »\nSortie : ".json_encode($e['sortie'], JSON_UNESCAPED_UNICODE);
        }

        return implode("\n\n", $blocs);
    }

    private function json(string $fichier): array
    {
        return json_decode((string) file_get_contents(resource_path('ai/'.$fichier)), true) ?? [];
    }
}
