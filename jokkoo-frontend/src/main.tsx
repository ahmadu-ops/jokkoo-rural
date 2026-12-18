import React from 'react';
import ReactDOM from 'react-dom/client';
import { BrowserRouter, Navigate, Outlet, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { Toaster } from 'sonner';
import 'leaflet/dist/leaflet.css';
import './styles/index.css';
import { AuthProvider, useAuth } from './auth/AuthContext';
import Layout from './components/Layout';
import Login from './pages/Login';
import Carte from './pages/Carte';
import Dossiers from './pages/Dossiers';
import AVerifier from './pages/AVerifier';
import Bilan from './pages/Bilan';
import Admin from './pages/Admin';
import { PageIntrouvable, PageInterdite } from './pages/Erreurs';
import { Squelette } from './components/ui';
import { ErreurApiClient } from './api/client';

const qc = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 10_000,
      refetchOnWindowFocus: false,
      // Pas de nouvelle tentative sur les erreurs « métier » (401/403/404/422)
      retry: (n, e) => (e instanceof ErreurApiClient && e.statut >= 400 ? false : n < 2),
    },
  },
});

/** Routes protégées : sans session → connexion ; `droit` optionnel → page 403 */
function Protegee({ droit }: { droit?: 'voir_a_verifier' | 'gerer_referentiels' }) {
  const { moi, chargement } = useAuth();
  if (chargement) return <div className="space-y-3 p-8"><Squelette className="h-8 w-64" /><Squelette className="h-64" /></div>;
  if (!moi) return <Navigate to="/connexion" replace />;
  if (droit && !moi.droits[droit]) return <PageInterdite />;
  return <Outlet />;
}

ReactDOM.createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <QueryClientProvider client={qc}>
      <AuthProvider>
        <BrowserRouter>
          <Routes>
            <Route path="/connexion" element={<Login />} />
            <Route element={<Protegee />}>
              <Route element={<Layout />}>
                <Route index element={<Carte />} />
                <Route path="dossiers" element={<Dossiers />} />
                <Route path="dossiers/:code" element={<Dossiers />} />
                <Route path="bilan" element={<Bilan />} />
                <Route element={<Protegee droit="voir_a_verifier" />}><Route path="a-verifier" element={<AVerifier />} /></Route>
                <Route element={<Protegee droit="gerer_referentiels" />}><Route path="administration" element={<Admin />} /></Route>
                <Route path="*" element={<PageIntrouvable />} />
              </Route>
            </Route>
          </Routes>
        </BrowserRouter>
        <Toaster position="top-right" richColors closeButton />
      </AuthProvider>
    </QueryClientProvider>
  </React.StrictMode>,
);
