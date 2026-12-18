<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class RelaisResource extends JsonResource
{
    public function toArray($request): array
    {
        $r = $this->resource;

        return [
            'id_relais' => $r->id_relais,
            'nom_relais' => $r->nom_relais,
            'role' => $r->role,
            'priorite' => $r->priorite === null ? null : (int) $r->priorite,
            'code_village' => $r->code_village,
            'telephone' => $r->telephone,
            'actif' => $r->actif === 'oui',          // la base fournie stocke "oui"/"non"
        ];
    }
}
