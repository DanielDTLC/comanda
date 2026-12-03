import { useEffect, useState, type ReactNode } from 'react';
import { PROMISE_MIN, minutesSince } from './format';
import type { Order } from './types';

export function Logo() {
  return (
    <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true">
      <path fill="var(--accent)" d="M4 2h16v20l-3-2-2.500 2-2.500-2-2.500 2L7 20l-3 2z" />
      <path stroke="#fff" strokeWidth="2" d="M8 8h8M8 13h5" />
    </svg>
  );
}

export function Title({ children, note, action }: { children: ReactNode; note?: ReactNode; action?: ReactNode }) {
  return (
    <header className="title-row">
      <div>
        <h1>{children}</h1>
        {note && <p className="note">{note}</p>}
      </div>
      {action}
    </header>
  );
}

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
        <span>{minutes < 120 ? `${minutes} min` : `${Math.floor(minutes / 60)} h ${minutes % 60} min`}</span>
        <span className={late > 0 ? 'late' : 'muted'}>{late > 0 ? `${late} min tarde` : order.delivered_at ? `${-late} min antes de lo prometido` : `quedan ${-late} min`}</span>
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
