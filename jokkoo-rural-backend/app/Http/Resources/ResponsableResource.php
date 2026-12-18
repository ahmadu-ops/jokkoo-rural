<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ResponsableResource extends JsonResource
{
    public function toArray($request): array
    {
        $r = $this->resource;

        return [
            'id_responsable' => $r->id_responsable,
            'recoit' => $r->recoit,
            'fonction' => $r->fonction,
            'structure' => $r->structure,
            'nom' => $r->nom,
            'telephone' => $r->telephone,
        ];
    }
}
