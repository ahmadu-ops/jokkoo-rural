<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class VillageResource extends JsonResource
{
    public function toArray($request): array
    {
        $v = $this->resource;

        return [
            'code' => $v->code,
            'numero_ussd' => (int) $v->numero_ussd,
            'nom' => $v->nom_village,
            'latitude' => $v->latitude,
            'longitude' => $v->longitude,
            'distance_chef_lieu_km' => $v->distance_chef_lieu_km === null ? null : (float) $v->distance_chef_lieu_km,
        ];
    }
}
