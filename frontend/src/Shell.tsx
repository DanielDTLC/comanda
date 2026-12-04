import { useEffect, useState, type ReactNode } from 'react';
import { NavLink, useLocation, useNavigate } from 'react-router-dom';
import { api, session, useTiming } from './api';
import { ROLE } from './format';
import { InstallButton, useOnline, useThemeColor } from './pwa';
import type { Role, User } from './types';
import { Icon, Logo, initials, type IconName } from './ui';

export const HOME: Record<Role, string> = {
  ADMIN: '/tablero', CASHIER: '/tablero', KITCHEN: '/tablero', DRIVER: '/entregas', AUDITOR: '/ventas', CUSTOMER: '/menu',
};

const NAV: { to: string; label: string; short?: string; icon: IconName; roles: Role[] }[] = [
  { to: '/menu', label: 'Menú', icon: 'menu', roles: ['CUSTOMER'] },
  { to: '/tablero', label: 'Tablero', icon: 'board', roles: ['ADMIN', 'CASHIER', 'KITCHEN'] },
  { to: '/entregas', label: 'Entregas', icon: 'moto', roles: ['DRIVER'] },
  { to: '/pedidos', label: 'Pedidos', icon: 'order', roles: ['ADMIN', 'CASHIER', 'KITCHEN', 'DRIVER', 'AUDITOR', 'CUSTOMER'] },
  { to: '/caja', label: 'Cierre de caja', short: 'Caja', icon: 'cash', roles: ['ADMIN', 'CASHIER', 'AUDITOR'] },
  { to: '/facturas', label: 'Facturas', icon: 'invoice', roles: ['ADMIN', 'CASHIER', 'AUDITOR'] },
  { to: '/inventario', label: 'Inventario', icon: 'box', roles: ['ADMIN', 'AUDITOR', 'CASHIER', 'KITCHEN'] },
  { to: '/ventas', label: 'Ventas', icon: 'chart', roles: ['ADMIN', 'AUDITOR'] },
  { to: '/productos', label: 'Productos', icon: 'dish', roles: ['ADMIN'] },
  { to: '/equipo', label: 'Equipo', icon: 'people', roles: ['ADMIN'] },
  { to: '/auditoria', label: 'Auditoría', icon: 'shield', roles: ['ADMIN', 'AUDITOR'] },
];

/** El mismo color que --field en la hoja de estilos */
const COLOR: Record<Role, string> = { CUSTOMER: '#8a1f4f', CASHIER: '#17563f', KITCHEN: '#4a1d10', DRIVER: '#1b4276', ADMIN: '#2a1c24', AUDITOR: '#3b474f' };
const TABS = 4;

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
  const online = useOnline();
  const items = NAV.filter((n) => n.roles.includes(user.role));
  const hidden = items.slice(TABS);
  useThemeColor(COLOR[user.role]);
  useEffect(() => {
    window.scrollTo(0, 0);
    setOpen(false);
  }, [pathname]);
  useEffect(() => {
    if (!open) return;
    const close = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
    window.addEventListener('keydown', close);
    return () => window.removeEventListener('keydown', close);
  }, [open]);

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
        </div>
        <div className="sidebar-body" id="nav">
          <nav aria-label="Secciones">
            {items.map((n) => (
              <NavLink key={n.to} to={n.to} className="nav-item" onClick={() => setOpen(false)}><Icon name={n.icon} />{n.label}</NavLink>
            ))}
          </nav>
          <div className="sidebar-foot">
            <InstallButton />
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
      {open && <div className="shade" onClick={() => setOpen(false)} aria-hidden="true" />}
      <main className="sheet">
        {!online && <p className="offline" role="status">Sin conexión. Puedes ver lo que ya cargaste; los cambios se podrán enviar cuando vuelva el internet.</p>}
        {online && slow && <p className="waking" role="status">El servidor está tardando en responder, puede que recién esté arrancando. Seguimos intentando.</p>}
        {children}
      </main>
      <nav className="tabbar" aria-label="Secciones principales">
        {items.slice(0, TABS).map((n) => <NavLink key={n.to} to={n.to} onClick={() => setOpen(false)}><Icon name={n.icon} size={22} />{n.short ?? n.label}</NavLink>)}
        <button type="button" className={open || hidden.some((n) => pathname.startsWith(n.to)) ? 'active' : undefined} aria-expanded={open} aria-controls="nav" onClick={() => setOpen(!open)}>
          <Icon name={hidden.length ? 'more' : 'user'} size={22} />{hidden.length ? 'Más' : 'Cuenta'}
        </button>
      </nav>
    </div>
  );
}
