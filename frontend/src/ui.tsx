import { useEffect, useState, type ReactNode } from 'react';
import { api } from './api';
import { PROMISE_MIN, duration, minutesSince } from './format';
import type { Branch, Category, Order } from './types';

export function Logo() {
  return (
    <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true">
      <path fill="var(--accent)" d="M4 2h16v20l-3-2-2.500 2-2.500-2-2.500 2L7 20l-3 2z" />
      <path stroke="#fff" strokeWidth="2" d="M8 8h8M8 13h5" />
    </svg>
  );
}

const ICONS = {
  menu: 'M7 3v7a2 2 0 0 1-4 0V3M5 12v9M17 21V3c-3 1-4 5-4 10h4',
  board: 'M2 4h20M5 4v12l2-1.5L9 16V4M14 4v9l2-1.5L18 13V4',
  moto: 'M5.5 20a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM18.5 20a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM8.5 17h6l-2-6H4M14 6h3l1.5 8M4 7h5v4',
  order: 'M5 3h14v18l-2.300-1.5L14.300 21 12 19.5 9.7 21l-2.400-1.5L5 21ZM9 8h6M9 12h6',
  cash: 'M2 6h20v12H2ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM5.5 9v.01M18.5 15v.01',
  invoice: 'M6 3h8l4 4v14H6ZM14 3v4h4M9 12h6M9 16h4',
  box: 'M3 8l9-5 9 5v8l-9 5-9-5ZM3 8l9 5 9-5M12 13v8',
  chart: 'M4 21V11M10 21V4M16 21v-7M22 21H2',
  dish: 'M3 17h18M5 17a7 7 0 0 1 14 0M12 10V7M2 20h20',
  people: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6M16 4.5a3.5 3.5 0 0 1 0 6M18 14.5c2.3.7 3.5 2.7 3.5 5.5',
  shield: 'M12 3l8 3v6c0 5-3.5 7.5-8 9-4.5-1.5-8-4-8-9V6ZM8.5 12l2.5 2.5 4.5-5',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  fire: 'M12 21c4 0 6.5-2.5 6.5-6 0-4.5-4-6-4-11-3 1.5-5 4.5-5 7.5-1-.500-1.5-1.5-1.5-2.5-1.5 1.5-2.5 3.5-2.5 6 0 3.5 2.5 6 6.5 6Z',
  bag: 'M5 8h14l1 13H4ZM9 8V6a3 3 0 0 1 6 0v2',
  more: 'M4 7h16M4 12h16M4 17h16',
  user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4.5 21c0-4.500 3.300-6.500 7.500-6.500s7.500 2 7.500 6.500',
  home: 'M3 11.5 12 4l9 7.5M6 10v10h12V10M10 20v-5h4v5',
} as const;
export type IconName = keyof typeof ICONS;

export const Icon = ({ name, size = 20 }: { name: IconName; size?: number }) => (
  <svg className="icon" width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={ICONS[name]} /></svg>
);

export type Stat = { label: string; value: ReactNode; alert?: boolean };

/** Cabecera de cada pantalla: el campo de color del puesto, con el riel debajo. De ahí cuelga el contenido. */
export function Title({ children, note, action, stats, art }: { children: ReactNode; note?: ReactNode; action?: ReactNode; stats?: Stat[] | false; art?: ReactNode }) {
  return (
    <header className="title-row">
      <div className="title-text">
        <h1>{children}</h1>
        {note && <p className="note">{note}</p>}
      </div>
      {stats && (
        <dl className="stats num">
          {stats.map((s) => <div key={s.label} className={s.alert ? 'alert' : undefined}><dt>{s.label}</dt><dd>{s.value}</dd></div>)}
        </dl>
      )}
      {action && <div className="title-action">{action}</div>}
      {art}
    </header>
  );
}

// ---------- Fotos de los platos: salen del menú público y se piden una sola vez ----------
let photos: Promise<Map<number, string>> | null = null;
const loadPhotos = async () => {
  const { data: branches } = await api<{ data: Branch[] }>('/branches');
  const menus = await Promise.all(branches.map((b) => api<{ data: Category[] }>(`/branches/${b.id}/menu`)));
  return new Map(menus.flatMap((m) => m.data).flatMap((c) => c.products).flatMap((p) => (p.image_url ? [[p.id, p.image_url] as const] : [])));
};
export function usePhotos() {
  const [map, setMap] = useState<Map<number, string>>();
  useEffect(() => {
    let current = true;
    photos ??= loadPhotos();
    photos.then((m) => current && setMap(m), () => { photos = null; }); // sin fotos se ve la inicial
    return () => { current = false; };
  }, []);
  return map;
}

export function Dish({ src, name, count }: { src?: string | null; name: string; count?: number }) {
  return (
    <span className="thumb" aria-hidden="true">
      {src ? <img src={src} alt="" loading="lazy" /> : <span>{name.charAt(0)}</span>}
      {count !== undefined && <b className="num">{count}</b>}
    </span>
  );
}

export const initials = (name: string) => name.split(/\s+/).slice(0, 2).map((w) => w.charAt(0)).join('').toUpperCase();

export function ErrorNote({ message, retry }: { message: string | null; retry?: () => void }) {
  if (!message) return null;
  return (
    <p className="error" role="alert">
      {message}
      {retry && <button type="button" className="link" onClick={retry}>Reintentar</button>}
    </p>
  );
}

export const Empty = ({ children }: { children: ReactNode }) => <p className="empty">{children}</p>;

export function Skeleton({ rows = 4 }: { rows?: number }) {
  return (
    <div role="status" aria-label="Cargando">
      {Array.from({ length: rows }, (_, i) => <div key={i} className="skeleton" />)}
    </div>
  );
}

/** Reloj compartido por las barras de tiempo. */
export function useNow(every = 15000) {
  const [now, setNow] = useState(Date.now);
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), every);
    return () => clearInterval(t);
  }, [every]);
  return now;
}

/** El tiempo de la comanda contra lo prometido: se llena hacia la marca y, si la pasa, el exceso se ve aparte. */
export function PromiseBar({ order, now }: { order: Order; now: number }) {
  const minutes = minutesSince(order.created_at, order.delivered_at ? Date.parse(order.delivered_at) : now);
  const late = minutes - PROMISE_MIN;
  const scale = Math.max(PROMISE_MIN * 1.25, minutes);
  return (
    <div className="promise">
      <div className="promise-text num">
        <span>{duration(minutes)}</span>
        <span className={late > 0 ? 'late' : 'muted'}>{late > 0 ? `${duration(late)} tarde` : order.delivered_at ? `${-late} min antes de lo prometido` : `quedan ${-late} min`}</span>
      </div>
      <div className="promise-track" aria-hidden="true">
        <i style={{ width: `${(Math.min(minutes, PROMISE_MIN) / scale) * 100}%` }} />
        {late > 0 && <i className="over" style={{ width: `${(late / scale) * 100}%` }} />}
        <b style={{ left: `${(PROMISE_MIN / scale) * 100}%` }} />
      </div>
    </div>
  );
}

export function Field({ label, hint, children }: { label: string; hint?: string; children: ReactNode }) {
  return (
    <label className="field">
      <span>{label}</span>
      {children}
      {hint && <small>{hint}</small>}
    </label>
  );
}
