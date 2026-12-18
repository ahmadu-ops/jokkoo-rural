// Carte des villages : fonctionne SANS Internet (fond sable + polygone de la commune).
// Les tuiles OpenStreetMap sont un plus : si elles ne chargent pas, rien ne s'affiche en erreur.
import { Fragment, useMemo } from 'react';
import { CircleMarker, GeoJSON, MapContainer, Popup, TileLayer, Tooltip } from 'react-leaflet';
import { Link } from 'react-router-dom';
import type { LatLngBoundsExpression, PathOptions } from 'leaflet';
import type { CommuneFeature, Couleur, VillagesGeoJSON } from '../api/types';

const COULEURS: Record<Couleur, string> = { gris: '#9AA3AB', rouge: '#D9412B', orange: '#E8920C', vert: '#2A9D5C' };
const RAYONS: Record<Couleur, number> = { gris: 5, rouge: 8, orange: 8, vert: 8 };
const CODE_MAIRIE = 'NDG-36'; // Ndiédieng

const styleCommune: PathOptions = { fillColor: '#EFE7D8', fillOpacity: 1, color: '#143B29', weight: 1.5 };

export default function CarteVillages({ villages, commune }: { villages: VillagesGeoJSON; commune?: CommuneFeature }) {
  const bornes = useMemo<LatLngBoundsExpression>(() => {
    // GeoJSON = [longitude, latitude] ; Leaflet = [latitude, longitude]
    const pts = villages.features.map((f) => [f.geometry.coordinates[1], f.geometry.coordinates[0]] as [number, number]);
    const lats = pts.map((p) => p[0]); const lons = pts.map((p) => p[1]);
    return [[Math.min(...lats) - 0.01, Math.min(...lons) - 0.01], [Math.max(...lats) + 0.01, Math.max(...lons) + 0.01]];
  }, [villages]);

  // Trier pour dessiner les points colorés au-dessus des gris
  const ordonnes = useMemo(() => [...villages.features].sort((a, b) => RAYONS[a.properties.couleur] - RAYONS[b.properties.couleur]), [villages]);
  const mairie = villages.features.find((f) => f.properties.code === CODE_MAIRIE);

  return (
    <MapContainer bounds={bornes} className="h-full w-full rounded-xl" scrollWheelZoom aria-label="Carte des villages de la commune">
      <TileLayer url="https://tile.openstreetmap.org/{z}/{x}/{y}.png" attribution="© OpenStreetMap" opacity={0.55} errorTileUrl="" />
      {commune && <GeoJSON key="commune" data={commune as never} style={() => styleCommune} interactive={false} />}

      {ordonnes.map((f) => {
        const p = f.properties;
        const pos: [number, number] = [f.geometry.coordinates[1], f.geometry.coordinates[0]];
        const c = p.couleur;
        return (
          <Fragment key={p.code}>
            {c === 'rouge' && <CircleMarker center={pos} radius={8} interactive={false} pathOptions={{ className: 'point-rouge-halo', color: COULEURS.rouge, fillColor: COULEURS.rouge, fillOpacity: 0.5, weight: 0 }} />}
            <CircleMarker center={pos} radius={RAYONS[c]} pathOptions={{ color: '#fff', weight: 1.5, fillColor: COULEURS[c], fillOpacity: 1 }}>
              <Popup>
                <div className="min-w-[180px] text-sm">
                  <div className="text-base font-semibold">{p.nom}</div>
                  <div className="text-xs text-ink-600">N° USSD {p.numero_ussd}</div>
                  <div className="mt-2">{p.pannes_en_cours} panne{p.pannes_en_cours > 1 ? 's' : ''} en cours</div>
                  <div>{p.etat_civil_a_traiter} pré-déclaration{p.etat_civil_a_traiter > 1 ? 's' : ''} à traiter</div>
                  <Link to={`/dossiers?village=${encodeURIComponent(p.code)}`} className="mt-3 inline-block rounded-lg bg-brand-900 px-3 py-1.5 text-xs font-medium !text-white no-underline">Voir les dossiers</Link>
                </div>
              </Popup>
            </CircleMarker>
          </Fragment>
        );
      })}

      {mairie && (
        <CircleMarker center={[mairie.geometry.coordinates[1], mairie.geometry.coordinates[0]]} radius={14} interactive={false} pathOptions={{ color: '#143B29', weight: 2, fill: false }}>
          <Tooltip permanent direction="bottom" offset={[0, 14]} className="etiquette-mairie">Mairie</Tooltip>
        </CircleMarker>
      )}
    </MapContainer>
  );
}
