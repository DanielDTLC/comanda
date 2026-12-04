import '@fontsource/bowlby-one/latin-400.css';
import '@fontsource/ibm-plex-sans/latin-400.css';
import '@fontsource/ibm-plex-sans/latin-500.css';
import '@fontsource/ibm-plex-sans/latin-600.css';
import { StrictMode, lazy, Suspense, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { session } from './api';
import { registerWorker } from './pwa';
import { HOME, Shell } from './Shell';
import type { Role } from './types';
import { Skeleton } from './ui';
import './styles.css';

// Cada pantalla se descarga al abrirla: quien solo pide comida no carga los reportes.
const Login = lazy(() => import('./pages/Login'));
const Menu = lazy(() => import('./pages/Menu'));
const Orders = lazy(() => import('./pages/Orders'));
const OrderDetail = lazy(() => import('./pages/OrderDetail'));
const Board = lazy(() => import('./pages/Board'));
const Deliveries = lazy(() => import('./pages/Deliveries'));
const Sales = lazy(() => import('./pages/Sales'));
const Inventory = lazy(() => import('./pages/Inventory'));
const Products = lazy(() => import('./pages/Products'));
const Invoices = lazy(() => import('./pages/Invoices'));
const Cash = lazy(() => import('./pages/Cash'));
const Staff = lazy(() => import('./pages/Staff'));
const Audit = lazy(() => import('./pages/Audit'));

// Tras un despliegue, una pestaña abierta pide archivos que ya no existen: se recarga una vez para tomar la versión nueva.
window.addEventListener('vite:preloadError', (event) => {
  const last = Number(sessionStorage.getItem('reloaded') ?? 0);
  if (Date.now() - last < 10000) return;
  event.preventDefault();
  sessionStorage.setItem('reloaded', String(Date.now()));
  window.location.reload();
});

function Only({ roles, children }: { roles?: Role[]; children: ReactNode }) {
  const user = session.user;
  if (!user) return <Navigate to="/entrar" replace />;
  if (roles && !roles.includes(user.role)) return <Navigate to={HOME[user.role]} replace />;
  return <Shell user={user}>{children}</Shell>;
}

const Home = () => <Navigate to={session.user ? HOME[session.user.role] : '/entrar'} replace />;

registerWorker();

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <BrowserRouter>
      <Suspense fallback={<div className="boot"><Skeleton /></div>}>
        <Routes>
          <Route path="/entrar" element={<Login />} />
          <Route path="/menu" element={<Only roles={['CUSTOMER']}><Menu /></Only>} />
          <Route path="/pedidos" element={<Only><Orders /></Only>} />
          <Route path="/pedidos/:id" element={<Only><OrderDetail /></Only>} />
          <Route path="/tablero" element={<Only roles={['ADMIN', 'CASHIER', 'KITCHEN']}><Board /></Only>} />
          <Route path="/entregas" element={<Only roles={['DRIVER']}><Deliveries /></Only>} />
          <Route path="/ventas" element={<Only roles={['ADMIN', 'AUDITOR']}><Sales /></Only>} />
          <Route path="/inventario" element={<Only roles={['ADMIN', 'AUDITOR', 'CASHIER', 'KITCHEN']}><Inventory /></Only>} />
          <Route path="/productos" element={<Only roles={['ADMIN']}><Products /></Only>} />
          <Route path="/caja" element={<Only roles={['ADMIN', 'CASHIER', 'AUDITOR']}><Cash /></Only>} />
          <Route path="/facturas" element={<Only roles={['ADMIN', 'CASHIER', 'AUDITOR']}><Invoices /></Only>} />
          <Route path="/equipo" element={<Only roles={['ADMIN']}><Staff /></Only>} />
          <Route path="/auditoria" element={<Only roles={['ADMIN', 'AUDITOR']}><Audit /></Only>} />
          <Route path="*" element={<Home />} />
        </Routes>
      </Suspense>
    </BrowserRouter>
  </StrictMode>,
);
