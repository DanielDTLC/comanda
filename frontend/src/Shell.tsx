import { useEffect, useState, type ReactNode } from 'react';
import { NavLink, useLocation, useNavigate } from 'react-router-dom';
import { api, session, useTiming } from './api';
import { ROLE } from './format';
import type { Role, User } from './types';
import { Icon, Logo, initials, type IconName } from './ui';

export const HOME: Record<Role, string> = {
  ADMIN: '/tablero', CASHIER: '/tablero', KITCHEN: '/tablero', DRIVER: '/entregas', AUDITOR: '/ventas', CUSTOMER: '/menu',
};

const NAV: { to: string; label: string; icon: IconName; roles: Role[] }[] = [
  { to: '/menu', label: 'Menú', icon: 'menu', roles: ['CUSTOMER'] },
  { to: '/tablero', label: 'Tablero', icon: 'board', roles: ['ADMIN', 'CASHIER', 'KITCHEN'] },
  { to: '/entregas', label: 'Entregas', icon: 'moto', roles: ['DRIVER'] },
  { to: '/pedidos', label: 'Pedidos', icon: 'order', roles: ['ADMIN', 'CASHIER', 'KITCHEN', 'DRIVER', 'AUDITOR', 'CUSTOMER'] },
  { to: '/caja', label: 'Cierre de caja', icon: 'cash', roles: ['ADMIN', 'CASHIER', 'AUDITOR'] },
  { to: '/facturas', label: 'Facturas', icon: 'invoice', roles: ['ADMIN', 'CASHIER', 'AUDITOR'] },
  { to: '/inventario', label: 'Inventario', icon: 'box', roles: ['ADMIN', 'AUDITOR', 'CASHIER', 'KITCHEN'] },
  { to: '/ventas', label: 'Ventas', icon: 'chart', roles: ['ADMIN', 'AUDITOR'] },
  { to: '/productos', label: 'Productos', icon: 'dish', roles: ['ADMIN'] },
  { to: '/equipo', label: 'Equipo', icon: 'people', roles: ['ADMIN'] },
  { to: '/auditoria', label: 'Auditoría', icon: 'shield', roles: ['ADMIN', 'AUDITOR'] },
];

/** Tiempo real de la última respuesta, separado en servidor y base de datos. */
function Latency() {
  const t = useTiming();
  if (!t.total) return null;
  return (
    <dl className="latency num" title="Última respuesta de la API">
      <div><dt>Respuesta</dt><dd>{Math.round(t.total)} ms</dd></div>
      <div><dt>Servidor</dt><dd>{Math.round(t.app)} ms</dd></div>
      <div><dt>Base de datos</dt><dd>{t.db.toFixed(1)} ms</dd></div>
      <div><dt>Consultas</dt><dd>{parseInt(t.queries) || 0}</dd></div>
    </dl>
  );
}

export function Shell({ user, children }: { user: User; children: ReactNode }) {
  const [open, setOpen] = useState(false);
  const navigate = useNavigate();
  const { slow } = useTiming();
  const { pathname } = useLocation();
  useEffect(() => { window.scrollTo(0, 0); }, [pathname]);

  const logout = () => {
    void api('/auth/logout', { method: 'POST' }).catch(() => {});
    session.end();
    navigate('/entrar');
  };

  return (
    <div className="app" data-role={user.role}>
      <aside className={open ? 'sidebar open' : 'sidebar'}>
        <div className="brand">
          <Logo />
          <span>Comanda</span>
          <button type="button" className="btn menu-toggle" aria-expanded={open} aria-controls="nav" onClick={() => setOpen(!open)}>
            {open ? 'Cerrar' : 'Secciones'}
          </button>
        </div>
        <div className="sidebar-body" id="nav">
          <nav aria-label="Secciones">
            {NAV.filter((n) => n.roles.includes(user.role)).map((n) => (
              <NavLink key={n.to} to={n.to} className="nav-item" onClick={() => setOpen(false)}><Icon name={n.icon} />{n.label}</NavLink>
            ))}
          </nav>
          <div className="sidebar-foot">
            <Latency />
            <div className="who">
              <span className="avatar" aria-hidden="true">{initials(user.name)}</span>
              <div>
                <strong>{user.name}</strong>
                {user.name !== ROLE[user.role] && <small>{ROLE[user.role]}</small>}
              </div>
              <button type="button" className="link" onClick={logout}>Salir</button>
            </div>
          </div>
        </div>
      </aside>
      <main className="sheet">
        {slow && <p className="waking" role="status">El servidor está tardando en responder, puede que recién esté arrancando. Seguimos intentando.</p>}
        {children}
      </main>
    </div>
  );
}
