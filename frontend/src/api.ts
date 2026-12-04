import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { installed, setReachable } from './pwa';
import type { User } from './types';

/** En el navegador cada pestaña tiene su propia sesión y se cierra con ella. La app instalada la conserva hasta que venza o se pulse Salir. */
const store = installed ? localStorage : sessionStorage;

export const session = {
  get token() {
    return store.getItem('token');
  },
  get user(): User | null {
    const raw = store.getItem('user');
    return raw ? JSON.parse(raw) : null;
  },
  start(token: string, user: User) {
    store.setItem('token', token);
    store.setItem('user', JSON.stringify(user));
  },
  end() {
    store.removeItem('token');
    store.removeItem('user');
  },
};

export class ApiError extends Error {
  constructor(message: string, public status: number, public code?: string) {
    super(message);
  }
}

// ---------- Latencia visible: cada respuesta actualiza el medidor del menú ----------
export type Timing = { total: number; app: number; db: number; queries: string; slow: boolean };
let timing: Timing = { total: 0, app: 0, db: 0, queries: '', slow: false };
const listeners = new Set<() => void>();
const publish = (next: Partial<Timing>) => {
  timing = { ...timing, ...next };
  listeners.forEach((l) => l());
};
export const useTiming = () =>
  useSyncExternalStore(
    (l) => {
      listeners.add(l);
      return () => listeners.delete(l);
    },
    () => timing,
  );

function readTiming(res: Response, total: number) {
  const header = res.headers.get('Server-Timing') ?? '';
  const dur = (name: string) => Number(new RegExp(`${name};dur=([\\d.]+)`).exec(header)?.[1] ?? 0);
  publish({ total, app: dur('boot') + dur('app'), db: dur('db'), queries: /desc="([^"]+)"/.exec(header)?.[1] ?? '' });
}

const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));
let slowRequests = 0;

type Init = { method?: string; body?: unknown; headers?: Record<string, string> };

/**
 * Si el servidor está arrancando, la red falla o responde 502/503/504. Se reintenta solo cuando repetir es seguro:
 * lecturas, o escrituras con Idempotency-Key (el backend devuelve el mismo pedido, no crea otro).
 */
export async function api<T>(path: string, init: Init = {}): Promise<T> {
  const { method = 'GET', body, headers = {} } = init;
  const retriable = method === 'GET' || 'Idempotency-Key' in headers;
  const token = session.token;

  let counted = false;
  const slow = setTimeout(() => {
    counted = true;
    slowRequests++;
    publish({ slow: true });
  }, 1500);

  try {
    for (let attempt = 0; ; attempt++) {
      const start = performance.now();
      let res: Response | null = null;
      try {
        res = await fetch(`/api/v1${path}`, {
          method,
          headers: {
            Accept: 'application/json',
            ...(body !== undefined && { 'Content-Type': 'application/json' }),
            ...(token && { Authorization: `Bearer ${token}` }),
            ...headers,
          },
          body: body === undefined ? undefined : JSON.stringify(body),
        });
      } catch {
        setReachable(false); // se decide abajo si se reintenta
      }

      if (res && !path.startsWith('/branches')) setReachable(true); // el menú puede venir de la copia guardada
      if ((!res || [502, 503, 504].includes(res.status)) && retriable && attempt < 4 && navigator.onLine) {
        await wait(600 * 2 ** attempt);
        continue;
      }
      if (!res) throw new ApiError('No hay conexión con el servidor. Revisa tu internet e inténtalo de nuevo.', 0);

      readTiming(res, performance.now() - start);
      if (res.status === 204) return undefined as T;

      const data = await res.json().catch(() => ({}));
      if (res.ok) return data as T;

      if (res.status === 401 && token) {
        session.end();
        window.location.assign('/entrar?vencida=1');
      }
      const first = data.errors && (Object.values(data.errors)[0] as string[])?.[0];
      throw new ApiError(
        res.status === 429 ? 'Demasiados intentos seguidos. Espera un minuto.' : (first ?? data.message ?? `Error ${res.status}`),
        res.status,
        data.code,
      );
    }
  } finally {
    clearTimeout(slow);
    if (counted && --slowRequests === 0) publish({ slow: false });
  }
}

/** Abre en otra pestaña o descarga un archivo que exige sesión: un enlace normal no enviaría el token. */
export async function openFile(path: string, downloadAs?: string) {
  const tab = downloadAs || installed ? null : window.open('', '_blank'); // antes de esperar, o el navegador lo bloquea
  try {
    const res = await fetch(`/api/v1${path}`, { headers: { Authorization: `Bearer ${session.token}` } });
    if (!res.ok) throw new ApiError('No pudimos abrir el archivo. Inténtalo de nuevo.', res.status);
    const url = URL.createObjectURL(await res.blob());
    if (tab) tab.location.href = url;
    else Object.assign(document.createElement('a'), { href: url, download: downloadAs ?? /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') ?? '')?.[1] ?? 'archivo' }).click();
    setTimeout(() => URL.revokeObjectURL(url), 60000);
  } catch (e) {
    tab?.close();
    throw e;
  }
}

/** Carga datos y, con `every`, los refresca mientras la pestaña está visible. Conserva lo anterior si un refresco falla. */
export function useApi<T>(path: string | null, every?: number) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<string | null>(null);
  const latest = useRef(0);

  const reload = useCallback(async () => {
    if (!path) return;
    const id = ++latest.current;
    try {
      const result = await api<T>(path);
      if (id !== latest.current) return; // llegó tarde: ya hay una petición más nueva
      setData(result);
      setError(null);
    } catch (e) {
      if (id === latest.current) setError((e as Error).message);
    }
  }, [path]);

  useEffect(() => {
    setData(null);
    void reload();
    if (!every) return () => void latest.current++;
    const tick = () => document.visibilityState === 'visible' && void reload();
    const timer = setInterval(tick, every);
    document.addEventListener('visibilitychange', tick);
    return () => {
      latest.current++;
      clearInterval(timer);
      document.removeEventListener('visibilitychange', tick);
    };
  }, [reload, every]);

  // Al volver la conexión se reemplaza lo que quedó a medias.
  useEffect(() => {
    const back = () => void reload();
    window.addEventListener('online', back);
    return () => window.removeEventListener('online', back);
  }, [reload]);

  return { data, error, reload, setData };
}

/** Ejecuta una acción mostrando su progreso y su error, sin permitir doble clic. */
export function useAction() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const run = async (fn: () => Promise<unknown>) => {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      await fn();
    } catch (e) {
      setError((e as Error).message);
    } finally {
      setBusy(false);
    }
  };
  return { busy, error, run };
}
