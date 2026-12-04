import { useEffect, useState, useSyncExternalStore } from 'react';

/** Abierta desde su ícono, sin la barra del navegador. */
export const installed = matchMedia('(display-mode: standalone)').matches || (navigator as { standalone?: boolean }).standalone === true;

export function registerWorker() {
  if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => void navigator.serviceWorker.register('/sw.js').catch(() => {}));
  }
}

// ---------- Instalación ----------
type InstallEvent = Event & { prompt: () => Promise<{ outcome: string }> };
let offer: InstallEvent | null = null;
const listeners = new Set<() => void>();
const setOffer = (next: InstallEvent | null) => {
  offer = next;
  listeners.forEach((l) => l());
};
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault(); // se ofrece con nuestro botón, no con el aviso del navegador
  setOffer(e as InstallEvent);
});
window.addEventListener('appinstalled', () => setOffer(null));

// Safari no ofrece la instalación por código: hay que explicar el camino. iPadOS se presenta como Mac con pantalla táctil.
const isApple = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

export function InstallButton({ className = 'btn' }: { className?: string }) {
  const ready = useSyncExternalStore((l) => {
    listeners.add(l);
    return () => listeners.delete(l);
  }, () => offer);
  const [help, setHelp] = useState(false);

  if (installed || (!ready && !isApple)) return null;
  return (
    <div className="install">
      <button type="button" className={className} aria-expanded={isApple ? help : undefined}
        onClick={() => (ready ? void ready.prompt().finally(() => setOffer(null)) : setHelp(!help))}>
        Instalar la app
      </button>
      {help && <p role="status">En Safari toca Compartir y luego «Agregar a inicio».</p>}
    </div>
  );
}

// ---------- Conexión ----------
// navigator.onLine dice que hay red, no que haya internet: un wifi sin salida solo se nota cuando falla una petición.
let reachable = true;
let probe = 0;
const watchers = new Set<() => void>();
const notify = () => watchers.forEach((l) => l());

export function setReachable(next: boolean) {
  if (next === reachable) return;
  reachable = next;
  notify();
  clearInterval(probe);
  if (next) window.dispatchEvent(new Event('online')); // las pantallas abiertas vuelven a cargar
  else probe = window.setInterval(() => void fetch('/api/v1/health').then(() => setReachable(true), () => {}), 5000);
}
window.addEventListener('online', notify);
window.addEventListener('offline', notify);

export const useOnline = () =>
  useSyncExternalStore((l) => {
    watchers.add(l);
    return () => watchers.delete(l);
  }, () => navigator.onLine && reachable);

/** La barra del sistema toma el color del puesto. */
export function useThemeColor(color: string) {
  useEffect(() => {
    document.querySelector('meta[name=theme-color]')?.setAttribute('content', color);
  }, [color]);
}
